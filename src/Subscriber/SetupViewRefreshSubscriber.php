<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Core\Ordo\Rights\RoleRightsService;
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
    public function __construct(private readonly RoleRightsService $rights)
    {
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
    }
}
