<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionCollection;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\Filter;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesender Dienst für Proba und Opus (INTEGRATION.md „Proba Stufe 5“, Vertrag sw6-proba docs/contract/uebergabe.md 1.0):
 * Ziel je Position. Service-ID = Klassenname, public; lose einbinden per `on-invalid="null"`.
 *
 * Ergebnis `{supplierId, supplierName, internal, redirected, source, locked}` oder null (keine Akte, Ziel offen):
 * - `internal`: Ziel `internal` bzw. Lieferant mit `ld_supplier.internal` (z. B. „INTERN“)
 * - `redirected`: von Hand (`source = manual`) auf einen anderen Lieferanten als den Standard (E20) gelegt
 * - `source`: `mensura` / `lieferlotse` / `manual`
 * - `locked`: Status nicht mehr in AssignmentService::CHANGEABLE (bestellt bzw. Produktion gestartet) – Umleiten nur
 *   noch mit Storno
 *
 * @phpstan-type Target array{supplierId: ?string, supplierName: ?string, internal: bool, redirected: bool, source: ?string, locked: bool}
 */
class PositionTargetProvider
{
    /**
     * @param EntityRepository<OrdoPositionCollection> $positionRepository
     */
    public function __construct(
        private readonly EntityRepository $positionRepository,
        private readonly AssignmentService $assignmentService,
    ) {
    }

    /**
     * @return Target|null
     */
    public function forLineItem(string $lineItemId, Context $context): ?array
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $lineItemId = strtolower($lineItemId);

        return $this->describeAll(new EqualsFilter('orderLineItemId', $lineItemId), $context)[$lineItemId] ?? null;
    }

    /**
     * Alle Positionen der Bestellung mit festgelegtem Ziel; Positionen mit offenem Ziel fehlen.
     *
     * @return array<string, Target> Bestellpositions-ID => Ziel
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        return $this->describeAll(new EqualsFilter('ordoOrder.orderId', strtolower($orderId)), $context);
    }

    /**
     * Regel als reine Funktion (Annahmen des Benutzers 2026-12-02).
     *
     * @return Target|null
     */
    public static function describe(
        ?string $target,
        ?string $supplierId,
        ?string $supplierName,
        bool $supplierInternal,
        ?string $source,
        ?string $state,
        ?string $standardSupplierId,
    ): ?array {
        if ($target === null || !\in_array($target, AssignmentService::TARGETS, true)) {
            return null; // Ziel offen
        }

        return [
            'supplierId' => $supplierId,
            'supplierName' => $supplierName,
            'internal' => $target === AssignmentService::TARGET_INTERNAL || $supplierInternal,
            'redirected' => $source === AssignmentService::SOURCE_MANUAL && $supplierId !== $standardSupplierId,
            'source' => $source,
            'locked' => !\in_array($state, AssignmentService::CHANGEABLE, true),
        ];
    }

    /**
     * @return array<string, Target>
     */
    private function describeAll(Filter $filter, Context $context): array
    {
        $criteria = (new Criteria())->addFilter($filter)
            ->addAssociation('orderLineItem')
            ->addAssociation('stateMachineState');
        /** @var OrdoPositionCollection $positions */
        $positions = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->search($criteria, $c)->getEntities());
        $positions = $positions->filter(static fn (OrdoPositionEntity $p): bool => $p->getTarget() !== null);
        if ($positions->count() === 0) {
            return [];
        }

        // Standard nur für Umleitungen von Hand nötig
        $manual = [];
        $orderId = null;
        foreach ($positions as $position) {
            if ($position->getAssignmentSource() === AssignmentService::SOURCE_MANUAL) {
                $manual[] = $position->getOrderLineItemId();
                $orderId ??= $position->getOrderLineItem()?->getOrderId();
            }
        }
        $standards = $this->assignmentService->standards($manual, $orderId, $context);
        $suppliers = $this->assignmentService->suppliers(array_values(array_filter($positions->map(
            static fn (OrdoPositionEntity $p): ?string => $p->getSupplierId()
        ))));

        $result = [];
        foreach ($positions as $position) {
            $supplierId = $position->getSupplierId() !== null ? strtolower($position->getSupplierId()) : null;
            $described = self::describe(
                $position->getTarget(),
                $supplierId,
                $supplierId !== null ? ($suppliers[$supplierId]['name'] ?? null) : null,
                $supplierId !== null && ($suppliers[$supplierId]['internal'] ?? false),
                $position->getAssignmentSource(),
                $position->getStateMachineState()?->getTechnicalName(),
                $standards[$position->getOrderLineItemId()]['supplierId'] ?? null,
            );
            if ($described !== null) {
                $result[$position->getOrderLineItemId()] = $described;
            }
        }

        return $result;
    }
}
