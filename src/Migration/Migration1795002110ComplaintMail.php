<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Reklamationen – Mails (Vertrag admin-api.md 1.10, 5.7.10): vier Mail-Typen mit Vorlage de-DE/en-GB und je einem
 * **aktiven** Flow mit „E-Mail senden“:
 * - „Ordo: Reklamation eingegangen“ (`ordo.complaint.created`, Kunde, Hinweis bei `late`)
 * - „Ordo: Reklamation – Rückfrage“ (`ordo.complaint.info_requested`, Kunde, Nachricht + Link ins Kundenkonto)
 * - „Ordo: Reklamation entschieden“ (`ordo.complaint.decided`, Kunde; ohne `documentTypeIds`, der Beleg hängt über
 *   die `documentId` aus Pecunias `settle()` an)
 * - „Ordo: Neue Reklamation“ (`ordo.complaint.created`, Mitarbeiter: Postfach des Shops aus den Stammdaten, ohne Adresse
 *   „Shop-Admin“; seit G-31, Migration 1795004610; im Flow änderbar)
 * Kundenmails gehen an den Kunden der Bestellung (Empfänger „Standard“); bei nicht sichtbaren Reklamationen gibt das
 * Ereignis keine Empfänger mit, dann geht keine Mail hinaus. Vorhandenes bleibt unverändert (Anpassungen bleiben).
 */
class Migration1795002110ComplaintMail extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE_CREATED = 'ld_ordo_complaint_created';
    public const TYPE_INFO = 'ld_ordo_complaint_info';
    public const TYPE_DECIDED = 'ld_ordo_complaint_decided';
    public const TYPE_STAFF = 'ld_ordo_complaint_staff';
    public const TYPES = [self::TYPE_CREATED, self::TYPE_INFO, self::TYPE_DECIDED, self::TYPE_STAFF];

    /** Typ => [Flow-Schlüssel, Ereignis, Empfänger] */
    public const FLOWS = [
        self::TYPE_CREATED => ['complaint_created', 'ordo.complaint.created', 'default'],
        self::TYPE_INFO => ['complaint_info', 'ordo.complaint.info_requested', 'default'],
        self::TYPE_DECIDED => ['complaint_decided', 'ordo.complaint.decided', 'default'],
        self::TYPE_STAFF => ['complaint_staff', 'ordo.complaint.created', 'admin'],
    ];

    private const STYLE = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';

    private const TYPES_DE = "{% set ldTypes = {transport_damage: 'Transportschaden', print_error: 'Druckfehler', wrong_item: 'Falscher Artikel', wrong_quantity: 'Falsche Menge', wrong_config: 'Falsche Ausführung', other: 'Sonstiges'} %}";
    private const TYPES_EN = "{% set ldTypes = {transport_damage: 'Transport damage', print_error: 'Printing error', wrong_item: 'Wrong item', wrong_quantity: 'Wrong quantity', wrong_config: 'Wrong configuration', other: 'Other'} %}";

    /** Volltest 2 Teil 2 V-15: Herkunft der Reklamation in Worten (`ComplaintRules::CHANNELS`) */
    public const CHANNELS_DE = "{% set ldChannels = {portal: 'Partnerportal', storefront: 'Kundenkonto im Shop', phone: 'Telefon', mail: 'E-Mail', other: 'Sonstiges'} %}";
    public const IN_TIME_DE = "Ihre Meldung ist fristgerecht eingegangen (Meldefrist bis {{ complaint.deadlineAt|date('d.m.Y') }}).";
    public const IN_TIME_EN = "Your report was received within the notification period (until {{ complaint.deadlineAt|date('d/m/Y') }}).";
    public const CHANNELS_EN = "{% set ldChannels = {portal: 'Partner portal', storefront: 'Customer account in the shop', phone: 'Phone', mail: 'E-mail', other: 'Other'} %}";

    private const POSITIONS_DE = <<<'TWIG'
<table cellpadding="4" cellspacing="0" style="border-collapse:collapse">
<tr><th align="left">Position</th><th align="left">Artikel</th><th align="right">Menge</th></tr>
{% for p in complaint.positions %}<tr><td>{{ p.reference }}</td><td>{{ p.label|escape }}</td><td align="right">{{ p.quantity }}</td></tr>
{% endfor %}</table>
TWIG;
    private const POSITIONS_EN = <<<'TWIG'
<table cellpadding="4" cellspacing="0" style="border-collapse:collapse">
<tr><th align="left">Item</th><th align="left">Product</th><th align="right">Quantity</th></tr>
{% for p in complaint.positions %}<tr><td>{{ p.reference }}</td><td>{{ p.label|escape }}</td><td align="right">{{ p.quantity }}</td></tr>
{% endfor %}</table>
TWIG;
    private const PLAIN_POSITIONS = "{% for p in complaint.positions %}- {{ p.reference }}: {{ p.label }} × {{ p.quantity }}\n{% endfor %}";

    private const LINK = "{{ rawUrl('frontend.account.order.single.page', {deepLinkCode: order.deepLinkCode}, salesChannel.domains|first.url) }}";

    public function getCreationTimestamp(): int
    {
        return 1795002110;
    }

    public static function flowId(string $type): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.' . self::FLOWS[$type][0]);
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $meta = self::meta();
        $texts = self::texts();
        $written = false;
        foreach (self::TYPES as $type) {
            [$typeId, $templateId] = $this->mailTemplate($connection, $now, $type, $meta[$type]['names'], $meta[$type]['descriptions'], $texts[$type]);
            $written = $this->flow($connection, $now, $type, $meta[$type]['flow'], $meta[$type]['flowDescription'], $typeId, $templateId) || $written;
        }
        if ($written) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** @return array<string, array{names: array{0: string, 1: string}, descriptions: array{0: string, 1: string}, flow: string, flowDescription: string}> */
    public static function meta(): array
    {
        $hint = ' Text unter E-Mail-Vorlagen „%s“.';

        return [
            self::TYPE_CREATED => [
                'names' => ['Ordo: Reklamation eingegangen', 'Ordo: complaint received'],
                'descriptions' => ['Ordo: Eingangsbestätigung der Reklamation an den Kunden', 'Ordo: confirmation of the complaint to the customer'],
                'flow' => 'Ordo: Reklamation eingegangen (Kunde)',
                'flowDescription' => 'Mitgeliefert von Ordo (Reklamationen). Bestätigt dem Kunden den Eingang seiner Reklamation, mit Hinweis bei Meldung nach der Frist. Nicht für den Kunden sichtbare Reklamationen bekommen keine Mail.' . \sprintf($hint, 'Ordo: Reklamation eingegangen'),
            ],
            self::TYPE_INFO => [
                'names' => ['Ordo: Reklamation – Rückfrage', 'Ordo: complaint – query'],
                'descriptions' => ['Ordo: Rückfrage zur Reklamation an den Kunden', 'Ordo: query about the complaint to the customer'],
                'flow' => 'Ordo: Reklamation – Rückfrage (Kunde)',
                'flowDescription' => 'Mitgeliefert von Ordo (Reklamationen). Schickt die Rückfrage des Kundenservice (weitere Fotos/Angaben) mit Link ins Kundenkonto.' . \sprintf($hint, 'Ordo: Reklamation – Rückfrage'),
            ],
            self::TYPE_DECIDED => [
                'names' => ['Ordo: Reklamation entschieden', 'Ordo: complaint decided'],
                'descriptions' => ['Ordo: Entscheidung zur Reklamation an den Kunden', 'Ordo: decision on the complaint to the customer'],
                'flow' => 'Ordo: Reklamation entschieden (Kunde)',
                'flowDescription' => 'Mitgeliefert von Ordo (Reklamationen). Teilt dem Kunden die Entscheidung mit; eine Gutschrift aus Pecunia hängt Ordo selbst an (keine Belegtypen im Flow nötig).' . \sprintf($hint, 'Ordo: Reklamation entschieden'),
            ],
            self::TYPE_STAFF => [
                'names' => ['Ordo: Neue Reklamation', 'Ordo: new complaint'],
                'descriptions' => ['Ordo: Hinweis auf eine neue Reklamation an die Mitarbeiter', 'Ordo: notice of a new complaint to staff'],
                'flow' => 'Ordo: Neue Reklamation (Mitarbeiter)',
                'flowDescription' => 'Mitgeliefert von Ordo (Reklamationen). ' . Migration1795004610ComplaintStaffRecipient::DESCRIPTION_NEW . \sprintf($hint, 'Ordo: Neue Reklamation'),
            ],
        ];
    }

    /** @return array<string, array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}}> */
    /** Sätze vor 1.39 (Migration 1795004200 tauscht sie in unveränderten Vorlagen); Schlüssel = Satz vor 1.39, Wert = Satz ab 1.39 */
    public const REPRODUCTION_SENTENCES = [
        'Wir fertigen die betroffenen Positionen für Sie neu an. Den Liefertermin teilen wir Ihnen mit.' => 'Wir fertigen die betroffenen Positionen für Sie neu an. {% if complaint.replacementDueDate %}Die Lieferung ist voraussichtlich am {{ complaint.replacementDueDate|date(\'d.m.Y\') }}.{% else %}Den Liefertermin teilen wir Ihnen mit.{% endif %}',
        'We will reproduce the affected items for you and let you know the delivery date.' => 'We will reproduce the affected items for you. {% if complaint.replacementDueDate %}Expected delivery: {{ complaint.replacementDueDate|date(\'d/m/Y\') }}.{% else %}We will let you know the delivery date.{% endif %}',
    ];

    public static function texts(): array
    {
        // F17 (1.43.5): Anrede mit Rückfall ohne Namen, Migration 1795004720
        $greetDe = Migration1795004720MailGreeting::GREETING_DE;
        $greetEn = Migration1795004720MailGreeting::GREETING_EN;
        $byeDe = 'Mit freundlichen Grüßen';
        $byeEn = 'Kind regards';
        $shop = '{{ salesChannel.translated.name }}';
        $lateDe = "Ihre Meldung ist nach der Meldefrist{% if complaint.deadlineAt %} (bis {{ complaint.deadlineAt|date('d.m.Y') }}){% endif %} eingegangen. Wir prüfen sie trotzdem; Ansprüche können dadurch eingeschränkt sein.";
        $lateEn = "Your report was received after the notification period{% if complaint.deadlineAt %} (until {{ complaint.deadlineAt|date('d/m/Y') }}){% endif %}. We will still review it; your claims may be limited as a result.";

        // Volltest 2 Teil 2 V-16: Eingangsbestätigung nennt die Meldefrist auch bei rechtzeitiger Meldung
        $inTimeDe = self::IN_TIME_DE;
        $inTimeEn = self::IN_TIME_EN;

        $decisionDe = "{% set ldAmount = complaint.decisionAmount is not null and complaint.currencyIsoCode ? complaint.decisionAmount|currency(complaint.currencyIsoCode) : '' %}"
            . "{% if complaint.resolution == 'reproduction' %}Wir fertigen die betroffenen Positionen für Sie neu an. {% if complaint.replacementDueDate %}Die Lieferung ist voraussichtlich am {{ complaint.replacementDueDate|date('d.m.Y') }}.{% else %}Den Liefertermin teilen wir Ihnen mit.{% endif %}"
            . "{% elseif complaint.resolution == 'price_reduction' %}Wir gewähren Ihnen eine Preisminderung{% if complaint.decisionPercent %} von {{ complaint.decisionPercent }} %{% endif %}{% if ldAmount %} ({{ ldAmount }}){% endif %}."
            . "{% elseif complaint.resolution == 'credit_full' %}Wir schreiben Ihnen den Betrag der betroffenen Positionen{% if ldAmount %} ({{ ldAmount }}){% endif %} vollständig gut."
            . "{% else %}Nach sorgfältiger Prüfung können wir Ihre Reklamation leider nicht anerkennen.{% endif %}";
        $decisionEn = "{% set ldAmount = complaint.decisionAmount is not null and complaint.currencyIsoCode ? complaint.decisionAmount|currency(complaint.currencyIsoCode) : '' %}"
            . "{% if complaint.resolution == 'reproduction' %}We will reproduce the affected items for you. {% if complaint.replacementDueDate %}Expected delivery: {{ complaint.replacementDueDate|date('d/m/Y') }}.{% else %}We will let you know the delivery date.{% endif %}"
            . "{% elseif complaint.resolution == 'price_reduction' %}We grant you a price reduction{% if complaint.decisionPercent %} of {{ complaint.decisionPercent }} %{% endif %}{% if ldAmount %} ({{ ldAmount }}){% endif %}."
            . "{% elseif complaint.resolution == 'credit_full' %}We will credit you the full amount of the affected items{% if ldAmount %} ({{ ldAmount }}){% endif %}."
            . "{% else %}After careful review we are unfortunately unable to accept your complaint.{% endif %}";
        $documentDe = '{% if complaint.documentNumber %}Den Beleg {{ complaint.documentNumber }} finden Sie im Anhang.{% endif %}';
        $documentEn = '{% if complaint.documentNumber %}Please find document {{ complaint.documentNumber }} attached.{% endif %}';

        return [
            self::TYPE_CREATED => [
                'de' => [
                    'subject' => 'Ihre Reklamation {{ complaint.number }} ist eingegangen',
                    'html' => self::STYLE . "\n" . self::TYPES_DE . "\n<p>{$greetDe}</p>\n"
                        . "<p>vielen Dank für Ihre Meldung zur Bestellung {{ order.orderNumber }}. Wir haben Ihre Reklamation unter der Nummer <strong>{{ complaint.number }}</strong> aufgenommen ({{ ldTypes[complaint.problemType] ?? complaint.problemType }}) und prüfen sie.</p>\n"
                        . self::POSITIONS_DE . "\n"
                        . "{% if complaint.late %}<p><strong>Hinweis:</strong> {$lateDe}</p>{% endif %}\n"
                        . "{% if not complaint.late and complaint.deadlineAt %}<p>{$inTimeDe}</p>{% endif %}\n"
                        . "<p>Sobald wir entschieden haben oder noch etwas von Ihnen brauchen, melden wir uns.</p>\n"
                        . "<p>{$byeDe}<br>{$shop}</p>\n</div>",
                    'plain' => self::TYPES_DE . "{$greetDe}\n\n"
                        . "vielen Dank für Ihre Meldung zur Bestellung {{ order.orderNumber }}. Wir haben Ihre Reklamation unter der Nummer {{ complaint.number }} aufgenommen ({{ ldTypes[complaint.problemType] ?? complaint.problemType }}) und prüfen sie.\n\n"
                        . self::PLAIN_POSITIONS . "\n\n"
                        . "{% if complaint.late %}Hinweis: {$lateDe}\n\n{% endif %}"
                        . "{% if not complaint.late and complaint.deadlineAt %}{$inTimeDe}\n\n{% endif %}"
                        . "Sobald wir entschieden haben oder noch etwas von Ihnen brauchen, melden wir uns.\n\n"
                        . "{$byeDe}\n{$shop}",
                ],
                'en' => [
                    'subject' => 'Your complaint {{ complaint.number }} has been received',
                    'html' => self::STYLE . "\n" . self::TYPES_EN . "\n<p>{$greetEn}</p>\n"
                        . "<p>thank you for your report on order {{ order.orderNumber }}. We have registered your complaint under number <strong>{{ complaint.number }}</strong> ({{ ldTypes[complaint.problemType] ?? complaint.problemType }}) and are reviewing it.</p>\n"
                        . self::POSITIONS_EN . "\n"
                        . "{% if complaint.late %}<p><strong>Please note:</strong> {$lateEn}</p>{% endif %}\n"
                        . "{% if not complaint.late and complaint.deadlineAt %}<p>{$inTimeEn}</p>{% endif %}\n"
                        . "<p>We will get back to you as soon as we have decided or need anything else from you.</p>\n"
                        . "<p>{$byeEn}<br>{$shop}</p>\n</div>",
                    'plain' => self::TYPES_EN . "{$greetEn}\n\n"
                        . "thank you for your report on order {{ order.orderNumber }}. We have registered your complaint under number {{ complaint.number }} ({{ ldTypes[complaint.problemType] ?? complaint.problemType }}) and are reviewing it.\n\n"
                        . self::PLAIN_POSITIONS . "\n\n"
                        . "{% if complaint.late %}Please note: {$lateEn}\n\n{% endif %}"
                        . "{% if not complaint.late and complaint.deadlineAt %}{$inTimeEn}\n\n{% endif %}"
                        . "We will get back to you as soon as we have decided or need anything else from you.\n\n"
                        . "{$byeEn}\n{$shop}",
                ],
            ],
            self::TYPE_INFO => [
                'de' => [
                    'subject' => 'Rückfrage zu Ihrer Reklamation {{ complaint.number }}',
                    'html' => self::STYLE . "\n<p>{$greetDe}</p>\n"
                        . "<p>zu Ihrer Reklamation <strong>{{ complaint.number }}</strong> (Bestellung {{ order.orderNumber }}) brauchen wir noch etwas von Ihnen:</p>\n"
                        . "<blockquote style=\"margin:0 0 1em;padding:8px 12px;border-left:3px solid #ccc\">{{ complaint.message|escape|nl2br }}</blockquote>\n"
                        . '<p>Bitte antworten Sie in Ihrem Kundenkonto bei der Bestellung (<a href="' . self::LINK . '">Bestellung öffnen</a>) oder einfach auf diese E-Mail. Bis dahin ruht die Bearbeitung.</p>' . "\n"
                        . "<p>{$byeDe}<br>{$shop}</p>\n</div>",
                    'plain' => "{$greetDe}\n\n"
                        . "zu Ihrer Reklamation {{ complaint.number }} (Bestellung {{ order.orderNumber }}) brauchen wir noch etwas von Ihnen:\n\n"
                        . "{{ complaint.message }}\n\n"
                        . 'Bitte antworten Sie in Ihrem Kundenkonto bei der Bestellung (' . self::LINK . ") oder einfach auf diese E-Mail. Bis dahin ruht die Bearbeitung.\n\n"
                        . "{$byeDe}\n{$shop}",
                ],
                'en' => [
                    'subject' => 'Query about your complaint {{ complaint.number }}',
                    'html' => self::STYLE . "\n<p>{$greetEn}</p>\n"
                        . "<p>we need a little more from you regarding your complaint <strong>{{ complaint.number }}</strong> (order {{ order.orderNumber }}):</p>\n"
                        . "<blockquote style=\"margin:0 0 1em;padding:8px 12px;border-left:3px solid #ccc\">{{ complaint.message|escape|nl2br }}</blockquote>\n"
                        . '<p>Please reply in your customer account at the order (<a href="' . self::LINK . '">open order</a>) or simply reply to this e-mail. Processing is on hold until then.</p>' . "\n"
                        . "<p>{$byeEn}<br>{$shop}</p>\n</div>",
                    'plain' => "{$greetEn}\n\n"
                        . "we need a little more from you regarding your complaint {{ complaint.number }} (order {{ order.orderNumber }}):\n\n"
                        . "{{ complaint.message }}\n\n"
                        . 'Please reply in your customer account at the order (' . self::LINK . ") or simply reply to this e-mail. Processing is on hold until then.\n\n"
                        . "{$byeEn}\n{$shop}",
                ],
            ],
            self::TYPE_DECIDED => [
                'de' => [
                    'subject' => 'Entscheidung zu Ihrer Reklamation {{ complaint.number }}',
                    'html' => self::STYLE . "\n<p>{$greetDe}</p>\n"
                        . "<p>wir haben Ihre Reklamation <strong>{{ complaint.number }}</strong> (Bestellung {{ order.orderNumber }}) geprüft.</p>\n"
                        . "<p>{$decisionDe}</p>\n"
                        . "{% if complaint.message %}<p>{{ complaint.message|escape|nl2br }}</p>{% endif %}\n"
                        . "{% if complaint.documentNumber %}<p>{$documentDe}</p>{% endif %}\n"
                        . "<p>Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.</p>\n"
                        . "<p>{$byeDe}<br>{$shop}</p>\n</div>",
                    'plain' => "{$greetDe}\n\n"
                        . "wir haben Ihre Reklamation {{ complaint.number }} (Bestellung {{ order.orderNumber }}) geprüft.\n\n"
                        . "{$decisionDe}\n\n"
                        . "{% if complaint.message %}{{ complaint.message }}\n\n{% endif %}"
                        . "{% if complaint.documentNumber %}{$documentDe}\n\n{% endif %}"
                        . "Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.\n\n"
                        . "{$byeDe}\n{$shop}",
                ],
                'en' => [
                    'subject' => 'Decision on your complaint {{ complaint.number }}',
                    'html' => self::STYLE . "\n<p>{$greetEn}</p>\n"
                        . "<p>we have reviewed your complaint <strong>{{ complaint.number }}</strong> (order {{ order.orderNumber }}).</p>\n"
                        . "<p>{$decisionEn}</p>\n"
                        . "{% if complaint.message %}<p>{{ complaint.message|escape|nl2br }}</p>{% endif %}\n"
                        . "{% if complaint.documentNumber %}<p>{$documentEn}</p>{% endif %}\n"
                        . "<p>Any questions? Just reply to this e-mail.</p>\n"
                        . "<p>{$byeEn}<br>{$shop}</p>\n</div>",
                    'plain' => "{$greetEn}\n\n"
                        . "we have reviewed your complaint {{ complaint.number }} (order {{ order.orderNumber }}).\n\n"
                        . "{$decisionEn}\n\n"
                        . "{% if complaint.message %}{{ complaint.message }}\n\n{% endif %}"
                        . "{% if complaint.documentNumber %}{$documentEn}\n\n{% endif %}"
                        . "Any questions? Just reply to this e-mail.\n\n"
                        . "{$byeEn}\n{$shop}",
                ],
            ],
            self::TYPE_STAFF => [
                'de' => [
                    'subject' => 'Neue Reklamation {{ complaint.number }} zu Bestellung {{ order.orderNumber }}',
                    'html' => self::STYLE . "\n" . self::TYPES_DE . "\n"
                        . "<p>Zu Bestellung {{ order.orderNumber }} ({{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}) ist die Reklamation <strong>{{ complaint.number }}</strong> eingegangen.</p>\n"
                        . "<p>Art: {{ ldTypes[complaint.problemType] ?? complaint.problemType }} · Herkunft: " . self::CHANNELS_DE . "{{ ldChannels[complaint.channel] ?? complaint.channel }}{% if complaint.receivedAt %} · Ware erhalten: {{ complaint.receivedAt|date('d.m.Y') }}{% endif %}</p>\n"
                        . "{% if complaint.late %}<p><strong>Nach der Meldefrist</strong>{% if complaint.deadlineAt %} (bis {{ complaint.deadlineAt|date('d.m.Y') }}){% endif %}.</p>{% endif %}\n"
                        . self::POSITIONS_DE . "\n"
                        . "{% if not complaint.visibleToCustomer %}<p>Für den Kunden nicht sichtbar angelegt.</p>{% endif %}\n"
                        . "<p>Bitte im Ordo-Arbeitsplatz „Kundenservice“ prüfen (Aufgabe „Reklamation prüfen“).</p>\n</div>",
                    'plain' => self::TYPES_DE
                        . "Zu Bestellung {{ order.orderNumber }} ({{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}) ist die Reklamation {{ complaint.number }} eingegangen.\n\n"
                        . "Art: {{ ldTypes[complaint.problemType] ?? complaint.problemType }} · Herkunft: " . self::CHANNELS_DE . "{{ ldChannels[complaint.channel] ?? complaint.channel }}{% if complaint.receivedAt %} · Ware erhalten: {{ complaint.receivedAt|date('d.m.Y') }}{% endif %}\n\n"
                        . "{% if complaint.late %}Nach der Meldefrist{% if complaint.deadlineAt %} (bis {{ complaint.deadlineAt|date('d.m.Y') }}){% endif %}.\n{% endif %}\n\n"
                        . self::PLAIN_POSITIONS . "\n\n"
                        . "{% if not complaint.visibleToCustomer %}Für den Kunden nicht sichtbar angelegt.\n\n{% endif %}"
                        . 'Bitte im Ordo-Arbeitsplatz „Kundenservice“ prüfen (Aufgabe „Reklamation prüfen“).',
                ],
                'en' => [
                    'subject' => 'New complaint {{ complaint.number }} on order {{ order.orderNumber }}',
                    'html' => self::STYLE . "\n" . self::TYPES_EN . "\n"
                        . "<p>Complaint <strong>{{ complaint.number }}</strong> has been received for order {{ order.orderNumber }} ({{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}).</p>\n"
                        . "<p>Type: {{ ldTypes[complaint.problemType] ?? complaint.problemType }} · Channel: " . self::CHANNELS_EN . "{{ ldChannels[complaint.channel] ?? complaint.channel }}{% if complaint.receivedAt %} · Goods received: {{ complaint.receivedAt|date('d/m/Y') }}{% endif %}</p>\n"
                        . "{% if complaint.late %}<p><strong>After the notification period</strong>{% if complaint.deadlineAt %} (until {{ complaint.deadlineAt|date('d/m/Y') }}){% endif %}.</p>{% endif %}\n"
                        . self::POSITIONS_EN . "\n"
                        . "{% if not complaint.visibleToCustomer %}<p>Created as not visible to the customer.</p>{% endif %}\n"
                        . "<p>Please review it in the Ordo workspace “Customer service” (task “Review complaint”).</p>\n</div>",
                    'plain' => self::TYPES_EN
                        . "Complaint {{ complaint.number }} has been received for order {{ order.orderNumber }} ({{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}).\n\n"
                        . "Type: {{ ldTypes[complaint.problemType] ?? complaint.problemType }} · Channel: " . self::CHANNELS_EN . "{{ ldChannels[complaint.channel] ?? complaint.channel }}{% if complaint.receivedAt %} · Goods received: {{ complaint.receivedAt|date('d/m/Y') }}{% endif %}\n\n"
                        . "{% if complaint.late %}After the notification period{% if complaint.deadlineAt %} (until {{ complaint.deadlineAt|date('d/m/Y') }}){% endif %}.\n{% endif %}\n\n"
                        . self::PLAIN_POSITIONS . "\n\n"
                        . "{% if not complaint.visibleToCustomer %}Created as not visible to the customer.\n\n{% endif %}"
                        . 'Please review it in the Ordo workspace “Customer service” (task “Review complaint”).',
                ],
            ],
        ];
    }

    /** Beispieldaten für die Vorschau der Vorlage. */
    private static function sample(): array
    {
        return [
            'order' => ['orderNumber' => '270001', 'deepLinkCode' => 'abc', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
            'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
            'complaint' => [
                'number' => 'REKLA_270001 - 1', 'problemType' => 'print_error', 'channel' => 'storefront', 'late' => false,
                'receivedAt' => '2026-12-04', 'deadlineAt' => '2026-12-08', 'visibleToCustomer' => true, 'currencyIsoCode' => 'EUR',
                'positions' => [['reference' => 'REKLA_270001 - 1', 'label' => 'Flyer DIN A5', 'quantity' => 500]],
                'message' => 'Bitte schicken Sie uns ein Foto der Rückseite.', 'resolution' => 'price_reduction',
                'decisionAmount' => 25.0, 'decisionPercent' => null, 'documentNumber' => null,
            ],
        ];
    }

    /** Legt den Flow an, wenn es ihn noch nicht gibt; true, wenn geschrieben. */
    private function flow(Connection $connection, string $now, string $type, string $name, string $description, string $typeId, string $templateId): bool
    {
        $flowHex = self::flowId($type);
        $flowId = Uuid::fromHexToBytes($flowHex);
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE id = :id', ['id' => $flowId])) {
            return false;
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => $name,
            'description' => $description,
            'event_name' => self::FLOWS[$type][1],
            'priority' => 1,
            'invalid' => 0,
            'active' => 1,
            'created_at' => $now,
        ]);
        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex($flowHex . '.mail')),
            'flow_id' => $flowId,
            'action_name' => 'action.mail.send',
            'config' => json_encode([
                // G-31: interne Mail an das Postfach des Shops (ohne Adresse wie bisher „Shop-Admin“)
                'recipient' => self::FLOWS[$type][2] === 'admin' ? Migration1795004610ComplaintStaffRecipient::recipient($connection) : ['type' => self::FLOWS[$type][2], 'data' => []],
                'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                'documentTypeIds' => [],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $now,
        ]);

        return true;
    }

    /**
     * @param array{0: string, 1: string} $typeNames
     * @param array{0: string, 1: string} $descriptions
     * @param array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} $texts
     *
     * @return array{0: string, 1: string} Bytes von Typ und Vorlage (vorhandene werden wiederverwendet)
     */
    private function mailTemplate(Connection $connection, string $now, string $technicalName, array $typeNames, array $descriptions, array $texts): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => $technicalName]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => $technicalName,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode(self::sample(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => $typeNames[0]],
                ['mail_template_type_id' => $typeId, 'name' => $typeNames[1]],
            ), $connection);
        }

        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 1,
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_translation', new Translations(
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['de']['subject'],
                    'description' => $descriptions[0], 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain'],
                ],
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['en']['subject'],
                    'description' => $descriptions[1], 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain'],
                ],
            ), $connection);
        }

        return [$typeId, $templateId];
    }
}
