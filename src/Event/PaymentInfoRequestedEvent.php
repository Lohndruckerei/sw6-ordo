<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.payment.info_requested`: „Zahlungsinformation erneut senden“ von Hand (`reminder.level` 0). */
class PaymentInfoRequestedEvent extends PaymentNoticeEvent
{
    public const EVENT_NAME = 'ordo.payment.info_requested';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
