<?php
/*
 * Nachtest G-31 (22.12.): Flow-Payloads nach Plugin-Update im laufenden Shop prüfen – nicht Teil von check-all,
 * im Hauptordner nach `cache:clear`, als www-data:
 *   docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/flowpayload.php
 * Leert den Payload des Flows „Ordo: Neue Reklamation (Mitarbeiter)“ (wie ein veralteter Stand nach einer Migration ohne Indexer),
 * ruft FlowPayloadRefreshSubscriber auf und prüft, dass der Payload wieder den Empfänger aus `flow_sequence` trägt. Prüft außerdem,
 * dass der Subscriber an PluginPostInstall/-Update/-Activate hängt. Stellt den Payload in jedem Fall wieder her.
 */
use Lohndruckerei\Ordo\Migration\Migration1795002110ComplaintMail as M;
use Lohndruckerei\Ordo\Subscriber\FlowPayloadRefreshSubscriber;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Plugin\Event\PluginPostActivateEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostInstallEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostUpdateEvent;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;
use Symfony\Component\Dotenv\Dotenv;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader,
    pluginLoader: new DbalKernelPluginLoader($classLoader, null, Kernel::getConnection()));
$kernel->boot();
$container = $kernel->getContainer();
$db = Kernel::getConnection();
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }

$dispatcher = $container->get('event_dispatcher');
foreach ([PluginPostInstallEvent::class, PluginPostUpdateEvent::class, PluginPostActivateEvent::class] as $event) {
    $hooked = false;
    foreach ($dispatcher->getListeners($event) as $listener) {
        $hooked = $hooked || (\is_array($listener) && $listener[0] instanceof FlowPayloadRefreshSubscriber);
    }
    check('Subscriber hängt an ' . substr(strrchr($event, '\\'), 1), $hooked);
}

$flowId = Uuid::fromHexToBytes(M::flowId(M::TYPE_STAFF));
$before = $db->fetchAssociative('SELECT payload, invalid FROM flow WHERE id = :id', ['id' => $flowId]);
check('Flow „Neue Reklamation (Mitarbeiter)“ vorhanden', $before !== false);
$config = json_decode((string) $db->fetchOne("SELECT config FROM flow_sequence WHERE flow_id = :id AND action_name = 'action.mail.send'", ['id' => $flowId]), true);
$recipient = $config['recipient'] ?? [];
try {
    $db->executeStatement('UPDATE flow SET payload = NULL WHERE id = :id', ['id' => $flowId]);
    $count = $container->get(FlowPayloadRefreshSubscriber::class)->refresh();
    check('Ordo-Flows neu berechnet', $count >= 1, (string) $count);
    $after = $db->fetchAssociative('SELECT payload, invalid FROM flow WHERE id = :id', ['id' => $flowId]);
    check('Payload wieder gesetzt und gültig', \is_string($after['payload'] ?? null) && (int) $after['invalid'] === 0);
    $mail = array_key_first($recipient['data'] ?? []) ?? '';
    check('Payload trägt den Empfänger aus flow_sequence', $mail !== '' && str_contains((string) $after['payload'], $mail), $recipient['type'] . ' ' . $mail);
} finally {
    if ($before !== false && $db->fetchOne('SELECT payload FROM flow WHERE id = :id', ['id' => $flowId]) === null) {
        $db->update('flow', ['payload' => $before['payload'], 'invalid' => $before['invalid']], ['id' => $flowId]);
    }
}
echo $fail === 0 ? "Alles in Ordnung.\n" : "$fail Fehler.\n";
exit($fail === 0 ? 0 : 1);
