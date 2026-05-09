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

use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\Service\CleanupService;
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
    public function __construct(
        private readonly CleanupService $cleanupService,
        private readonly ExtensionConfiguration $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'retention-days',
            'd',
            InputOption::VALUE_REQUIRED,
            'Number of days to keep entries (default: from extension configuration)'
        );
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Show how many records would be deleted without actually deleting them'
        );
        $this->addOption(
            'include-ignored',
            null,
            InputOption::VALUE_NONE,
            'Also delete entries that are marked as ignored (default: from extension configuration)'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $retentionDaysOption = $input->getOption('retention-days');
        $retentionDays = $retentionDaysOption !== null
            ? (int)$retentionDaysOption
            : $this->config->getRetentionDays();

        if ($retentionDays < 1) {
            $io->error('Retention days must be at least 1');
            return Command::FAILURE;
        }

        $dryRun = (bool)$input->getOption('dry-run');
        $includeIgnored = (bool)$input->getOption('include-ignored')
            || $this->config->getCleanupIgnoredEntries();

        $cutoff = $this->cleanupService->computeCutoff($retentionDays);
        $cutoffDate = (new \DateTimeImmutable())->setTimestamp($cutoff)->format('Y-m-d');

        $count = $this->cleanupService->run($retentionDays, $dryRun, $includeIgnored);

        if ($dryRun) {
            $io->note(sprintf(
                '[DRY RUN] Would delete %d entr%s older than %s (%d days retention%s)',
                $count,
                $count === 1 ? 'y' : 'ies',
                $cutoffDate,
                $retentionDays,
                $includeIgnored ? ', including ignored' : ', excluding ignored'
            ));
            return Command::SUCCESS;
        }

        if ($count === 0) {
            $io->success(sprintf('No entries older than %s found — nothing to delete', $cutoffDate));
        } else {
            $io->success(sprintf(
                'Deleted %d entr%s older than %s',
                $count,
                $count === 1 ? 'y' : 'ies',
                $cutoffDate
            ));
        }

        return Command::SUCCESS;
    }
}
