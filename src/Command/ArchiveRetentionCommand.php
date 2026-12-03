<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Command;

use Lohndruckerei\Ordo\Archive\ArchiveRetention;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Löschlauf des Ordo Archivs von Hand (wie die geplante Aufgabe), z. B. für den Shop-Test: `--dry-run` zeigt nur,
 * was fällig ist.
 */
#[AsCommand(name: 'ordo:archive:retention', description: 'Ordo Archiv: fällige Dateien nach der Aufbewahrungsregel anzeigen bzw. löschen')]
class ArchiveRetentionCommand extends Command
{
    public function __construct(private readonly ArchiveRetention $retention)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Nur anzeigen, nichts löschen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $result = $this->retention->run(Context::createCLIContext(), $dryRun);

        $io->table(['Bestellung', 'Position', 'Datei', 'Art', 'Version', 'fällig seit', 'Regel'], array_map(static fn (array $f): array => [
            $f['orderNumber'], $f['positionLabel'], $f['name'], $f['kind'], $f['version'], substr($f['dueAt'], 0, 10), $f['rule'],
        ], $result['files']));
        if (!$result['active'] && !$dryRun) {
            $io->warning('Löschlauf ist in den Einstellungen aus – es wurde nichts gelöscht.');
        }
        $io->success(\sprintf('fällig: %d, gelöscht: %d, Fehler: %d', $result['due'], $result['deleted'], $result['failed']));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
