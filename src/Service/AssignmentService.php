<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierProvider;
use Lohndruckerei\LieferLotse\Service\Resolver\SupplierResolver;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionCollection;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Zuteilung je Position (KONZEPT E18, Reihenfolge E20): 0. Testposition (Kunden-Mail auf TEST_DOMAINS) → „INTERN“,
 * 1. Lieferant aus dem Mensura-Schnappschuss, 2. Standard-Lieferant
 * des Materials im LieferLotse (MaterialSupplierProvider), 3. LieferLotse-Kandidat mit höchster Priorität
 * (SupplierResolver); sonst bleibt das Ziel offen. Interner Lieferant („INTERN“) → Ziel `internal`.
 * Mensura und LieferLotse sind optional (lose Kopplung): Mensura nur über seine Tabelle, LieferLotse nur, wenn die
 * Dienste vorhanden sind.
 */
class AssignmentService
{
    public const TARGET_SUPPLIER = 'supplier';
    public const TARGET_INTERNAL = 'internal';
    public const TARGETS = [self::TARGET_SUPPLIER, self::TARGET_INTERNAL];

    public const SOURCE_MENSURA = 'mensura';
    public const SOURCE_LIEFERLOTSE = 'lieferlotse';
    public const SOURCE_MANUAL = 'manual';

    /**
     * Testregel (mit Proba abgestimmt, 2026-12-03): Bestellungen, deren Kunden-Mail auf eine dieser Domains endet
     * (Groß-/Kleinschreibung egal), sind Testbestellungen; ihre Positionen gehen bei der Zuteilung immer an „INTERN“,
     * vor der Reihenfolge von E20, als `manual` mit Grund „Testposition“.
     */
    public const TEST_DOMAINS = ['example.com', 'example.test'];
    public const TEST_REASON = 'Testposition';

    /** Fester Lieferant „INTERN“ im LieferLotse (`LdLieferLotse::INTERNAL_SUPPLIER_ID`); entscheidend ist `internal`. */
    public const INTERNAL_SUPPLIER_ID = 'fb8d3cd2c98a7e4dbdbd07537038621a';

    /** Herkunft der Auswahlliste in der Akte (Z3). */
    public const CANDIDATES_MATERIAL = 'material';
    public const CANDIDATES_RESOLVER = 'resolver';
    public const CANDIDATES_NONE = 'none';

    /** Zuteilung änderbar bis zur Bestellung beim Lieferanten bzw. zum Produktionsstart. */
    public const CHANGEABLE = [...PositionState::BEFORE_RELEASE, PositionState::RELEASED];

    /** @var array<string, bool> */
    private array $tables = [];

    /**
     * @param EntityRepository<OrdoPositionCollection> $positionRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $positionRepository,
        private readonly EntityRepository $orderRepository,
        private readonly ?SupplierResolver $supplierResolver = null,
        private readonly ?MaterialSupplierProvider $materialSupplierProvider = null,
        // E-4c (Vertrag 1.48, 5.31.4): Stammdaten der Lieferanten nur über LieferLotses `SupplierReader`, nie aus `ld_supplier`
        private readonly ?object $supplierReader = null,
    ) {
    }

    /**
     * Teilt alle noch nicht zugeteilten Positionen einer Akte zu (E20). Schon zugeteilte Positionen bleiben, wie sie
     * sind. Ist der gewählte Lieferant intern („INTERN“), wird das Ziel `internal` mit dessen ID gespeichert.
     * Gibt die Zuteilungen für Protokoll und Ereignis zurück.
     *
     * Testbestellung (TEST_DOMAINS): alle Positionen Ziel `internal` mit „INTERN“ (ohne LieferLotse `supplierId` null),
     * Quelle `manual`, Grund „Testposition“.
     *
     * @return list<array{positionId: string, lineItemId: string, label: string, target: string, supplierId: ?string, supplier: ?string, internal: bool, source: string, reason: ?string}>
     */
    public function assignOpen(string $ordoOrderId, Context $context): array
    {
        $positions = $this->positions($ordoOrderId, $context)->filter(
            static fn (OrdoPositionEntity $p): bool => $p->getAssignmentSource() === null && $p->getTarget() === null
        );
        if ($positions->count() === 0) {
            return [];
        }

        $orderId = $positions->first()?->getOrderLineItem()?->getOrderId();
        $lineItemIds = array_values($positions->map(static fn (OrdoPositionEntity $p): string => $p->getOrderLineItemId()));
        $test = self::isTestEmail($this->customerEmail($orderId));
        $standards = $test ? [] : $this->standards($lineItemIds, $orderId, $context);
        $internalId = $test ? $this->internalSupplierId() : null;
        $suppliers = $this->suppliers(array_values(array_unique(array_filter([...array_column($standards, 'supplierId'), $internalId]))));

        $updates = [];
        $result = [];
        foreach ($positions as $position) {
            $lineItemId = $position->getOrderLineItemId();
            $choice = $test ? ['supplierId' => $internalId, 'source' => self::SOURCE_MANUAL] : ($standards[$lineItemId] ?? null);
            if ($choice === null) {
                continue; // Ziel bleibt offen
            }
            $supplierId = $choice['supplierId'];
            $internal = $test || ($suppliers[$supplierId]['internal'] ?? false);
            $target = self::targetFor($internal);
            $updates[] = ['id' => $position->getId(), 'target' => $target, 'supplierId' => $supplierId, 'assignmentSource' => $choice['source']];
            $result[] = [
                'positionId' => $position->getId(),
                'lineItemId' => $lineItemId,
                'label' => (string) $position->getOrderLineItem()?->getLabel(),
                'target' => $target,
                'supplierId' => $supplierId,
                'supplier' => $suppliers[$supplierId]['name'] ?? null,
                'internal' => $internal,
                'source' => $choice['source'],
                'reason' => $test ? self::TEST_REASON : null,
            ];
        }

        if ($updates !== []) {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->update($updates, $c));
        }

        return $result;
    }

    /**
     * Standard-Lieferant je Bestellposition nach E20: 1. Mensura-Schnappschuss, 2. Standard des Materials im
     * LieferLotse, 3. SupplierResolver (höchste Priorität); fehlt alles, fehlt die Position im Ergebnis (Ziel offen).
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, array{supplierId: string, source: string}>
     */
    public function standards(array $lineItemIds, ?string $orderId, Context $context): array
    {
        if ($lineItemIds === []) {
            return [];
        }
        $mensura = $this->mensuraSuggestions($lineItemIds);
        $materialIds = array_values(array_unique(array_filter(array_column($mensura, 'materialId'))));
        $materials = $this->materialDefaults($materialIds);

        $result = [];
        $missing = [];
        foreach ($lineItemIds as $lineItemId) {
            $choice = self::choose(
                $mensura[$lineItemId]['supplierId'] ?? null,
                $materials[$mensura[$lineItemId]['materialId'] ?? ''] ?? null,
                null,
            );
            if ($choice !== null) {
                $result[$lineItemId] = $choice;
            } else {
                $missing[] = $lineItemId;
            }
        }

        // SupplierResolver nur, wenn er gebraucht wird (lädt die Bestellung)
        if ($missing !== []) {
            $resolver = $this->lieferLotseSuggestions($orderId, $context);
            foreach ($missing as $lineItemId) {
                $choice = self::choose(null, null, $resolver[$lineItemId] ?? null);
                if ($choice !== null) {
                    $result[$lineItemId] = $choice;
                }
            }
        }

        return $result;
    }

    /**
     * Reihenfolge des Standards (KONZEPT E20) als reine Regel.
     *
     * @return array{supplierId: string, source: string}|null
     */
    public static function choose(?string $mensuraSupplierId, ?string $materialDefaultId, ?string $resolverSupplierId): ?array
    {
        foreach ([
            [$mensuraSupplierId, self::SOURCE_MENSURA],
            [$materialDefaultId, self::SOURCE_LIEFERLOTSE],
            [$resolverSupplierId, self::SOURCE_LIEFERLOTSE],
        ] as [$supplierId, $source]) {
            if (\is_string($supplierId) && $supplierId !== '') {
                return ['supplierId' => strtolower($supplierId), 'source' => $source];
            }
        }

        return null;
    }

    /** Testregel als reine Regel: Mail endet auf @example.com bzw. @example.test (Groß-/Kleinschreibung egal). */
    public static function isTestEmail(?string $email): bool
    {
        $email = strtolower(trim((string) $email));
        foreach (self::TEST_DOMAINS as $domain) {
            if (str_ends_with($email, '@' . $domain)) {
                return true;
            }
        }

        return false;
    }

        public static function targetFor(bool $internal): string
    {
        return $internal ? self::TARGET_INTERNAL : self::TARGET_SUPPLIER;
    }

    /**
     * true, wenn der Lieferant intern produziert (Feld `ld_supplier.internal`); ohne LieferLotse false.
     */
    public function isInternal(string $supplierId): bool
    {
        return $this->suppliers([$supplierId])[strtolower($supplierId)]['internal'] ?? false;
    }

    /**
     * ID des internen Lieferanten für Ziel `internal`: „INTERN“ aus dem LieferLotse, sonst der erste aktive interne
     * Lieferant; null ohne LieferLotse.
     */
    public function internalSupplierId(): ?string
    {
        if ($this->supplierReader === null) {
            return null;
        }
        if ($this->isInternal(self::INTERNAL_SUPPLIER_ID)) {
            return self::INTERNAL_SUPPLIER_ID;
        }
        try {
            $row = method_exists($this->supplierReader, 'findInternal') ? $this->supplierReader->findInternal() : null;
        } catch (\Throwable) {
            return null;
        }

        return \is_array($row) && \is_string($row['id'] ?? null) && $row['id'] !== '' ? strtolower($row['id']) : null;
    }

    /**
     * Auswahl je Position für das Umleiten in der Akte (Z3, KONZEPT E20): Standard zuerst, dann die Lieferanten des
     * Materials (MaterialSupplierProvider; ohne Material bzw. ohne Zuordnung die Kandidaten des SupplierResolver),
     * „INTERN“ immer wählbar. Dazu Ziel, Quelle, `redirected` und `locked` wie im PositionTargetProvider.
     * EK (Mensura) nur, wenn $withPurchase.
     *
     * @return array<string, array<string, mixed>>
     */
    public function candidates(string $ordoOrderId, bool $withPurchase, Context $context): array
    {
        $positions = $this->positions($ordoOrderId, $context);
        $lineItemIds = array_values($positions->map(static fn (OrdoPositionEntity $p): string => $p->getOrderLineItemId()));
        $orderId = $positions->first()?->getOrderLineItem()?->getOrderId();
        $mensura = $this->mensuraSuggestions($lineItemIds);
        $standards = $this->standards($lineItemIds, $orderId, $context);
        $materialIds = array_values(array_unique(array_filter(array_column($mensura, 'materialId'))));
        $materials = $materialIds !== [] && $this->materialSupplierProvider !== null && $this->tableExists('ld_supplier_material')
            ? $this->materialSupplierProvider->forMaterials($materialIds)
            : [];

        // SupplierResolver nur, wenn eine Position keine Lieferanten über ihr Material hat
        $needsResolver = false;
        foreach ($lineItemIds as $lineItemId) {
            $needsResolver = $needsResolver || ($materials[$mensura[$lineItemId]['materialId'] ?? '']['suppliers'] ?? []) === [];
        }
        $resolver = $needsResolver ? $this->resolverCandidates($orderId, $context) : [];
        $internalId = $this->internalSupplierId();

        $lists = [];
        $supplierIds = [];
        foreach ($positions as $position) {
            $lineItemId = $position->getOrderLineItemId();
            $material = $materials[$mensura[$lineItemId]['materialId'] ?? ''] ?? null;
            $lists[$lineItemId] = self::candidateList(
                $standards[$lineItemId]['supplierId'] ?? null,
                $mensura[$lineItemId]['supplierId'] ?? null,
                $material['suppliers'] ?? [],
                $resolver[$lineItemId] ?? [],
                $internalId,
            );
            array_push($supplierIds, ...array_keys($lists[$lineItemId]['candidates']));
            $supplierIds[] = $position->getSupplierId();
        }
        $suppliers = $this->suppliers(array_values(array_unique(array_filter($supplierIds))));

        $result = [];
        foreach ($positions as $position) {
            $lineItemId = $position->getOrderLineItemId();
            $list = [];
            foreach ($lists[$lineItemId]['candidates'] as $supplierId => $meta) {
                $list[] = [
                    'supplierId' => $supplierId,
                    'name' => $suppliers[$supplierId]['name'] ?? null,
                    'number' => $suppliers[$supplierId]['number'] ?? null,
                    'active' => $suppliers[$supplierId]['active'] ?? false,
                    'internal' => ($suppliers[$supplierId]['internal'] ?? false) || $supplierId === $internalId,
                ] + $meta;
            }
            $current = $position->getSupplierId() !== null ? strtolower($position->getSupplierId()) : null;
            $state = $position->getStateMachineState()?->getTechnicalName();
            $standard = $standards[$lineItemId]['supplierId'] ?? null;
            $described = PositionTargetProvider::describe(
                $position->getTarget(), $current, null, $current !== null && ($suppliers[$current]['internal'] ?? false),
                $position->getAssignmentSource(), $state, $standard,
            );
            $result[$position->getId()] = [
                'target' => $position->getTarget(),
                'source' => $position->getAssignmentSource(),
                'supplierId' => $current,
                'supplierName' => $current !== null ? ($suppliers[$current]['name'] ?? null) : null,
                'internal' => $described['internal'] ?? false,
                'redirected' => $described['redirected'] ?? false,
                'locked' => !\in_array($state, self::CHANGEABLE, true),
                'changeable' => \in_array($state, self::CHANGEABLE, true),
                'standardSupplierId' => $standard,
                'standardSupplierName' => $standard !== null ? ($suppliers[$standard]['name'] ?? null) : null,
                'suggested' => $mensura[$lineItemId]['supplierId'] ?? null,
                'materialId' => $mensura[$lineItemId]['materialId'] ?? null,
                'candidateSource' => $lists[$lineItemId]['source'],
                'purchaseTotal' => $withPurchase ? ($mensura[$lineItemId]['purchaseTotal'] ?? null) : null,
                'candidates' => $list,
            ];
        }

        return $result;
    }

    /**
     * Reihenfolge der Auswahl als reine Regel: Standard (E20) zuerst, dann Mensura-Vorschlag, dann die Lieferanten des
     * Materials (Standard des Materials zuerst, dann Priorität) bzw. ohne sie die SupplierResolver-Kandidaten, zuletzt
     * der interne Lieferant. Doppelte fallen weg.
     *
     * @param list<array{id: string, isDefault?: bool, priority?: int}> $materialSuppliers
     * @param array<string, int|null> $resolverCandidates Lieferant => Priorität, schon sortiert
     *
     * @return array{source: string, candidates: array<string, array{standard: bool, mensura: bool, materialDefault: bool, priority: ?int}>}
     */
    public static function candidateList(?string $standardId, ?string $mensuraId, array $materialSuppliers, array $resolverCandidates, ?string $internalId): array
    {
        $source = $materialSuppliers !== [] ? self::CANDIDATES_MATERIAL : ($resolverCandidates !== [] ? self::CANDIDATES_RESOLVER : self::CANDIDATES_NONE);
        $rows = [];
        $add = static function (?string $id, ?int $priority = null, bool $materialDefault = false) use (&$rows): void {
            if (!\is_string($id) || $id === '') {
                return;
            }
            $id = strtolower($id);
            $rows[$id] ??= ['priority' => null, 'materialDefault' => false];
            $rows[$id]['priority'] ??= $priority;
            $rows[$id]['materialDefault'] = $rows[$id]['materialDefault'] || $materialDefault;
        };
        $add($standardId);
        $add($mensuraId);
        if ($materialSuppliers !== []) {
            foreach ($materialSuppliers as $row) {
                $add($row['id'] ?? null, isset($row['priority']) ? (int) $row['priority'] : null, (bool) ($row['isDefault'] ?? false));
            }
        } else {
            foreach ($resolverCandidates as $id => $priority) {
                $add((string) $id, $priority !== null ? (int) $priority : null);
            }
        }
        $add($internalId);

        $candidates = [];
        foreach ($rows as $id => $row) {
            $candidates[$id] = [
                'standard' => $standardId !== null && $id === strtolower($standardId),
                'mensura' => $mensuraId !== null && $id === strtolower($mensuraId),
                'materialDefault' => $row['materialDefault'],
                'priority' => $row['priority'],
            ];
        }

        return ['source' => $source, 'candidates' => $candidates];
    }

    /**
     * Lieferanten (LieferLotse) als ID => {name, number, active, internal}; leer, wenn LieferLotse fehlt.
     *
     * @param list<string> $supplierIds
     *
     * @return array<string, array{name: string, number: string, active: bool, internal: bool}>
     */
    public function suppliers(array $supplierIds): array
    {
        if ($supplierIds === [] || $this->supplierReader === null || !method_exists($this->supplierReader, 'byIds')) {
            return [];
        }
        $supplierIds = array_values(array_unique(array_filter(array_map('strtolower', $supplierIds), [Uuid::class, 'isValid'])));
        if ($supplierIds === []) {
            return [];
        }
        try {
            $rows = (array) $this->supplierReader->byIds($supplierIds);
        } catch (\Throwable) {
            return [];
        }
        $result = [];
        foreach ($rows as $id => $row) {
            if (\is_array($row)) {
                $result[strtolower((string) $id)] = ['name' => (string) ($row['name'] ?? ''), 'number' => (string) ($row['supplierNumber'] ?? ''),
                    'active' => (bool) ($row['active'] ?? false), 'internal' => (bool) ($row['internal'] ?? false)];
            }
        }

        return $result;
    }

    public function supplierExists(string $supplierId): bool
    {
        return isset($this->suppliers([$supplierId])[strtolower($supplierId)]);
    }

    /**
     * Mensura-Schnappschuss: Lieferantenvorschlag, Material und EK je Bestellposition.
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, array{supplierId: ?string, materialId: ?string, purchaseTotal: ?float}>
     */
    private function mensuraSuggestions(array $lineItemIds): array
    {
        if ($lineItemIds === [] || !$this->tableExists('ld_mensura_order_line_item')) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(order_line_item_id)) AS line_item_id, LOWER(HEX(supplier_id)) AS supplier_id,
                    LOWER(HEX(material_id)) AS material_id, purchase_total
             FROM ld_mensura_order_line_item WHERE order_line_item_id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($lineItemIds)],
            ['ids' => ArrayParameterType::BINARY]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['line_item_id']] = [
                'supplierId' => $row['supplier_id'] ?: null,
                'materialId' => $row['material_id'] ?: null,
                'purchaseTotal' => $row['purchase_total'] !== null ? (float) $row['purchase_total'] : null,
            ];
        }

        return $result;
    }

    /**
     * Standard-Lieferant je Material aus dem LieferLotse (`ld_supplier_material`); leer ohne LieferLotse.
     *
     * @param list<string> $materialIds
     *
     * @return array<string, ?string> Material-ID => defaultSupplierId
     */
    private function materialDefaults(array $materialIds): array
    {
        if ($materialIds === [] || $this->materialSupplierProvider === null || !$this->tableExists('ld_supplier_material')) {
            return [];
        }
        $result = [];
        foreach ($this->materialSupplierProvider->forMaterials($materialIds) as $materialId => $row) {
            $result[$materialId] = $row['defaultSupplierId'] ?? null;
        }

        return $result;
    }

    /**
     * @return array<string, string> Bestellpositions-ID => bevorzugter Lieferant
     */
    private function lieferLotseSuggestions(?string $orderId, Context $context): array
    {
        if ($this->supplierResolver === null || $orderId === null) {
            return [];
        }
        $order = $this->loadOrder($orderId, $context);
        $result = [];
        foreach ($order !== null ? $this->supplierResolver->resolveOrder($order, $context) : [] as $lineItemId => $candidates) {
            $preferred = $candidates->getPreferred();
            if ($preferred !== null) {
                $result[$lineItemId] = $preferred->getSupplierId();
            }
        }

        return $result;
    }

    /**
     * @return array<string, array<string, int|null>> Bestellpositions-ID => Lieferant => Priorität (sortiert)
     */
    private function resolverCandidates(?string $orderId, Context $context): array
    {
        if ($this->supplierResolver === null || $orderId === null) {
            return [];
        }
        $order = $this->loadOrder($orderId, $context);
        $result = [];
        foreach ($order !== null ? $this->supplierResolver->resolveOrder($order, $context) : [] as $lineItemId => $candidates) {
            foreach ($candidates->getAssignments() as $assignment) {
                $result[$lineItemId][strtolower($assignment->getSupplierId())] = $assignment->getPriority();
            }
        }

        return $result;
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $order = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->orderRepository->search(
            (new Criteria([$orderId]))->addAssociation('lineItems'),
            $c
        )->first());

        return $order instanceof OrderEntity ? $order : null;
    }

    private function positions(string $ordoOrderId, Context $context): OrdoPositionCollection
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('ordoOrderId', $ordoOrderId))
            ->addAssociation('orderLineItem')
            ->addAssociation('stateMachineState');

        /** @var OrdoPositionCollection $positions */
        $positions = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->search($criteria, $c)->getEntities());

        return $positions;
    }

    /** Kunden-Mail der Bestellung (Live-Version, `order_customer.email`). */
    private function customerEmail(?string $orderId): ?string
    {
        if ($orderId === null || !Uuid::isValid($orderId)) {
            return null;
        }
        $email = $this->connection->fetchOne(
            'SELECT `email` FROM `order_customer` WHERE `order_id` = :id AND `order_version_id` = :live LIMIT 1',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return \is_string($email) ? $email : null;
    }

        private function columnExists(string $table, string $column): bool
    {
        $key = $table . '.' . $column;

        return $this->tables[$key] ??= $this->tableExists($table)
            && $this->connection->fetchOne('SHOW COLUMNS FROM `' . $table . '` LIKE ?', [$column]) !== false;
    }

    private function tableExists(string $table): bool
    {
        return $this->tables[$table] ??= $this->connection->fetchOne('SHOW TABLES LIKE ?', [$table]) !== false;
    }
}
