<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Stage\OrdoStageDefinition;
use Lohndruckerei\Ordo\Service\StageRules;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Prüft Stände beim Speichern über die DAL (Pflege-Seite, Vertrag admin-api.md 5.2): technischer Name (Muster, nach dem
 * Anlegen fest), Sichtbarkeit, Bereich und Farbe (`colorKey`). Regeln in StageRules::catalogViolations.
 */
class StageCatalogValidator implements EventSubscriberInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'preValidate'];
    }

    public function preValidate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommandsForEntity(OrdoStageDefinition::ENTITY_NAME) as $command) {
            if (!$command instanceof InsertCommand && !$command instanceof UpdateCommand) {
                continue;
            }
            $insert = $command instanceof InsertCommand;
            $payload = $command->getPayload();
            $existing = null;
            if (!$insert && \array_key_exists('technical_name', $payload)) {
                $found = $this->connection->fetchOne('SELECT technical_name FROM ld_ordo_stage WHERE id = :id', ['id' => $command->getPrimaryKey()['id'] ?? '']);
                $existing = \is_string($found) ? $found : null;
            }

            $violations = new ConstraintViolationList();
            foreach (StageRules::catalogViolations($payload, $insert, $existing) as $field => $message) {
                $violations->add(new ConstraintViolation($message, $message, [], null, '/' . $field, $payload[$field] ?? null));
            }
            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }
}
