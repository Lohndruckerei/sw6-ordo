<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Lohndruckerei\Ordo\Service\PaymentGateService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: PaymentProofCheckTask::class)]
final class PaymentProofCheckTaskHandler extends ScheduledTaskHandler
{
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly PaymentGateService $paymentGate,
        private readonly SystemConfigService $systemConfig,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $days = $this->systemConfig->get(ShippingService::CONFIG . 'paymentProofConfirmDays');
        $this->paymentGate->checkOverdueProofs($days === null ? 7 : (int) $days);
    }
}
