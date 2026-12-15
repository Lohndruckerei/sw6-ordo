<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Lohndruckerei\Ordo\Service\CustomerProgress;

/**
 * Reine Regeln der Kundenanfragen (E21, Vertrag 1.26, 5.17.6): Eingabe prüfen, Status und Kundensicht, Fälligkeit der
 * Aufgabe, Selbstbedienungs-Hinweis je Thema. Persönlicher Kontakt bleibt immer möglich – die Selbstbedienung ist nur
 * ein Hinweis vor dem Absenden, nie eine Sperre.
 */
final class InquiryRules
{
    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_ANSWERED = 'answered';
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_ANSWERED, self::STATUS_CLOSED];
    /** Kundensicht: in Bearbeitung zählt als offen. */
    public const CUSTOMER_STATUSES = [self::STATUS_OPEN, self::STATUS_ANSWERED, self::STATUS_CLOSED];

    public const CHANNELS = ['storefront', 'account', 'portal', 'mail', 'phone', 'manual'];
    public const STAFF_CHANNELS = ['mail', 'phone', 'manual'];
    public const ORIGINS = ['storefront', 'account', 'portal'];
    public const ANSWER_CHANNELS = ['phone', 'mail', 'self_service', 'none'];
    public const SELF_SERVICE_TYPES = ['progress', 'upload', 'approve', 'tracking', 'pickup', 'offer'];

    public const MIN_MESSAGE = 10;
    public const MAX_MESSAGE = 5000;
    /** Höchstens so viele Anfragen je Stunde je Sitzung bzw. Mail-Adresse (429). */
    public const RATE_LIMIT = 5;
    public const DEFAULT_ANSWER_HOURS = 24;

    public static function customerStatus(string $status): string
    {
        return $status === self::STATUS_IN_PROGRESS ? self::STATUS_OPEN : (\in_array($status, self::STATUSES, true) ? $status : self::STATUS_OPEN);
    }

    /**
     * Prüft und bereinigt die Eingabe des Kunden bzw. des Kundenservice.
     *
     * @param array<string, mixed> $input
     *
     * @return array{topic: string, message: string, callbackRequested: bool, phone: ?string, callbackTime: ?string, selfServiceShown: ?string, lineItemId: ?string}
     */
    public static function validate(array $input, string $lang = 'de'): array
    {
        $en = $lang === 'en';
        $topic = \is_string($input['topic'] ?? null) ? trim($input['topic']) : '';
        if ($topic === '') {
            throw new InquiryInputException($en ? 'Please choose a topic.' : 'Bitte wähle ein Thema.', InquiryInputException::REQUIRED, 'topic');
        }
        if (!InquiryTopic::valid($topic)) {
            throw new InquiryInputException($en ? 'Unknown topic.' : 'Unbekanntes Thema.', InquiryInputException::INVALID_VALUE, 'topic');
        }
        $message = \is_string($input['message'] ?? null) ? trim(str_replace("\r\n", "\n", $input['message'])) : '';
        if (mb_strlen($message) < self::MIN_MESSAGE) {
            throw new InquiryInputException(
                $en ? 'Please describe your request in at least 10 characters.' : 'Bitte beschreiben Sie Ihr Anliegen mit mindestens 10 Zeichen.',
                $message === '' ? InquiryInputException::REQUIRED : InquiryInputException::MESSAGE_TOO_SHORT,
                'message'
            );
        }
        if (mb_strlen($message) > self::MAX_MESSAGE) {
            throw new InquiryInputException($en ? 'The message is too long (max. 5,000 characters).' : 'Die Nachricht ist zu lang (höchstens 5.000 Zeichen).', InquiryInputException::MESSAGE_TOO_LONG, 'message');
        }
        $callback = filter_var($input['callbackRequested'] ?? false, \FILTER_VALIDATE_BOOLEAN);
        $phone = self::text($input['phone'] ?? null, 80);
        if ($callback && $phone === null) {
            throw new InquiryInputException($en ? 'Please enter a phone number for the call back.' : 'Bitte geben Sie für den Rückruf eine Telefonnummer an.', InquiryInputException::REQUIRED, 'phone');
        }
        if ($phone !== null && preg_match('/^[0-9+()\/\s.\-]{4,80}$/', $phone) !== 1) {
            throw new InquiryInputException($en ? 'Invalid phone number.' : 'Ungültige Telefonnummer.', InquiryInputException::INVALID_VALUE, 'phone');
        }
        $shown = self::text($input['selfServiceShown'] ?? null, 30);
        $lineItemId = \is_string($input['lineItemId'] ?? null) && preg_match('/^[0-9a-fA-F]{32}$/', $input['lineItemId']) === 1 ? strtolower($input['lineItemId']) : null;

        return [
            'topic' => $topic,
            'message' => $message,
            'callbackRequested' => $callback,
            'phone' => $phone,
            'callbackTime' => self::text($input['callbackTime'] ?? null, 120),
            'selfServiceShown' => $shown !== null && \in_array($shown, self::SELF_SERVICE_TYPES, true) ? $shown : null,
            'lineItemId' => $lineItemId,
        ];
    }

    /**
     * Statuswechsel durch den Kundenservice: `answered`/`closed` brauchen einen Antwortweg.
     *
     * @return array{status: string, answerChannel: ?string}
     */
    public static function transition(string $from, string $to, ?string $answerChannel): array
    {
        if (!\in_array($to, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unbekannter Status.');
        }
        if ($from === $to) {
            throw new \DomainException('Die Anfrage hat diesen Status schon.');
        }
        $final = \in_array($to, [self::STATUS_ANSWERED, self::STATUS_CLOSED], true);
        if ($final && ($answerChannel === null || !\in_array($answerChannel, self::ANSWER_CHANNELS, true))) {
            throw new \InvalidArgumentException('Bitte wähle, wie geantwortet wurde (Telefon, Mail, Selbstbedienung, keine Antwort nötig).');
        }

        return ['status' => $to, 'answerChannel' => $final ? $answerChannel : null];
    }

    /**
     * Fälligkeit: Stunden nur an Arbeitstagen zählen; 24 ≈ nächster Arbeitstag zur selben Zeit. Arbeitstag aus dem zentralen Kalender
     * (`$isWorkday`, Vertrag 1.29, 5.19, Art `work`), ohne ihn Mo–Fr.
     *
     * @param (callable(\DateTimeImmutable): bool)|null $isWorkday
     */
    public static function dueAt(\DateTimeImmutable $from, int $hours, ?callable $isWorkday = null): \DateTimeImmutable
    {
        $isWorkday ??= static fn (\DateTimeImmutable $at): bool => (int) $at->format('N') < 6;
        $hours = max(1, min($hours, 24 * 30));
        $at = $from;
        for ($guard = 0; !$isWorkday($at) && $guard < 400; ++$guard) {
            $at = $at->modify('+1 day')->setTime(8, 0);
        }
        for ($left = $hours; $left > 0; --$left) {
            $at = $at->modify('+1 hour');
            for ($guard = 0; !$isWorkday($at) && $guard < 400; ++$guard) {
                $at = $at->modify('+1 day');
            }
        }

        return $at;
    }

    public static function taskMessage(string $number, string $topic, bool $callback, ?string $name): string
    {
        return ($callback ? 'Rückruf: ' : 'Kundenanfrage: ') . $number . ' – ' . InquiryTopic::label($topic) . ($name !== null && $name !== '' ? ' (' . $name . ')' : '');
    }

    /**
     * Selbstbedienungs-Hinweis je Thema aus dem Auftragsstand (CustomerProgressLoader, Vertrag 0.2) oder null.
     *
     * @param array<string, mixed>|null $progress
     *
     * @return array{type: string, text: string, url?: ?string, links?: list<array{label: string, url: ?string}>}|null
     */
    public static function selfService(string $topic, ?array $progress, ?string $pickupInfo, string $lang = 'de'): ?array
    {
        $en = $lang === 'en';
        $positions = \is_array($progress['positions'] ?? null) ? $progress['positions'] : [];
        $action = static function (string $type) use ($positions): array {
            $links = [];
            foreach ($positions as $p) {
                if (($p['action']['type'] ?? null) === $type) {
                    $links[] = ['label' => (string) ($p['label'] ?? ''), 'url' => $p['action']['url'] ?? null];
                }
            }

            return $links;
        };
        switch ($topic) {
            case 'status':
                return $progress === null || $positions === [] ? null : ['type' => 'progress', 'url' => null,
                    'text' => $en ? 'The current status of every item is shown in your order. It is updated as soon as something changes.'
                        : 'Den aktuellen Stand jeder Position sehen Sie direkt in Ihrer Bestellung. Er wird aktualisiert, sobald sich etwas ändert.'];
            case 'artwork':
                $links = $action(CustomerProgress::ACTIONS[CustomerProgress::ARTWORK_MISSING] ?? 'upload');

                return $links === [] ? null : ['type' => 'upload', 'links' => $links,
                    'text' => $en ? 'You can upload new print files for these items yourself.' : 'Neue Druckdaten für diese Positionen können Sie selbst hochladen.'];
            case 'approval':
                $links = $action(CustomerProgress::ACTIONS[CustomerProgress::APPROVAL_NEEDED] ?? 'approve');

                return $links === [] ? null : ['type' => 'approve', 'links' => $links,
                    'text' => $en ? 'These items are waiting for your approval. You can approve them directly.' : 'Diese Positionen warten auf Ihre Freigabe. Sie können sie direkt freigeben.'];
            case 'shipment':
                $links = [];
                foreach ($positions as $p) {
                    foreach (\is_array($p['tracking'] ?? null) ? $p['tracking'] : [] as $t) {
                        $links[] = ['label' => trim(($t['carrier'] ?? '') . ' ' . ($t['code'] ?? '')), 'url' => $t['url'] ?? null];
                    }
                }
                $links = array_values(array_map('unserialize', array_unique(array_map('serialize', $links))));

                return $links === [] ? null : ['type' => 'tracking', 'links' => $links,
                    'text' => $en ? 'Your shipment can be tracked here.' : 'Ihre Sendung können Sie hier verfolgen.'];
            case 'pickup':
                // Runde 36, S6-3 b: nur, wenn alles abholbereit ist (Vertrag 5.17.6 „wenn abholbereit“)
                return $pickupInfo === null || trim($pickupInfo) === '' || !self::pickupReady($positions) ? null
                    : ['type' => 'pickup', 'text' => trim($pickupInfo)];
            case 'offer':
                return ['type' => 'offer', 'url' => null,
                    'text' => $en ? 'You can create a quotation as PDF yourself: configure the product, put it in the cart and choose “Create quotation”.'
                        : 'Ein Angebot können Sie selbst als PDF erstellen: Produkt einstellen, in den Warenkorb legen und „Angebot erstellen“ wählen.'];
            default:
                return null;
        }
    }

    /**
     * Abholbereit: Jede Position, die noch kommt, steht auf dem Kundenstand `shipping_pickup_ready`; stornierte und schon
     * versendete bzw. zugestellte Positionen zählen nicht mit. Mindestens eine Position muss abholbereit sein.
     *
     * @param list<array<string, mixed>> $positions
     */
    public static function pickupReady(array $positions): bool
    {
        $ready = 0;
        foreach ($positions as $p) {
            $stage = $p['stage'] ?? null;
            if (\in_array($stage, [CustomerProgress::CANCELLED, CustomerProgress::SHIPPED, CustomerProgress::DELIVERED], true)) {
                continue;
            }
            if (($p['customerStage']['technicalName'] ?? null) !== 'shipping_pickup_ready') {
                return false;
            }
            ++$ready;
        }

        return $ready > 0;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!\is_string($value) && !is_numeric($value)) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
