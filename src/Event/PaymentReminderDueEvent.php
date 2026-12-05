<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.payment.reminder_due`: Zahlungserinnerung Stufe 1 oder 2 (`reminder.final`: letzte, fragt nach Stornierung). */
class PaymentReminderDueEvent extends PaymentNoticeEvent
{
    public const EVENT_NAME = 'ordo.payment.reminder_due';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
