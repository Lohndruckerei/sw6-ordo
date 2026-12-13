<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\HandoverCreatedEvent;
use Lohndruckerei\Ordo\Event\HandoverDoneEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Übergabekorb Kundenservice → Buchhaltung (Vertrag 1.24, 5.15.8): Ordo-Aufgabe `accounting_handover` im Bereich `accounting`,
 * dazu die Ereignisse `ordo.accounting.handover_created`/`_done`, damit Pecunia die Übergaben später selbst führen kann.
 */
class HandoverService
{
    public const TOPICS = [
        'refund' => 'Erstattung', 'credit' => 'Gutschrift', 'payment' => 'Zahlung klären', 'dunning' => 'Erinnerung/Mahnung', 'other' => 'Sonstiges',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly TaskService $tasks,
        private readonly OrderFileService $orderFileService,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, mixed> $payload `{topic, text, amountGross?}` */
    public function create(string $ordoOrderId, array $payload, Context $context): string
    {
        $orderId = $this->orderIdOf($ordoOrderId);
        $topic = (string) ($payload['topic'] ?? '');
        if (!isset(self::TOPICS[$topic])) {
            throw new \InvalidArgumentException('Bitte ein Thema wählen (Erstattung, Gutschrift, Zahlung klären, Erinnerung/Mahnung, Sonstiges).');
        }
        $text = trim((string) ($payload['text'] ?? ''));
        if ($text === '') {
            throw new \InvalidArgumentException('Bitte beschreiben, was die Buchhaltung tun soll.');
        }
        $text = mb_substr($text, 0, 2000);
        $amount = \is_numeric($payload['amountGross'] ?? null) ? round((float) $payload['amountGross'], 2) : null;
        $data = ['topic' => $topic, 'text' => $text, 'amountGross' => $amount];
        $taskId = $this->tasks->createManual(TaskRules::ACCOUNTING_HANDOVER, $ordoOrderId, null, ['area' => 'accounting'], $data,
            \sprintf('An Buchhaltung übergeben (%s): %s', self::TOPICS[$topic], $text), $context);
        $this->orderFileService->log($ordoOrderId, 'accounting_handover', \sprintf('An Buchhaltung übergeben (%s): %s', self::TOPICS[$topic], $text),
            ['taskId' => $taskId] + $data, $context);
        $this->dispatch(new HandoverCreatedEvent(['taskId' => $taskId, 'orderId' => $orderId] + $data + $this->meta($context), $context));

        return $taskId;
    }

    /** Nach `POST /task/{id}/done` einer Übergabe: Protokoll und Ereignis. */
    public function done(string $taskId, ?string $note, Context $context): void
    {
        $row = Uuid::isValid($taskId) ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(t.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(oo.`order_id`)) AS orderId, t.`data`, t.`type`
             FROM `ld_ordo_task` t LEFT JOIN `ld_ordo_order` oo ON oo.`id` = t.`ordo_order_id` WHERE t.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($taskId))]
        ) : false;
        if ($row === false || $row['type'] !== TaskRules::ACCOUNTING_HANDOVER || $row['ordoOrderId'] === null) {
            return;
        }
        $data = \is_string($row['data']) ? (json_decode($row['data'], true) ?: []) : [];
        $this->orderFileService->log((string) $row['ordoOrderId'], 'accounting_handover_done',
            'Übergabe erledigt (' . (self::TOPICS[$data['topic'] ?? 'other'] ?? 'Sonstiges') . ')' . ($note !== null && trim($note) !== '' ? ': ' . trim($note) : ''),
            ['taskId' => strtolower($taskId), 'note' => $note] + $data, $context);
        $this->dispatch(new HandoverDoneEvent(['taskId' => strtolower($taskId), 'orderId' => (string) $row['orderId'], 'note' => $note] + $data + $this->meta($context), $context));
    }

    private function meta(Context $context): array
    {
        $actor = $this->orderFileService->actor($context);

        return ['actor' => ['type' => $actor['id'] !== null ? 'user' : 'system', 'userId' => $actor['id'], 'name' => $actor['name']], 'eventId' => Uuid::randomHex()];
    }

    private function orderIdOf(string $ordoOrderId): string
    {
        $orderId = Uuid::isValid($ordoOrderId) ? $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]) : false;
        if ($orderId === false) {
            throw new \OutOfBoundsException(\sprintf('Akte %s nicht gefunden.', $ordoOrderId));
        }

        return (string) $orderId;
    }

    private function dispatch(HandoverCreatedEvent|HandoverDoneEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Übergabe-Ereignis fehlgeschlagen (gespeichert)', ['event' => $event->getName(), 'exception' => $e->getMessage()]);
        }
    }
}
