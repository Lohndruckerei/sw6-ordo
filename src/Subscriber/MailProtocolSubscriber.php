<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\MailProtocolRules;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\MailTemplate\Service\Event\MailSentEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Mail-Übersicht in der Akte (B2, Testtag 20.12., Vertrag 1.40, Protokolltyp `mail_sent`): Jede Mail, die Shopware zu einer
 * Bestellung verschickt hat (`MailSentEvent`, also wirklich gesendet), kommt ins Auftragsprotokoll – wann, Betreff, Empfänger,
 * Auslöser (Mail-Vorlage und Ereignis), ob an den Kunden. Ohne Inhalt der Mail (Datensparsamkeit; den Inhalt hat der Mail-Server).
 *
 * Shopwares `log_entry` taugt dafür nicht: ohne Bestellbezug und vom Aufräumen gelöscht. Fehler hier brechen den Versand nie ab.
 */
class MailProtocolSubscriber implements EventSubscriberInterface
{
    public const TYPE = 'mail_sent';

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [MailSentEvent::class => ['onMailSent', -100]];
    }

    public function onMailSent(MailSentEvent $event): void
    {
        try {
            $orderId = MailProtocolRules::orderId($event->getTemplateData(), $event->getData());
            if ($orderId === null) {
                return;
            }
            $file = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(oo.`id`)) AS id, LOWER(oc.`email`) AS email
                 FROM `ld_ordo_order` oo
                 LEFT JOIN `order_customer` oc ON oc.`order_id` = oo.`order_id` AND oc.`order_version_id` = :live
                 WHERE oo.`order_id` = :order LIMIT 1',
                ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if ($file === false) {
                return;
            }
            $template = $this->template($event->getTemplateId());
            $entry = MailProtocolRules::entry(
                $event->getSubject(),
                $event->getRecipients(),
                \is_string($file['email']) ? $file['email'] : null,
                $event->getEventName() ?? (\is_string($event->getTemplateData()['eventName'] ?? null) ? $event->getTemplateData()['eventName'] : null),
                $template['technicalName'] ?? null,
                $template['name'] ?? null,
            );
            $this->orderFileService->log((string) $file['id'], self::TYPE, $entry['message'], $entry['payload'], self::context($event));
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: gesendete Mail nicht ins Auftragsprotokoll übernommen.', ['subject' => $event->getSubject(), 'exception' => $e->getMessage()]);
        }
    }

    /** @return array{technicalName: ?string, name: ?string}|null */
    private function template(?string $templateId): ?array
    {
        if ($templateId === null || !Uuid::isValid($templateId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT t.`technical_name` AS technicalName,
                    COALESCE(de.`name`, sys.`name`) AS name
             FROM `mail_template` m
             JOIN `mail_template_type` t ON t.`id` = m.`mail_template_type_id`
             LEFT JOIN `mail_template_type_translation` sys ON sys.`mail_template_type_id` = t.`id` AND sys.`language_id` = :system
             LEFT JOIN `language` l ON l.`id` IN (SELECT lg.`id` FROM `language` lg JOIN `locale` lc ON lc.`id` = lg.`locale_id` WHERE lc.`code` = \'de-DE\')
             LEFT JOIN `mail_template_type_translation` de ON de.`mail_template_type_id` = t.`id` AND de.`language_id` = l.`id`
             WHERE m.`id` = :id LIMIT 1',
            ['id' => Uuid::fromHexToBytes($templateId), 'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );

        return $row === false ? null : ['technicalName' => $row['technicalName'] ?: null, 'name' => $row['name'] ?: null];
    }

    private static function context(MailSentEvent $event): Context
    {
        try {
            return $event->getContext();
        } catch (\Throwable) {
            return Context::createDefaultContext();
        }
    }
}
