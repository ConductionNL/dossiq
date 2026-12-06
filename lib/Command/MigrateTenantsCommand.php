<?php

/**
 * Dossiq dossiq:migrate-tenants command.
 *
 * One-shot, idempotent migration of legacy dossiq `tenant` schema objects onto
 * OpenRegister Organisations (`migrate-tenant-to-or-tenant`, ADR-022). Reads any
 * pre-existing `tenant` rows, projects each onto an OR Organisation (preserving
 * the row UUID + lifecycle status), and reports a
 * migrated/repaired/skipped/failed summary. Safe to re-run: an Organisation
 * whose slug already exists is never created twice. A re-run also REPAIRS the
 * two lifecycle statuses an earlier version of the migration mapped wrongly,
 * and `repaired` counts those separately from `skipped` so an operator can see
 * that a status actually changed.
 *
 * @category Command
 * @package  OCA\Dossiq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-tenant-to-or-tenant/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Command;

use OCA\Dossiq\Kernel\Contracts\SatelliteOrphanScannerInterface;
use OCA\Dossiq\Kernel\Contracts\TenantMigrationServiceInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Override;

/**
 * Migrate legacy dossiq `tenant` objects to OR Organisations.
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-tenant-to-or-tenant/tasks.md
 */
class MigrateTenantsCommand extends Command {
	/**
	 * Wire the command against the migration service.
	 *
	 * @param TenantMigrationServiceInterface  $migrationService Tenant → Organisation migrator.
	 * @param SatelliteOrphanScannerInterface  $orphanScanner    Read-only audit of the five satellites.
	 */
	public function __construct(
		private readonly TenantMigrationServiceInterface $migrationService,
		private readonly SatelliteOrphanScannerInterface $orphanScanner,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Define command name + description.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-migrate-tenant-to-or-tenant/tasks.md
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'dossiq:migrate-tenants')
			->setDescription('Migrate legacy dossiq tenant objects to OpenRegister Organisations (idempotent).')
			->addOption(
				name: 'dry-run',
				mode: InputOption::VALUE_NONE,
				description: 'Read and report everything a real run would do, and write nothing.'
			);
	}//end configure()

	/**
	 * Execute the migration and report counts.
	 *
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Symfony command exit code.
	 *
	 * @spec openspec/changes/archive/2026-06-14-migrate-tenant-to-or-tenant/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$dryRun = ($input->getOption('dry-run') === true);

		try {
			$summary = $this->migrationService->migrate(mode: $this->modeFor(dryRun: $dryRun));
		} catch (\Throwable $e) {
			$output->writeln('<error>Tenant migration failed: ' . $e->getMessage() . '</error>');
			return Command::FAILURE;
		}

		$headline = 'dossiq:migrate-tenants done';
		if ($dryRun === true) {
			$headline = 'dossiq:migrate-tenants --dry-run: nothing was written';
		}

		$output->writeln('<info>'.$headline.'</info>');
		$this->printCounters(output: $output, summary: $summary);
		$this->printMappings(output: $output, summary: $summary);
		$this->reportOrphans(output: $output);

		if ($summary['failed'] > 0 || $summary['refused'] > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()

	/**
	 * The migration mode the dry-run flag asks for.
	 *
	 * @param bool $dryRun Whether nothing may be written.
	 *
	 * @return string
	 */
	private function modeFor(bool $dryRun): string {
		if ($dryRun === true) {
			return TenantMigrationServiceInterface::MODE_PREVIEW;
		}

		return TenantMigrationServiceInterface::MODE_APPLY;
	}//end modeFor()

	/**
	 * Print every counter of the summary.
	 *
	 * @param OutputInterface      $output  The console.
	 * @param array<string, mixed> $summary The migration's summary.
	 *
	 * @return void
	 */
	private function printCounters(OutputInterface $output, array $summary): void {
		$output->writeln('  total    = ' . $summary['total']);
		$output->writeln('  migrated = ' . $summary['migrated']);
		$output->writeln('  repaired = ' . $summary['repaired']);
		$output->writeln('  skipped  = ' . $summary['skipped']);
		$output->writeln('  refused  = ' . $summary['refused']);
		$output->writeln('  failed   = ' . $summary['failed']);
		$output->writeln('  unmigrated = ' . (int)($summary['unmigrated'] ?? 0) . ' (stored tenants with no Organisation of the same uuid)');
	}//end printCounters()

	/**
	 * Print each tenant's organisation, then each tenant that was refused.
	 *
	 * A refused tenant is louder than a failed one, because the damage is
	 * done by acting on the report rather than by the migration itself.
	 *
	 * @param OutputInterface      $output  The console.
	 * @param array<string, mixed> $summary The migration's summary.
	 *
	 * @return void
	 */
	private function printMappings(OutputInterface $output, array $summary): void {
		foreach ($summary['mappings'] as $mapping) {
			$output->writeln('  ' . $mapping['tenant'] . ' -> ' . $mapping['organisation']);
		}

		foreach (($summary['collisions'] ?? []) as $collision) {
			$output->writeln(
				'<error>  REFUSED ' . $collision['tenant'] . ': slug "' . $collision['slug']
				. '" is held by organisation ' . $collision['heldBy']
				. '. Nothing was written and no mapping is reported. Rename one of the two, then re-run.</error>'
			);
		}
	}//end printMappings()

	/**
	 * Print the satellite orphan scan.
	 *
	 * Orphans do NOT fail the command. A row pointing at a tenant that does
	 * not exist is a thing an operator has to look at, not a reason to refuse
	 * a migration that wrote the right rows. It is reported and never mapped:
	 * there is no safe guess about which organisation an orphan meant, and
	 * guessing would attach one tenant's mandates or quotas to another.
	 *
	 * @param OutputInterface $output Console output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tenancy-onto-openregister-organisation/tasks.md
	 */
	private function reportOrphans(OutputInterface $output): void {
		$report = $this->orphanScanner->reportOrphans();

		$output->writeln('');
		$output->writeln('<info>satellite scan</info>');
		$output->writeln('  scanned   = ' . $report['scanned']);
		$output->writeln('  templates = ' . $report['templates'] . ' (shipped tier quota templates, not orphans)');
		$output->writeln('  orphans   = ' . $report['orphans']);

		foreach ($report['rows'] as $orphan) {
			$reference = $orphan['tenantRef'];
			if ($reference === '') {
				$reference = '(empty)';
			}

			$output->writeln(
				'<comment>  ORPHAN ' . $orphan['schema'] . ' ' . $orphan['row']
				. ' references ' . $reference . ', which resolves to no organisation. '
				. 'Reported only. Nothing was mapped.</comment>'
			);
		}
	}//end reportOrphans()
}//end class
