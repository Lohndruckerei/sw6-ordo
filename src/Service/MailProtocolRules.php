<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Regeln der Mail-Übersicht (B2, Vertrag 1.40, Protokolltyp `mail_sent`), ohne Shopware testbar: zu welcher Bestellung eine Mail
 * gehört, ob sie an den Kunden ging, und was ins Protokoll kommt (ohne Inhalt der Mail).
 */
final class MailProtocolRules
{
    public const MAX_SUBJECT = 300;
    public const MAX_RECIPIENTS = 10;

    private function __construct()
    {
    }

    /**
     * Bestellung der Mail: `templateData.order` (Entity oder Array mit `id`), sonst `templateData.orderId`, sonst `data.orderId`.
     *
     * @param array<string, mixed> $templateData
     * @param array<string, mixed> $data
     */
    public static function orderId(array $templateData, array $data): ?string
    {
        $order = $templateData['order'] ?? null;
        $candidates = [];
        if (\is_object($order) && method_exists($order, 'getId')) {
            $candidates[] = $order->getId();
        } elseif (\is_array($order)) {
            $candidates[] = $order['id'] ?? null;
        }
        $candidates[] = $templateData['orderId'] ?? null;
        $candidates[] = $data['orderId'] ?? null;
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && Uuid::isValid(strtolower($candidate))) {
                return strtolower($candidate);
            }
        }

        return null;
    }

    /**
     * Protokolleintrag: `message` „Mail an den Kunden: <Betreff>“ bzw. „Mail an <Empfänger>: <Betreff>“; `payload` mit Betreff,
     * Empfängern (nur Adressen), `toCustomer`, Auslöser (`eventName`, Vorlage `templateType`/`templateName`).
     *
     * @param array<mixed> $recipients Shopware: Adresse => Name
     *
     * @return array{message: string, payload: array<string, mixed>}
     */
    public static function entry(string $subject, array $recipients, ?string $customerEmail, ?string $eventName, ?string $templateType, ?string $templateName): array
    {
        $addresses = [];
        foreach ($recipients as $key => $value) {
            $address = \is_string($key) && str_contains($key, '@') ? $key : (\is_string($value) && str_contains($value, '@') ? $value : null);
            if ($address !== null) {
                $addresses[] = strtolower(trim($address));
            }
        }
        $addresses = \array_slice(array_values(array_unique($addresses)), 0, self::MAX_RECIPIENTS);
        $toCustomer = $customerEmail !== null && $customerEmail !== '' && \in_array(strtolower($customerEmail), $addresses, true);
        $subject = mb_substr(trim($subject), 0, self::MAX_SUBJECT);

        return [
            'message' => ($toCustomer ? 'Mail an den Kunden: ' : 'Mail an ' . (implode(', ', $addresses) ?: '–') . ': ') . $subject,
            'payload' => [
                'subject' => $subject,
                'recipients' => $addresses,
                'toCustomer' => $toCustomer,
                'eventName' => $eventName,
                'templateType' => $templateType,
                'templateName' => $templateName,
            ],
        ];
    }
}
