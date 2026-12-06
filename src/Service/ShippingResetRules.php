<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * „Auf Teilweise versendet zurücksetzen“ (F25 a, Vertrag 1.7, 5.2), ohne Shopware testbar: wann die Aktion erlaubt ist,
 * auf welchen Status die Position zurückgeht und die Texte fürs Protokoll.
 */
final class ShippingResetRules
{
    public const TYPE = 'shipping_reset';
    public const STAGE_PARTIAL = 'shipping_partially_shipped';
    public const STAGE_SHIPPED = 'shipping_shipped';

    /** Status, auf die zurückgesetzt wird; steht die Position schon dort (nur der Stand war „Komplett versendet“), bleibt er. */
    public const TARGET_STATES = [PositionState::SUPPLIER_ORDERED, PositionState::READY_TO_SHIP];

    /** Nur aus Status `shipped` oder Stand „Komplett versendet“. */
    public static function allowed(?string $state, ?string $stageName): bool
    {
        return $state === PositionState::SHIPPED || $stageName === self::STAGE_SHIPPED;
    }

    /** Status danach: mit Lieferantenbestellung bzw. Ziel Lieferant `supplier_ordered`, sonst `ready_to_ship`. */
    public static function targetState(?string $target, bool $hasSupplierOrder): string
    {
        return $hasSupplierOrder || $target === AssignmentService::TARGET_SUPPLIER ? PositionState::SUPPLIER_ORDERED : PositionState::READY_TO_SHIP;
    }

    /** Übergang der Status-Maschine oder null, wenn der Status bleibt (nicht `shipped`). */
    public static function action(?string $state, string $targetState): ?string
    {
        return $state === PositionState::SHIPPED ? PositionState::MOVE_PREFIX . $targetState : null;
    }

    /** Grund Pflicht, gekürzt; sonst InvalidArgumentException. */
    public static function assertReason(?string $reason): string
    {
        $reason = $reason !== null ? mb_substr(trim($reason), 0, 500) : '';
        if ($reason === '') {
            throw new \InvalidArgumentException('Bitte einen Grund angeben, z. B. „Kunde meldet: 2 von 5 Kartons fehlen“.');
        }

        return $reason;
    }

    public static function reason(string $reason): string
    {
        return 'Auf Teilweise versendet zurückgesetzt: ' . $reason;
    }

    public static function reopenReason(?string $positionLabel, string $reason): string
    {
        return \sprintf('Abschluss zurückgenommen: Position%s auf Teilweise versendet zurückgesetzt (%s)',
            $positionLabel !== null && $positionLabel !== '' ? ' „' . $positionLabel . '“' : '', $reason);
    }

    public static function message(string $reason, ?string $from, string $to, int $reopened): string
    {
        $state = static fn (?string $name): string => PositionState::STATES[$name][0] ?? (string) $name;
        $change = $from === $to ? \sprintf('Status bleibt „%s“', $state($to)) : \sprintf('Status „%s“ → „%s“', $state($from), $state($to));

        return \sprintf('Auf Teilweise versendet zurückgesetzt (%s, Stand „Teilweise versendet“%s): %s', $change,
            $reopened > 0 ? \sprintf(', Abschluss des Auftrags zurückgenommen, %d %s wieder „Komplett versendet“', $reopened, $reopened === 1 ? 'Position' : 'Positionen') : '',
            $reason);
    }
}
