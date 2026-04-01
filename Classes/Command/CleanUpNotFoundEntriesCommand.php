<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Command;

use B13\LinkMonitor\Storage\DatabaseStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'link-monitor:cleanup',
    description: 'Delete 404 entries older than the configured retention period'
)]
final class CleanUpNotFoundEntriesCommand extends Command
{
    public const DEFAULT_RETENTION_DAYS = 90;

    public function __construct(
        private readonly DatabaseStorage $storage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'retention-days',
            'd',
            InputOption::VALUE_REQUIRED,
            sprintf('Number of days to keep entries (default: %d)', self::DEFAULT_RETENTION_DAYS),
            self::DEFAULT_RETENTION_DAYS
        );
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Show how many records would be deleted without actually deleting them'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $retentionDays = (int)$input->getOption('retention-days');
        $dryRun = (bool)$input->getOption('dry-run');

        if ($retentionDays < 1) {
            $io->error('Retention days must be at least 1');
            return Command::FAILURE;
        }

        $cutoff = (new \DateTimeImmutable())
            ->modify(sprintf('-%d days', $retentionDays))
            ->setTime(0, 0, 0)
            ->getTimestamp();

        $cutoffDate = (new \DateTimeImmutable())->setTimestamp($cutoff)->format('Y-m-d');

        if ($dryRun) {
            $io->note(sprintf(
                '[DRY RUN] Would delete entries older than %s (%d days retention)',
                $cutoffDate,
                $retentionDays
            ));
            return Command::SUCCESS;
        }

        $deleted = $this->storage->deleteOlderThan($cutoff);

        if ($deleted === 0) {
            $io->success(sprintf('No entries older than %s found — nothing to delete', $cutoffDate));
        } else {
            $io->success(sprintf(
                'Deleted %d entr%s older than %s',
                $deleted,
                $deleted === 1 ? 'y' : 'ies',
                $cutoffDate
            ));
        }

        return Command::SUCCESS;
    }
}
