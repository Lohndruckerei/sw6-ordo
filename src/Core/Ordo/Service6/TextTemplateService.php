<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Insight\ContactRules;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Textbausteine lesen, pflegen und für einen Bezug fertig ersetzen (E17, Vertrag 1.26, 5.17.3).
 * Fehlt die Tabelle oder ist sie leer, gelten die festen Bausteine aus 1.25 (ContactRules).
 */
class TextTemplateService
{
    /** Vorschau: ein einzelner, noch nicht gespeicherter Baustein statt der gepflegten (nur während preview()). */
    private ?array $override = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Führt `$action` mit genau einem Baustein aus (Vorschau auf der Pflegeseite mit echten Daten).
     *
     * @param array<string, mixed> $texts
     */
    public function withOverride(array $texts, callable $action): mixed
    {
        $this->override = ['id' => 'preview', 'technicalName' => 'preview', 'contexts' => [], 'texts' => $texts, 'active' => true, 'position' => 0];
        try {
            return $action();
        } finally {
            $this->override = null;
        }
    }

    /** @return list<array<string, mixed>> */
    public function list(?string $context = null): array
    {
        if ($this->override !== null) {
            return [$this->override];
        }
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS id, `technical_name` AS technicalName, `contexts`, `texts`, `active`, `position`, `updated_by` AS updatedBy,
                        `created_at` AS createdAt, `updated_at` AS updatedAt
                 FROM `ld_ordo_text_template` ORDER BY `active` DESC, `position`, `technical_name`'
            );
        } catch (\Throwable) {
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            $contexts = json_decode((string) ($row['contexts'] ?? '[]'), true);
            $contexts = \is_array($contexts) ? array_values($contexts) : [];
            if ($context !== null && !TextTemplateRules::matches($contexts, $context)) {
                continue;
            }
            $texts = json_decode((string) $row['texts'], true);
            $result[] = [
                'id' => $row['id'],
                'technicalName' => $row['technicalName'],
                'contexts' => $contexts,
                'texts' => \is_array($texts) ? $texts : [],
                'active' => (bool) $row['active'],
                'position' => (int) $row['position'],
                'updatedBy' => $row['updatedBy'],
                'createdAt' => $row['createdAt'],
                'updatedAt' => $row['updatedAt'],
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function save(array $input, ?string $userName): array
    {
        $data = TextTemplateRules::validate($input);
        $id = \is_string($input['id'] ?? null) && Uuid::isValid($input['id']) ? strtolower($input['id']) : null;
        $other = $this->connection->fetchOne(
            'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_text_template` WHERE `technical_name` = :name',
            ['name' => $data['technicalName']]
        );
        if (\is_string($other) && $other !== $id) {
            throw new \InvalidArgumentException('Ein Baustein mit diesem technischen Namen besteht schon.');
        }
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $values = [
            'technical_name' => $data['technicalName'],
            'contexts' => json_encode($data['contexts'], \JSON_THROW_ON_ERROR),
            'texts' => json_encode($data['texts'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'active' => $data['active'] ? 1 : 0,
            'position' => $data['position'],
            'updated_by' => $userName,
        ];
        if ($id !== null && $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_text_template` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) !== false) {
            $this->connection->update('ld_ordo_text_template', $values + ['updated_at' => $now], ['id' => Uuid::fromHexToBytes($id)]);
        } else {
            $id ??= Uuid::randomHex();
            $this->connection->insert('ld_ordo_text_template', $values + ['id' => Uuid::fromHexToBytes($id), 'created_at' => $now]);
        }
        foreach ($this->list() as $template) {
            if ($template['id'] === $id) {
                return $template;
            }
        }

        throw new \OutOfBoundsException('Baustein nicht gefunden.');
    }

    public function delete(string $id): void
    {
        if (!Uuid::isValid($id) || $this->connection->delete('ld_ordo_text_template', ['id' => Uuid::fromHexToBytes(strtolower($id))]) === 0) {
            throw new \OutOfBoundsException('Baustein nicht gefunden.');
        }
    }

    /**
     * Aktive Bausteine eines Kontexts, fertig ersetzt. `$fallback` = Werte für die festen Bausteine aus 1.25, wenn keine gepflegt sind.
     *
     * @param array<string, string|null> $values
     *
     * @return list<array{key: string, label: string, subject: string|null, body: string}>
     */
    public function render(string $context, string $lang, array $values): array
    {
        $result = [];
        foreach ($this->list($context) as $template) {
            if (!$template['active']) {
                continue;
            }
            $text = TextTemplateRules::pick($template['texts'], $lang);
            if (trim($text['body']) === '') {
                continue;
            }
            $result[] = [
                'key' => (string) $template['technicalName'],
                'label' => $text['label'],
                'subject' => $text['subject'] !== null ? trim(TextTemplateRules::render($text['subject'], $values)) : null,
                'body' => TextTemplateRules::render($text['body'], $values),
            ];
        }
        if ($result === [] && \in_array($context, ['order', 'position'], true)) {
            foreach (ContactRules::templates($lang, (string) ($values['name'] ?? ''), (string) ($values['orderNumber'] ?? ''), null) as $template) {
                $result[] = $template + ['subject' => null];
            }
        }

        return $result;
    }
}
