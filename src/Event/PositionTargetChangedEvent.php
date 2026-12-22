<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * `ordo.position.target_changed` (INTEGRATION.md „Proba Stufe 5“, KONZEPT E20): bei jeder Zuteilung und Umleitung einer
 * Position, nachdem sie gespeichert und protokolliert ist. Im Flow Builder verfügbar mit `order` und `target`.
 *
 * Andere Plugins hören lose auf den Namen und lesen `getValues()['target']`:
 * `{lineItemId, orderId, previousSupplierId, supplierId, supplierName, previousSupplierName, internal, reason, actor, target, previousTarget, source}`.
 * `supplierName`/`previousSupplierName` ab 1.48 (5.31.3): Name aus LieferLotse, null ohne Lieferant oder ohne LieferLotse.
 * `reason`: `automatic` bei der Zuteilung, sonst der Grund des Mitarbeiters bzw. `manual`.
 * `actor`: Name des Benutzers, `system` bei Automatik.
 */
class PositionTargetChangedEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    public const EVENT_NAME = 'ordo.position.target_changed';

    /**
     * @param array{lineItemId: string, orderId: string, previousSupplierId: ?string, supplierId: ?string, supplierName?: ?string, previousSupplierName?: ?string, internal: bool, reason: ?string, actor: string, target: ?string, previousTarget: ?string, source: ?string} $target
     */
    public function __construct(
        private readonly array $target,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('target', new ObjectType());
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->target['orderId'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getTarget(): array
    {
        return $this->target;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['target' => $this->target];
    }
}
