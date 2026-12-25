<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Rights\RoleRightsService;
use Lohndruckerei\Ordo\Core\Ordo\Rights\SetupViewPrivileges;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Plugin\Event\PluginLifecycleEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostActivateEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostInstallEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostUpdateEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * F3-Nachtrag (Vertrag 1.46.1, admin-api.md 5.29.3): Nach Installation, Update oder Aktivierung **eines beliebigen** Plugins bekommen die
 * von Ordo verwalteten Rollen mit Arbeitsplatz die fehlenden `*.setup_view`-Schlüssel, ohne Handgriff (auch im Live-Shop). Nur hinzufügen.
 */
class SetupViewRefreshSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly RoleRightsService $rights,
        private readonly ?Connection $connection = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PluginPostInstallEvent::class => 'onLifecycle',
            PluginPostUpdateEvent::class => 'onLifecycle',
            PluginPostActivateEvent::class => 'onLifecycle',
        ];
    }

    public function onLifecycle(PluginLifecycleEvent $event): void
    {
        $this->rights->grantSetupView(Context::createDefaultContext());
        // ab 1.52 (5.34.9): neu abgeleitete Rechte (`ld_ordo.move`, Opus `route`/`route_all`) einmal in die verwalteten Rollen übernehmen
        if (method_exists($this->rights, 'grantDerivedKeys')) {
            $this->rights->grantDerivedKeys(Context::createDefaultContext());
        }
        // Befund 22.12.: Ordos Leserechte (5.29.2 Punkt 6) zusätzlich direkt für alle Rollen ergänzen, ohne sich auf die Kette der
        // acl_role.written-Subscriber zu verlassen (bricht ein fremder Subscriber ab, läuft unserer evtl. nicht)
        if ($this->connection !== null) {
            try {
                SetupViewPrivileges::complete($this->connection, null, $this->logger);
            } catch (\Throwable $e) {
                $this->logger?->error('Ordo: Leserechte zu ld_ordo.setup_view konnten nicht ergänzt werden: ' . $e->getMessage());
            }
        }
    }
}
