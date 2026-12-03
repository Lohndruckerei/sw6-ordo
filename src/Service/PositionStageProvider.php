<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stand je Position lesen (KONZEPT E25, Vertrag admin-api.md 5.2) – für Partnerportal, Proba, Opus und die Kundensicht.
 * Lose einbinden: `<argument type="service" id="Lohndruckerei\Ordo\Service\PositionStageProvider" on-invalid="null"/>`.
 *
 * Je Position: `{positionId, lineItemId, stage, customerStage}`, `stage`/`customerStage` jeweils
 * `{id, technicalName, name, customerText, area, visibility, color, icon, setAt}` oder null, Texte in der Sprache des
 * Kontexts (mit Rückfall auf die Systemsprache).
 */
class PositionStageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null null, wenn die Bestellposition keine Ordo-Position hat
     */
    public function forLineItem(string $lineItemId, Context $context): ?array
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }

        return $this->load('p.order_line_item_id IN (:ids)', [strtolower($lineItemId)], $context->getLanguageIdChain())[strtolower($lineItemId)] ?? null;
    }

    /**
     * @return array<string, array<string, mixed>> Bestellpositions-ID => Eintrag; ohne Akte leer
     */
    public function forOrder(string $orderId, Context $context): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        return $this->load('o.order_id IN (:ids)', [strtolower($orderId)], $context->getLanguageIdChain());
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, array<string, mixed>> Bestellpositions-ID => Eintrag
     */
    public function forLineItems(array $lineItemIds, Context $context): array
    {
        $lineItemIds = array_values(array_filter(array_map('strtolower', $lineItemIds), [Uuid::class, 'isValid']));

        return $lineItemIds === [] ? [] : $this->load('p.order_line_item_id IN (:ids)', $lineItemIds, $context->getLanguageIdChain());
    }

    /**
     * Stände mit Texten in der ersten Sprache der Kette, die einen Text hat.
     *
     * @param list<string> $stageIds
     * @param list<string> $languageChain
     *
     * @return array<string, array{id: string, technicalName: string, name: string, customerText: ?string, area: string, visibility: string, color: ?string, icon: ?string, active: bool}>
     */
    public function stages(array $stageIds, array $languageChain): array
    {
        $stageIds = array_values(array_unique(array_filter($stageIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id))));
        if ($stageIds === []) {
            return [];
        }
        $chain = self::chain($languageChain);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, s.technical_name, s.area, s.visibility, s.color, s.icon, s.active,
                    LOWER(HEX(t.language_id)) AS languageId, t.name, t.customer_text
             FROM ld_ordo_stage s
             LEFT JOIN ld_ordo_stage_translation t ON t.ld_ordo_stage_id = s.id AND t.language_id IN (:languages)
             WHERE s.id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($stageIds), 'languages' => Uuid::fromHexToBytesList($chain)],
            ['ids' => ArrayParameterType::BINARY, 'languages' => ArrayParameterType::BINARY]
        );

        $texts = [];
        $result = [];
        foreach ($rows as $row) {
            $result[$row['id']] ??= [
                'id' => $row['id'],
                'technicalName' => (string) $row['technical_name'],
                'name' => (string) $row['technical_name'],
                'customerText' => null,
                'area' => (string) $row['area'],
                'visibility' => (string) $row['visibility'],
                'color' => $row['color'] !== null ? (string) $row['color'] : null,
                'icon' => $row['icon'] !== null ? (string) $row['icon'] : null,
                'active' => (bool) $row['active'],
            ];
            if ($row['languageId'] !== null) {
                $texts[$row['id']][$row['languageId']] = [$row['name'], $row['customer_text']];
            }
        }
        foreach ($result as $id => $stage) {
            $result[$id]['name'] = self::pick($texts[$id] ?? [], $chain, 0) ?? $stage['technicalName'];
            $result[$id]['customerText'] = self::pick($texts[$id] ?? [], $chain, 1);
        }

        return $result;
    }

    /**
     * @param list<string> $ids
     * @param list<string> $languageChain
     *
     * @return array<string, array<string, mixed>>
     */
    private function load(string $where, array $ids, array $languageChain): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS positionId, LOWER(HEX(p.order_line_item_id)) AS lineItemId,
                    LOWER(HEX(p.stage_id)) AS stageId, p.stage_set_at, LOWER(HEX(p.customer_stage_id)) AS customerStageId, p.customer_stage_set_at
             FROM ld_ordo_position p
             JOIN ld_ordo_order o ON o.id = p.ordo_order_id
             WHERE ' . $where,
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY]
        );
        $stages = $this->stages([...array_column($rows, 'stageId'), ...array_column($rows, 'customerStageId')], $languageChain);

        $result = [];
        foreach ($rows as $row) {
            $result[$row['lineItemId']] = [
                'positionId' => $row['positionId'],
                'lineItemId' => $row['lineItemId'],
                'stage' => self::entry($stages[$row['stageId'] ?? ''] ?? null, $row['stage_set_at']),
                'customerStage' => self::entry($stages[$row['customerStageId'] ?? ''] ?? null, $row['customer_stage_set_at']),
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|null $stage
     *
     * @return array<string, mixed>|null
     */
    private static function entry(?array $stage, mixed $setAt): ?array
    {
        if ($stage === null) {
            return null;
        }
        unset($stage['active']);
        $stage['setAt'] = \is_string($setAt) ? self::atom($setAt) : null;

        return $stage;
    }

    public static function atom(string $dateTime): string
    {
        return (new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }

    /**
     * @param list<string> $languageChain
     *
     * @return list<string>
     */
    public static function chain(array $languageChain): array
    {
        $chain = array_values(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : null, $languageChain), static fn ($id): bool => $id !== null && Uuid::isValid($id)));
        $chain[] = Defaults::LANGUAGE_SYSTEM;

        return array_values(array_unique($chain));
    }

    /**
     * Erster nicht leerer Text in der Reihenfolge der Sprachkette.
     *
     * @param array<string, array{0: ?string, 1: ?string}> $texts Sprach-ID => [Name, Kundentext]
     * @param list<string>                                  $chain
     */
    public static function pick(array $texts, array $chain, int $field): ?string
    {
        foreach ($chain as $languageId) {
            $value = $texts[$languageId][$field] ?? null;
            if (\is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
