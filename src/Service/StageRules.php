<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Regeln für den Stand je Position (KONZEPT E25, Vertrag admin-api.md 5.2) – ohne Datenbank, damit sie prüfbar sind.
 */
final class StageRules
{
    public const SKIP_NO_TRIGGER = 'no_trigger';
    public const SKIP_DUPLICATE = 'duplicate_event';
    public const SKIP_SAME = 'same_stage';
    public const SKIP_OUTDATED = 'outdated';
    public const SKIP_DONE = 'done';
    public const SKIP_BACK_TO_ORDER = 'back_to_order';
    public const SKIP_CANCELLED = 'cancelled';
    public const SKIP_AFTER_SHIPPED = 'after_shipped';
    public const SKIP_ALREADY_STARTED = 'already_started';

    /** Stand „Eingang Ihrer Bestellung“: nur der erste Stand, nie über einen schon gesetzten (Vorkasse, 260106). */
    public const RECEIVED_STAGE = 'order_received';

    /** Stand „Komplett versendet“: bleibt nach dem Versand für die Automatik erlaubt (Regel 7). */
    public const SHIPPED_STAGE = 'shipping_shipped';

    /** End-Stände des Versands: danach kein Rücksprung durch die Automatik (Regel 7; „Teilweise versendet“ ab 1.5). */
    public const SHIPPING_END_STAGES = [self::SHIPPED_STAGE, 'shipping_pickup_ready', 'shipping_partially_shipped'];

    /** Technische Positionsstatus nach dem Versand (Regel 7). */
    public const SHIPPED_STATES = [PositionState::SHIPPED, PositionState::DELIVERED];

    /**
     * Ersatzstand für den Kunden (ab 1.19, Generalprobe 260163): interner Stand => kundensichtbarer Stand, den der Kunde
     * stattdessen sieht. Ohne Eintrag bleibt der letzte sichtbare Stand stehen.
     */
    public const CUSTOMER_STAND_IN = ['prepress_manual_review' => 'prepress_check'];

    /** Stand „Wartet auf Zahlung“ (Vertrag 1.1, 5.3). */
    public const AWAITING_PAYMENT_STAGE = 'order_awaiting_payment';

    /**
     * Ab 1.34 (Testtag 15.12.): Diese Stände sieht der Kunde nicht, solange die Position auf die Zahlung wartet; er sieht weiter
     * „Wartet auf Zahlung“. Intern setzt Ordo sie trotzdem. Stände, bei denen der Kunde handeln muss (Freigabe, neue Daten, Rückfrage),
     * zeigt Ordo sofort.
     */
    public const HELD_WHILE_UNPAID = ['prepress_received', 'prepress_check', 'prepress_manual_review', 'prepress_approved'];

    private function __construct()
    {
    }

    /**
     * Auslöser wählen: zuerst der aktive mit genau diesem Schlüssel, sonst der aktive ohne Schlüssel (Rückfall).
     * Ist der Stand des gewählten Auslösers inaktiv, passiert nichts (kein Rückfall auf den allgemeinen).
     *
     * @param list<array{matchKey: ?string, active: bool, stageId: string, stageActive: bool}> $triggers Auslöser eines Ereignisnamens
     */
    public static function pickStage(array $triggers, ?string $matchKey): ?string
    {
        $matchKey = self::key($matchKey);
        $exact = null;
        $fallback = null;
        foreach ($triggers as $trigger) {
            if (!$trigger['active']) {
                continue;
            }
            $key = self::key($trigger['matchKey']);
            if ($key === null) {
                $fallback ??= $trigger;
            } elseif ($matchKey !== null && $key === $matchKey) {
                $exact ??= $trigger;
            }
        }
        $chosen = $exact ?? $fallback;

        return $chosen !== null && $chosen['stageActive'] ? $chosen['stageId'] : null;
    }

    /**
     * Darf die Automatik den Stand setzen? null = ja, sonst der Grund, warum nicht (SKIP_*).
     *
     * Regel 7 (Vertrag 1.4): nach dem Versand – technisch `shipped`/`delivered` oder Stand „Komplett versendet“/„Abholbereit“ – nur
     * noch „Komplett versendet“ oder Bereich `done`. Technische Namen fehlen in alten Aufrufen: dann zählt nur der Status.
     *
     * @param array{stageId: ?string, area: ?string, setAt: ?\DateTimeImmutable, state: ?string, seenEventIds: list<string>, technicalName?: ?string} $position
     * @param array{stageId: string, area: string, technicalName?: ?string} $target
     */
    public static function automaticSkip(array $position, array $target, ?string $eventId, ?\DateTimeImmutable $occurredAt): ?string
    {
        if ($position['state'] === PositionState::CANCELLED) {
            return self::SKIP_CANCELLED;
        }
        if ($eventId !== null && \in_array($eventId, $position['seenEventIds'], true)) {
            return self::SKIP_DUPLICATE;
        }
        if ($position['stageId'] === $target['stageId']) {
            return self::SKIP_SAME;
        }
        // `setAt` ist die Ereigniszeit der Meldung, die den Stand gesetzt hat (sonst die Verarbeitungszeit). Vergleich auf
        // die Millisekunde in UTC, nur strikt kleiner ist veraltet: Opus schickt step.ready mit derselben Zeit wie das
        // step.finished davor und erhöht innerhalb einer Aktion um je 1 ms.
        if ($occurredAt !== null && $position['setAt'] !== null && self::millis($occurredAt) < self::millis($position['setAt'])) {
            return self::SKIP_OUTDATED;
        }
        if ($position['area'] === StageCatalog::AREA_DONE) {
            return self::SKIP_DONE;
        }
        if (self::backAfterShipping($position, $target)) {
            return self::SKIP_AFTER_SHIPPED;
        }
        // `checkout.order.placed` läuft nach dem ersten Statuswechsel (Prio -200): „Wartet auf Zahlung“ bleibt stehen
        if (($target['technicalName'] ?? null) === self::RECEIVED_STAGE && $position['stageId'] !== null) {
            return self::SKIP_ALREADY_STARTED;
        }
        if ($target['area'] === StageCatalog::AREA_ORDER && $position['stageId'] !== null && $position['area'] !== StageCatalog::AREA_ORDER) {
            return self::SKIP_BACK_TO_ORDER;
        }

        return null;
    }

    /**
     * Regel 7: Würde die Automatik den Stand nach dem Versand zurücksetzen?
     *
     * @param array<string, mixed> $position
     * @param array<string, mixed> $target
     */
    public static function backAfterShipping(array $position, array $target): bool
    {
        if (($target['area'] ?? null) === StageCatalog::AREA_DONE || ($target['technicalName'] ?? null) === self::SHIPPED_STAGE) {
            return false;
        }

        return \in_array($position['state'] ?? null, self::SHIPPED_STATES, true)
            || \in_array($position['technicalName'] ?? null, self::SHIPPING_END_STAGES, true);
    }

    /**
     * Prüfung beim Setzen von Hand; Ausnahme mit Text für den Benutzer.
     *
     * @param array{active: bool}|null $stage
     */
    public static function assertManual(?array $stage, ?string $currentStageId, string $stageId, ?string $reason): string
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Bitte einen Grund angeben.');
        }
        if (mb_strlen($reason) > 500) {
            throw new \InvalidArgumentException('Der Grund darf höchstens 500 Zeichen lang sein.');
        }
        if ($stage === null) {
            throw new \InvalidArgumentException('Unbekannter Stand.');
        }
        if (!$stage['active']) {
            throw new \InvalidArgumentException('Dieser Stand ist nicht aktiv.');
        }
        if ($currentStageId === $stageId) {
            throw new \InvalidArgumentException('Dieser Stand ist schon gesetzt.');
        }

        return $reason;
    }

    /**
     * Werte eines Stands beim Speichern über die DAL (Pflege-Seite) prüfen.
     *
     * @param array<string, mixed> $payload Spalten (`technical_name`, `visibility`, `area`, `color_key`) des Schreibbefehls
     *
     * @return array<string, string> Feld => Fehlertext; leer = in Ordnung
     */
    public static function catalogViolations(array $payload, bool $insert, ?string $existingTechnicalName): array
    {
        $errors = [];
        if ($insert || \array_key_exists('technical_name', $payload)) {
            $name = $payload['technical_name'] ?? null;
            if (!StageCatalog::isTechnicalName(\is_string($name) ? $name : null)) {
                $errors['technicalName'] = 'Technischer Name: nur a–z, 0–9, _ . -, höchstens 64 Zeichen.';
            } elseif (!$insert && $existingTechnicalName !== null && $name !== $existingTechnicalName) {
                $errors['technicalName'] = 'Der technische Name lässt sich nach dem Anlegen nicht mehr ändern.';
            }
        }
        if (($insert || \array_key_exists('visibility', $payload)) && !\in_array($payload['visibility'] ?? StageCatalog::CUSTOMER, StageCatalog::VISIBILITIES, true)) {
            $errors['visibility'] = 'Sichtbarkeit: customer oder internal.';
        }
        if (($insert || \array_key_exists('area', $payload)) && !StageCatalog::isArea(\is_string($payload['area'] ?? null) ? $payload['area'] : null)) {
            $errors['area'] = 'Bereich: order, prepress, production, shipping oder done.';
        }
        if (($insert || \array_key_exists('color_key', $payload)) && !StageCatalog::isColorKey($payload['color_key'] ?? StageCatalog::COLOR_DEFAULT)) {
            $errors['colorKey'] = 'Farbe: neutral, info, progress, success, warning oder danger.';
        }

        return $errors;
    }

    /** Millisekunden seit 1970 (UTC), unabhängig von der Zeitzone der Angabe. */
    public static function millis(\DateTimeInterface $time): int
    {
        return (int) $time->format('U') * 1000 + (int) $time->format('v');
    }

    /** Wird der kundensichtbare Stand mitgeändert? */
    public static function customerChanged(string $visibility): bool
    {
        return $visibility === StageCatalog::CUSTOMER;
    }

    /**
     * Ab 1.34: Bleibt der Kunde bei „Wartet auf Zahlung“? Ja, wenn die Position auf die Zahlung wartet, der Kunde gerade diesen Stand
     * sieht und der neue Stand (bzw. sein Ersatzstand) nur Fortschritt ohne Handlung des Kunden ist (HELD_WHILE_UNPAID).
     */
    public static function holdForPayment(?string $positionState, ?string $customerTechnicalName, ?string $targetTechnicalName): bool
    {
        return $positionState === PositionState::AWAITING_PAYMENT
            && $customerTechnicalName === self::AWAITING_PAYMENT_STAGE
            && \in_array($targetTechnicalName, self::HELD_WHILE_UNPAID, true);
    }

    /**
     * N23 (Umgebung 29.12.): Kundenstände, die zum Positionsstatus gehören und bei denen der Kunde handeln muss. Sie gelten nach dem
     * Zahlungstor vor einem zurückgehaltenen internen Stand. `''` = kein passender Stand im Katalog: Kundenstand leeren, der Kunde sieht
     * dann nur die Kundenstufe (z. B. `artwork_missing` mit Aktion „Hochladen“), nicht weiter „Wir warten auf Ihre Zahlung.“
     */
    public const AFTER_PAYMENT_ACTION = [
        PositionState::AWAITING_ARTWORK => '',
        PositionState::ARTWORK_REJECTED => 'prepress_awaiting_data',
        PositionState::AWAITING_APPROVAL => 'prepress_approval',
        PositionState::AWAITING_INFO => 'order_question',
    ];

    /** N23: Kundenstand nach dem Zahlungstor, wenn kein zurückgehaltener interner Stand passt. */
    public const AFTER_PAYMENT_STATE = [
        PositionState::NEW => 'order_review',
        PositionState::ARTWORK_CHECK => 'prepress_check',
        PositionState::RELEASED => 'prepress_approved',
        PositionState::SUPPLIER_ORDERED => 'production',
        PositionState::IN_PRODUCTION => 'production',
    ];

    /**
     * N23: Welchen Kundenstand bekommt eine Position, die das Zahlungstor verlassen hat (Freigabe von Hand, Zahlungseingang ohne
     * Auslöser, als bezahlt markiert), während der Kunde noch „Wartet auf Zahlung“ sieht? null = nichts ändern (wartet weiter auf die
     * Zahlung, oder der Kunde sieht schon einen anderen Stand), `''` = Kundenstand leeren, sonst technischer Name.
     * Reihenfolge: Stand, bei dem der Kunde handeln muss (Status) → der zurückgehaltene interne Stand (bzw. sein Ersatzstand) → Status.
     */
    public static function afterPaymentHold(?string $positionState, ?string $customerTechnicalName, ?string $internalTechnicalName, ?string $internalVisibility): ?string
    {
        if ($customerTechnicalName !== self::AWAITING_PAYMENT_STAGE || $positionState === null || $positionState === PositionState::AWAITING_PAYMENT
            || \in_array($positionState, [PositionState::ON_HOLD, PositionState::CANCELLED], true)) {
            return null;
        }
        if (\array_key_exists($positionState, self::AFTER_PAYMENT_ACTION)) {
            return self::AFTER_PAYMENT_ACTION[$positionState];
        }
        if ($internalTechnicalName !== null && $internalTechnicalName !== self::AWAITING_PAYMENT_STAGE) {
            $visible = $internalVisibility === null || self::customerChanged($internalVisibility)
                ? $internalTechnicalName : (self::CUSTOMER_STAND_IN[$internalTechnicalName] ?? null);
            if ($visible !== null) {
                return $visible;
            }
        }

        return self::AFTER_PAYMENT_STATE[$positionState] ?? null;
    }

    /** Technischer Name des Ersatzstands für den Kunden bei einem internen Stand, sonst null (ab 1.19). */
    public static function standInName(string $visibility, ?string $technicalName): ?string
    {
        if (self::customerChanged($visibility) || $technicalName === null) {
            return null;
        }

        return self::CUSTOMER_STAND_IN[$technicalName] ?? null;
    }

    /**
     * Gilt der Ersatzstand? Nur, wenn er vorhanden, aktiv und kundensichtbar ist und der Kunde ihn nicht schon sieht.
     *
     * @param array{id: string, active: bool, visibility: string}|null $standIn
     */
    public static function useStandIn(?array $standIn, ?string $customerStageId): bool
    {
        return $standIn !== null && $standIn['active'] && self::customerChanged($standIn['visibility']) && $standIn['id'] !== $customerStageId;
    }

    /** Schlüssel vereinheitlichen: getrimmt, leer → null, höchstens 64 Zeichen. */
    public static function key(mixed $key): ?string
    {
        if (!\is_string($key) && !\is_int($key)) {
            return null;
        }
        $key = trim((string) $key);

        return $key === '' ? null : mb_substr($key, 0, 64);
    }
}
