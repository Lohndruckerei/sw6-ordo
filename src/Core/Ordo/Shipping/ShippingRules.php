<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PositionState;

/**
 * Stationen Stufe 4 „Versand und Zahlungsalltag“ (Vertrag 1.24, admin-api.md 5.15), Regeln ohne Datenbank:
 * Teillieferung prüfen, „komplett versendet“ (eine Rechnung am Ende, §11.4), Lieferstatus ohne Vectura, Zahlstatus für die Anzeige
 * und die Frist der Freigabe auf Nachweis (§11.3).
 */
final class ShippingRules
{
    public const SHIPPED_STATES = [PositionState::SHIPPED, PositionState::DELIVERED];

    public const COST_NONE = 'none';
    public const COST_CUSTOMER = 'customer';

    public const PARTIAL_RELEASED = 'released';
    public const PARTIAL_SHIPPED = 'shipped';
    public const PARTIAL_CANCELLED = 'cancelled';

    public const PROOF_UNCONFIRMED = 'unconfirmed';
    public const PROOF_CONFIRMED = 'confirmed';
    public const PROOF_REJECTED = 'rejected';

    public const STATUS_PAID = 'paid';
    public const STATUS_INVOICE_OPEN = 'invoice_open';
    public const STATUS_AWAITING = 'awaiting';
    public const STATUS_PROOF = 'proof_unconfirmed';
    public const STATUS_MANUAL = 'released_manual';
    /** Teilzahlung eingegangen, Tor noch zu (ab 1.27, ArtworkGate::paymentGroup). */
    public const STATUS_PARTIAL = 'paid_partially';

    public const HANDOVER_TOPICS = ['refund', 'credit', 'payment', 'dunning', 'other'];

    private function __construct()
    {
    }

    /**
     * Fehlertext, wenn die Auswahl keine gültige Teillieferung ist, sonst null.
     *
     * @param list<array{positionId: string, state: string}> $positions alle Positionen der Akte
     * @param list<string>                                   $selected  gewählte Positions-IDs
     * @param list<array<string, mixed>>                     $partials  bisherige Teillieferungen
     */
    public static function partialError(array $positions, array $selected, array $partials): ?string
    {
        $selected = array_values(array_unique(array_map('strtolower', $selected)));
        if ($selected === []) {
            return 'Bitte mindestens eine Position auswählen.';
        }
        $byId = [];
        foreach ($positions as $position) {
            $byId[strtolower($position['positionId'])] = $position['state'];
        }
        $inOpen = self::positionsInOpenPartials($partials);
        foreach ($selected as $id) {
            if (!isset($byId[$id])) {
                return 'Die Position gehört nicht zu diesem Auftrag.';
            }
            if ($byId[$id] !== PositionState::READY_TO_SHIP) {
                return 'Nur versandbereite Positionen können in eine Teillieferung.';
            }
            if (\in_array($id, $inOpen, true)) {
                return 'Die Position steckt schon in einer offenen Teillieferung.';
            }
        }
        foreach ($byId as $id => $state) {
            if (!\in_array($id, $selected, true) && !\in_array($state, [...self::SHIPPED_STATES, PositionState::CANCELLED], true)) {
                return null; // danach bleibt etwas offen: echte Teillieferung
            }
        }

        return 'Damit wäre alles versendet; das ist keine Teillieferung, sondern der normale Versand.';
    }

    /**
     * @param list<array<string, mixed>> $partials
     *
     * @return list<string>
     */
    public static function positionsInOpenPartials(array $partials): array
    {
        $ids = [];
        foreach ($partials as $partial) {
            if (($partial['status'] ?? null) !== self::PARTIAL_RELEASED) {
                continue;
            }
            foreach ((array) ($partial['lineItems'] ?? []) as $item) {
                $ids[] = strtolower((string) ($item['positionId'] ?? ''));
            }
        }

        return $ids;
    }

    /** Versandkosten-Entscheidung prüfen und vereinheitlichen. */
    public static function shippingCost(mixed $input): array
    {
        $input = \is_array($input) ? $input : [];
        $mode = (string) ($input['mode'] ?? self::COST_NONE);
        if (!\in_array($mode, [self::COST_NONE, self::COST_CUSTOMER], true)) {
            throw new \InvalidArgumentException('Unbekannte Entscheidung zu den Versandkosten.');
        }
        $note = trim((string) ($input['note'] ?? ''));
        if ($mode === self::COST_NONE) {
            return ['mode' => $mode, 'amountGross' => null, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null];
        }
        $amount = \is_numeric($input['amountGross'] ?? null) ? round((float) $input['amountGross'], 2) : 0.0;
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Bitte den Betrag der Versandkosten angeben, die der Kunde trägt.');
        }

        return ['mode' => $mode, 'amountGross' => $amount, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null];
    }

    /**
     * `ordo.order.fully_shipped` (Rechnung und Rechnungsmail) genau einmal je Bestellung: nur wenn komplett versendet und noch kein
     * `order_fully_shipped` protokolliert ist. Weitere Pakete oder Zustellmeldungen danach lösen nichts mehr aus (Befund 22.12., 2610078).
     *
     * @param list<string> $states
     */
    public static function fireFullyShipped(array $states, bool $alreadyLogged): bool
    {
        return !$alreadyLogged && self::fullyShipped($states);
    }

    /**
     * Komplett versendet: alle nicht stornierten Positionen versendet oder zugestellt, mindestens eine.
     *
     * @param list<string> $states
     */
    public static function fullyShipped(array $states): bool
    {
        $active = array_values(array_filter($states, static fn (string $s): bool => $s !== PositionState::CANCELLED));
        if ($active === []) {
            return false;
        }
        foreach ($active as $state) {
            if (!\in_array($state, self::SHIPPED_STATES, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ziel-Lieferstatus ohne Vectura (5.15.6): `shipped` (komplett), `shipped_partially` (ein Teil), sonst null.
     *
     * @param list<string> $states
     */
    public static function deliveryTarget(array $states): ?string
    {
        if (self::fullyShipped($states)) {
            return 'shipped';
        }
        foreach ($states as $state) {
            if (\in_array($state, self::SHIPPED_STATES, true)) {
                return 'shipped_partially';
            }
        }

        return null;
    }

    /** Übergang der Shopware-Zustandsmaschine `order_delivery.state` vom aktuellen zum Ziel-Lieferstatus, sonst null. */
    public static function deliveryTransition(string $current, ?string $target): ?string
    {
        return match (true) {
            $target === 'shipped' && \in_array($current, ['open', 'shipped_partially'], true) => 'ship',
            $target === 'shipped_partially' && $current === 'open' => 'ship_partially',
            default => null,
        };
    }

    /**
     * Offene Teillieferungen, deren Positionen jetzt alle versendet sind.
     *
     * @param list<array<string, mixed>> $partials
     * @param array<string, string>      $states   positionId => Status
     *
     * @return list<string> IDs der Teillieferungen
     */
    public static function shippedPartials(array $partials, array $states): array
    {
        $states = array_change_key_case($states, \CASE_LOWER);
        $result = [];
        foreach ($partials as $partial) {
            if (($partial['status'] ?? null) !== self::PARTIAL_RELEASED) {
                continue;
            }
            $items = (array) ($partial['lineItems'] ?? []);
            $done = $items !== [];
            foreach ($items as $item) {
                $state = $states[strtolower((string) ($item['positionId'] ?? ''))] ?? null;
                if (!\in_array($state, [...self::SHIPPED_STATES, PositionState::CANCELLED], true)) {
                    $done = false;
                    break;
                }
            }
            if ($done) {
                $result[] = (string) $partial['id'];
            }
        }

        return $result;
    }

    /**
     * Zahlstatus für die Anzeige (5.15.2).
     *
     * @param array{cleared: bool, reason: ?string, payment?: ?array<string, mixed>} $clearance
     * @param array<string, mixed>|null                                             $proof
     */
    public static function paymentStatus(array $clearance, ?array $proof): string
    {
        $state = (string) ($clearance['payment']['state'] ?? '');
        if (ArtworkGate::paymentGroup($state) === 'paid') {
            return self::STATUS_PAID;
        }

        $status = match ($clearance['reason'] ?? null) {
            'deferred_method' => self::STATUS_INVOICE_OPEN,
            'proof_release' => self::STATUS_PROOF,
            'manual_release' => self::STATUS_MANUAL,
            null => ($clearance['cleared'] ?? false) ? self::STATUS_PAID : self::STATUS_AWAITING,
            default => self::STATUS_PAID,
        };

        return $status === self::STATUS_AWAITING && ArtworkGate::paymentGroup($state) === 'partial' ? self::STATUS_PARTIAL : $status;
    }

    /** Nachweis länger als `$days` Tage unbestätigt und noch nicht gemeldet? `$days` 0 = aus. */
    public static function proofOverdue(?array $proof, int $days, \DateTimeImmutable $now): bool
    {
        if ($days <= 0 || $proof === null || ($proof['status'] ?? null) !== self::PROOF_UNCONFIRMED || !empty($proof['overdueNotifiedAt'])) {
            return false;
        }
        try {
            $at = new \DateTimeImmutable((string) ($proof['at'] ?? ''));
        } catch (\Exception) {
            return false;
        }

        return $at->modify(\sprintf('+%d days', $days)) <= $now;
    }

    /**
     * Beleg-Liste aus der Anfrage: 32-stellige Medien-IDs, mindestens eine.
     *
     * @return list<string>
     */
    public static function mediaIds(mixed $input, bool $required): array
    {
        $ids = [];
        foreach (\is_array($input) ? $input : [] as $id) {
            if (\is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1) {
                $ids[] = strtolower($id);
            }
        }
        $ids = array_values(array_unique($ids));
        if ($required && $ids === []) {
            throw new \InvalidArgumentException('Bitte den Zahlungsbeleg des Kunden anhängen.');
        }

        return \array_slice($ids, 0, 10);
    }

    /** Fälligkeitstag (JJJJ-MM-TT) aus Positions-Payload `ldDeliveryDate`, sonst `ld_delivery_date` der Bestellung. */
    public static function dueDay(?string $lineItemDate, ?string $orderDate): ?string
    {
        foreach ([$lineItemDate, $orderDate] as $value) {
            $value = trim((string) $value, " \"\t");
            if ($value === '' || $value === 'null') {
                continue;
            }
            try {
                return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
            } catch (\Exception) {
                continue;
            }
        }

        return null;
    }
}
