<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Migration\Migration1795002500Offer;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

/**
 * Mail „Ordo: Angebot“ (Vertrag 5.9.2): Vorlage `ld_ordo_offer` in der Sprache des Angebots (Rückfall Systemsprache),
 * PDF im Anhang, Link zum gespeicherten Warenkorb. Direkt über Shopwares MailService – ein Angebot hat keine Bestellung,
 * an der ein Flow hängen könnte; Text und Absender sind unter E-Mail-Vorlagen anpassbar.
 */
class OfferMailer
{
    public function __construct(
        private readonly AbstractMailService $mailService,
        private readonly Connection $connection,
        private readonly EntityRepository $salesChannelRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $offer Inhalt mit `deepLink`
     *
     * @return bool true = Shopware hat die Mail angenommen
     */
    public function send(array $offer, string $email, string $pdf, string $salesChannelId, string $languageId): bool
    {
        $template = $this->template($languageId);
        if ($template === null) {
            return false;
        }
        $context = new Context(new SystemSource(), [], Defaults::CURRENCY, array_values(array_unique([$languageId, Defaults::LANGUAGE_SYSTEM])));
        $salesChannel = $this->salesChannelRepository->search(new Criteria([$salesChannelId]), $context)->first();

        $result = $this->mailService->send([
            'recipients' => [$email => $email],
            'senderName' => $template['sender_name'] ?? '',
            'salesChannelId' => $salesChannelId,
            'subject' => $template['subject'] ?? '',
            'contentHtml' => $template['content_html'] ?? '',
            'contentPlain' => $template['content_plain'] ?? '',
            'binAttachments' => [[
                'content' => $pdf,
                'fileName' => OfferRules::filename((string) $offer['number'], (string) $offer['language']),
                'mimeType' => 'application/pdf',
            ]],
        ], $context, ['offer' => $offer, 'salesChannel' => $salesChannel]);

        return $result !== null;
    }

    /** @return array<string, string|null>|null Übersetzung der Vorlage (Sprache des Angebots, sonst Systemsprache) */
    private function template(string $languageId): ?array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(t.language_id)) AS language, t.sender_name, t.subject, t.content_html, t.content_plain
               FROM mail_template m
               JOIN mail_template_type y ON y.id = m.mail_template_type_id
               JOIN mail_template_translation t ON t.mail_template_id = m.id
              WHERE y.technical_name = :type
              ORDER BY m.system_default DESC, m.created_at',
            ['type' => Migration1795002500Offer::MAIL_TYPE],
        );
        $fallback = null;
        foreach ($rows as $row) {
            if ($row['language'] === strtolower($languageId) && ($row['subject'] ?? '') !== '') {
                return $row;
            }
            if ($row['language'] === Defaults::LANGUAGE_SYSTEM && $fallback === null) {
                $fallback = $row;
            }
        }

        return $fallback ?? ($rows[0] ?? null);
    }

}
