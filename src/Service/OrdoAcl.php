<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;

/**
 * Rechte von Ordo (KONZEPT 7) – serverseitige Prüfung und Rollenvorschläge.
 *
 * Die Rechte-Schlüssel und ihre Entity-Rechte müssen mit der Administration übereinstimmen
 * (src/Resources/app/administration/src/module/ld-ordo/acl/index.js).
 */
final class OrdoAcl
{
    public const VIEWER = 'ld_ordo.viewer';
    public const EDITOR = 'ld_ordo.editor';
    public const CHEF = 'ld_ordo.chef';
    public const SERVICE = 'ld_ordo.service';
    public const ARTWORK = 'ld_ordo.artwork';
    public const PRODUCTION = 'ld_ordo.production';
    public const SHIPPING = 'ld_ordo.shipping';
    public const PURCHASE = 'ld_ordo.purchase';
    public const ADMIN = 'ld_ordo.admin';
    /** Einrichten: Stationen, Arbeitsplätze, Rollen und ihre Rechte (Vertrag 1.23, 5.14.3); nie automatisch. */
    public const SETUP = 'ld_ordo.setup';
    /** Einrichtung ansehen (F3, Vertrag 1.46, 5.29, Admin-Design 7.46): nur lesen; jede Rolle mit Arbeitsplatz bekommt es. */
    public const SETUP_VIEW = 'ld_ordo.setup_view';
    /** Ordo Archiv (8a): lesen und herunterladen, unabhängig vom Auftragsstand. */
    public const ARCHIVE = 'ld_ordo.archive';
    /** Stand je Position von Hand setzen (KONZEPT E25, admin-api.md 5.2). */
    public const STAGE = 'ld_ordo.stage';
    /** Zahlungstor E30 (admin-api.md 1.1, 5.3): Zahlung freigeben, Freigabe zurücknehmen, als bezahlt markieren. */
    public const PAYMENT_RELEASE = 'ld_ordo.payment_release';
    /** Reklamationen bearbeiten (admin-api.md 1.10, 5.7.12): anlegen, ändern, kommentieren, Mängelrüge, Rückfrage, ausführen, abschließen. */
    public const COMPLAINT = 'ld_ordo.complaint';
    /** Reklamationen entscheiden und wieder öffnen (ohne Betragsgrenze), setzt COMPLAINT voraus. */
    public const COMPLAINT_DECIDE = 'ld_ordo.complaint_decide';
    /** Datenservice nachberechnen (Vertrag 1.26, 5.17.4): nur von Hand nach Absprache mit dem Kunden; nie automatisch. */
    public const CHARGE = 'ld_ordo.charge';
    /** Positionen verschieben (Vertrag 1.52, 5.34.8/5.34.9): ohne `ld_ordo_position:update`; dazu muss man die Quelle bearbeiten dürfen. */
    public const MOVE = 'ld_ordo.move';
    /** Lesen der Reklamationen (in VIEWER). */
    public const COMPLAINT_READ = [
        'ld_ordo_complaint:read', 'ld_ordo_complaint_position:read', 'ld_ordo_complaint_comment:read',
        'ld_ordo_complaint_media:read', 'ld_ordo_complaint_history:read',
    ];
    public const MENSURA_PURCHASE = 'ld_mensura.purchase';

    /** Arbeitsbereich => Recht. Chef und Kundenservice dürfen in jedem Status handeln. */
    public const AREA_PRIVILEGES = [
        'artwork' => self::ARTWORK,
        'production' => self::PRODUCTION,
        'shipping' => self::SHIPPING,
    ];

    /** Entity-Rechte je Schlüssel (wie die Administration sie beim Speichern einer Rolle einträgt). */
    public const PRIVILEGES = [
        self::VIEWER => [
            'ld_ordo_order:read', 'ld_ordo_position:read', 'ld_ordo_event:read', 'ld_ordo_task:read', 'ld_ordo_stage:read',
            'ld_ordo_stage_translation:read', 'ld_ordo_stage_trigger:read', 'order:read', 'order_customer:read',
            'order_line_item:read', 'currency:read', 'state_machine:read', 'state_machine_state:read', 'state_machine_transition:read',
            ...self::COMPLAINT_READ,
            // „Verschieben“ (1.52, 5.34.3/5.34.4): Verschiebungen und Gründe lesen; schreiben nur der Kern
            'ld_ordo_move:read', 'ld_ordo_move_reason:read',
            // „Abweichung von der Bestellung“ (1.53, 5.35.2): lesen; schreiben nur der Kern
            'ld_ordo_deviation:read',
        ],
        self::EDITOR => [
            'ld_ordo_order:create', 'ld_ordo_order:update', 'ld_ordo_position:create', 'ld_ordo_position:update',
            'ld_ordo_event:create', 'state_machine_history:create', 'ld_supplier:read',
        ],
        self::CHEF => [],
        self::SERVICE => [],
        self::ARTWORK => ['ld_ordo_position:update', 'ld_ordo_event:create', 'state_machine_history:create'],
        self::PRODUCTION => ['ld_ordo_position:update', 'ld_ordo_event:create', 'state_machine_history:create'],
        self::SHIPPING => ['ld_ordo_position:update', 'ld_ordo_event:create', 'state_machine_history:create'],
        self::PURCHASE => [],
        // Statuskatalog pflegen (5.2)
        self::ADMIN => [
            'ld_ordo_stage:create', 'ld_ordo_stage:update', 'ld_ordo_stage:delete',
            'ld_ordo_stage_translation:create', 'ld_ordo_stage_translation:update', 'ld_ordo_stage_translation:delete',
            'ld_ordo_stage_trigger:create', 'ld_ordo_stage_trigger:update', 'ld_ordo_stage_trigger:delete',
            // Stationen und Arbeitsplätze einrichten (Vertrag 1.21 Entwurf, 5.12): lesen; schreiben nur über die Routen
            'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
            'acl_role:read',
        ],
        // Einrichtung ansehen (F3, 5.29): dieselben Leserechte wie Einrichten, ohne zu ändern
        self::SETUP_VIEW => [
            'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
            'ld_ordo_role:read', 'acl_role:read', 'acl_user_role:read', 'ld_ordo_move_rule:read',
        ],
        // Einrichten (5.14.3): Leserechte wie `setup_view`; schreiben nur über die Routen. Ab 1.46 (G-F4) hängen die Einrichte-Rechte
        // der anderen Plugins nicht mehr daran: Preise und Schnittstellen ändert nur, wer deren Recht ausdrücklich hat.
        self::SETUP => [
            'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
            'ld_ordo_role:read', 'acl_role:read', 'acl_user_role:read', 'ld_ordo_move_rule:read',
        ],
        self::ARCHIVE => ['ld_ordo_archive_file:read'],
        self::STAGE => [],
        self::PAYMENT_RELEASE => [],
        self::COMPLAINT => [],
        self::COMPLAINT_DECIDE => [],
        self::CHARGE => [],
        // 5.34.9: kein ld_ordo_position:update
        self::MOVE => ['ld_ordo_position:read', 'ld_ordo_move:read', 'ld_ordo_move:create', 'ld_ordo_move_reason:read', 'ld_ordo_event:create', 'ld_ordo_task:create'],
    ];

    /** Rollenvorschläge: Name => [Beschreibung, Schlüssel]. Werden nur angelegt, wenn der Name noch fehlt. */
    public const ROLES = [
        'Ordo – Chef' => ['Leitstand mit allen Arbeitsbereichen, Kennzahlen und EK/Marge (EK nur mit Mensura).',
            [self::VIEWER, self::EDITOR, self::CHEF, self::SERVICE, self::ARTWORK, self::PRODUCTION, self::SHIPPING, self::PURCHASE, self::MENSURA_PURCHASE, self::ADMIN, self::ARCHIVE, self::STAGE, self::PAYMENT_RELEASE, self::COMPLAINT, self::COMPLAINT_DECIDE, self::CHARGE]],
        'Ordo – Kundenservice' => ['Alle Aufträge bearbeiten, Status jeder Station ändern, Zahlungstor, Reklamationen bearbeiten und entscheiden, Notizen.',
            [self::VIEWER, self::EDITOR, self::SERVICE, self::ARCHIVE, self::STAGE, self::PAYMENT_RELEASE, self::COMPLAINT, self::COMPLAINT_DECIDE]],
        'Ordo – Datenprüfung' => ['Warteschlange Datenprüfung: prüfen, freigeben, zurückweisen, weiter an die nächste Station.',
            [self::VIEWER, self::ARTWORK, self::ARCHIVE, self::STAGE]],
        'Ordo – Produktion' => ['Warteschlange Produktion: Arbeit starten, abschließen, weiter an die nächste Station.',
            [self::VIEWER, self::PRODUCTION, self::ARCHIVE, self::STAGE]],
        'Ordo – Versand' => ['Warteschlange Versand: versandbereite Positionen versenden, weiter an die nächste Station.',
            [self::VIEWER, self::SHIPPING, self::ARCHIVE, self::STAGE]],
    ];

    /**
     * Zusatzrollen (Runde 36, S6-1 c): einzelne Rechte, die der Einrichter je Benutzer zusätzlich zur Arbeitsrolle vergibt.
     * Werden nur angelegt, wenn der Name noch fehlt (Migration1795003600ChargeRole); nie automatisch aus Arbeitsplätzen.
     */
    public const ADDON_ROLES = [
        'Ordo – Nachberechnen' => ['Zusatzrolle: Datenservice nachberechnen, nur nach Absprache mit dem Kunden. Einzelnen Benutzern '
            . 'zusätzlich zu ihrer Arbeitsrolle geben (Benutzer bearbeiten → Rollen). Chef und Shop-Admin dürfen es immer.',
            [self::VIEWER, self::CHARGE]],
    ];

    /**
     * Darf der Benutzer eine Position im Status $state weiterschalten? Automatik und Konsole immer;
     * Leitstand-Bearbeiter (Chef, Kundenservice) immer; sonst nur der Bereich, in dem die Position liegt.
     */
    /**
     * „Lieferant wechseln“ (intern ↔ Lieferant, 1.52.1, Benutzer: Kundenservice und Chef): Chef, Shop-Admin, System oder
     * `ld_ordo.editor` zusammen mit `ld_ordo.service`. Logistik hat `ld_ordo.editor`, aber kein `ld_ordo.service`.
     */
    public static function mayReroute(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->isAdmin() || $source->isAllowed(self::CHEF)) {
            return true;
        }

        return $source->isAllowed(self::EDITOR) && $source->isAllowed(self::SERVICE);
    }

    public static function mayHandle(?string $state, Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->isAdmin() || $source->isAllowed(self::EDITOR)) {
            return true;
        }
        foreach (self::AREA_PRIVILEGES as $area => $privilege) {
            if ($source->isAllowed($privilege) && \in_array($state, PositionState::AREAS[$area], true)) {
                return true;
            }
        }

        return false;
    }

    /** EK/Marge: eigenes Recht und das Mensura-Recht (INTEGRATION.md). Nie in die Store-API. */
    /**
     * Wer eine Zahlung endgültig auf „bezahlt“ setzt bzw. einen Nachweis bestätigt (ab 1.27, Welle 1 O4): Chef oder Buchhaltung
     * (`ld_pecunia.payment`). Ab U-2 (5.32.2) ohne Rückfall „ohne Pecunia“ (festes Paket).
     *
     * @return list<string>
     */
    public static function bookPaymentPrivileges(): array
    {
        return [self::CHEF, 'ld_pecunia.payment'];
    }

    /**
     * Eines der Rechte genügt; Shop-Admin und Automatik (kein Admin-Benutzer) immer.
     *
     * @param list<string> $privileges
     */
    public static function requireAny(Context $context, array $privileges): void
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->isAdmin()) {
            return;
        }
        foreach ($privileges as $privilege) {
            if ($source->isAllowed($privilege)) {
                return;
            }
        }
        throw new MissingPrivilegeException($privileges);
    }

    public static function canSeePurchase(Context $context): bool
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource) {
            return false;
        }

        return $source->isAdmin() || ($source->isAllowed(self::PURCHASE) && $source->isAllowed(self::MENSURA_PURCHASE));
    }

    /**
     * Alle Privilegien einer Rolle aus ihren Schlüsseln.
     *
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public static function expand(array $keys): array
    {
        $result = $keys;
        foreach ($keys as $key) {
            array_push($result, ...(self::PRIVILEGES[$key] ?? []));
        }

        return array_values(array_unique($result));
    }
}
