<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Rights\SetupViewPrivileges;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rolle gespeichert (Administration, Ordo „Rechte übernehmen“, Nachlauf, API): Hat sie `ld_ordo.setup_view` oder `ld_ordo.setup`,
 * bekommt sie die Leserechte dazu (SetupViewPrivileges, Vertrag 5.29.2). Wirft nie.
 */
class SetupViewPrivilegeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['acl_role.written' => 'onRoleWritten'];
    }

    public function onRoleWritten(EntityWrittenEvent $event): void
    {
        try {
            SetupViewPrivileges::complete($this->connection, array_values(array_filter($event->getIds(), 'is_string')));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Leserechte zu ld_ordo.setup_view konnten nicht ergänzt werden: ' . $e->getMessage());
        }
    }
}
