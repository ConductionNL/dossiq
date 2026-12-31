<?php

/**
 * Dossiq dossiq:demo:seed command.
 *
 * Seeds a demonstrable caseload from lib/Settings/demo_caseload_seed_data.json:
 * cases across the shipped case types plus their tasks, positioned so every
 * dashboard widget has rows to show.
 *
 * Safe to re-run. A case whose title is already present is skipped, and its
 * tasks with it.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Command;

use OCA\Dossiq\Kernel\Contracts\DemoCaseloadReportInterface;
use OCA\Dossiq\Kernel\Contracts\DemoCaseloadSeedDataServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Override;

/**
 * Seed the demo caseload.
 *
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 */
class SeedDemoCaseloadCommand extends Command {
	/**
	 * Help text of the --verify-only option.
	 */
	private const VERIFY_ONLY_HELP = 'Report what is already in the register and create nothing.';

	/**
	 * Help text of the --file option.
	 */
	private const FILE_HELP = 'Seed the cases of this file (same format as lib/Settings/demo_caseload_seed_data.json) instead of the shipped ones.';

	/**
	 * Wire the command against the seeder and the user/group managers.
	 *
	 * @param DemoCaseloadSeedDataServiceInterface $seeder The demo caseload seeder.
	 * @param DemoCaseloadReportInterface $report Reads the caseload buckets back.
	 * @param IUserSession $userSession Session used to impersonate an admin.
	 * @param IGroupManager $groupManager Resolves an admin to impersonate.
	 */
	public function __construct(
		private readonly DemoCaseloadSeedDataServiceInterface $seeder,
		private readonly DemoCaseloadReportInterface $report,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Define the command name, description and options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-app-scaffold/spec.md
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'dossiq:demo:seed')
			->setDescription('Seed a demo caseload of cases and tasks, so the dashboard has something to show.')
			->addOption(name: 'verify-only', mode: InputOption::VALUE_NONE, description: self::VERIFY_ONLY_HELP)
			->addOption(name: 'file', mode: InputOption::VALUE_REQUIRED, description: self::FILE_HELP);
	}//end configure()

	/**
	 * Run the seed and report what landed.
	 *
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Symfony command exit code.
	 *
	 * @spec openspec/specs/dossiq-app-scaffold/spec.md
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		// OpenRegister enforces RBAC on saveObject against the current user.
		// occ runs with no session ("Anonymous"), which lacks create rights on
		// the Case schema, so impersonate an admin for the seed.
		if ($this->userSession->getUser() === null && $this->impersonateAdmin(output: $output) === false) {
			return Command::FAILURE;
		}

		$verifyOnly = (bool)$input->getOption('verify-only');

		try {
			if ($verifyOnly === false) {
				$this->seed(output: $output, file: $this->fileOption(input: $input));
			}

			$buckets = $this->report->buckets();
		} catch (\Throwable $e) {
			$output->writeln('<error>Demo caseload seed failed: ' . $e->getMessage() . '</error>');
			return Command::FAILURE;
		}

		// Read back from the register, because the deadline a case ends up with
		// is materialised by OpenRegister, not written by the seed.
		$this->printBuckets(output: $output, buckets: $buckets);

		if ($buckets['tasksOpen'] === 0) {
			$output->writeln('');
			$output->writeln('<error>No open tasks landed. Demo tasks go to OpenRegister\'s task engine, so check that OpenRegister is enabled.</error>');
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()

	/**
	 * Impersonate the first admin, so OpenRegister grants the seed its writes.
	 *
	 * @param OutputInterface $output Console output.
	 *
	 * @return bool False when no admin exists.
	 */
	private function impersonateAdmin(OutputInterface $output): bool {
		$admin = $this->resolveAdmin();
		if ($admin === null) {
			$output->writeln('<error>No admin user found to run the seed under.</error>');
			return false;
		}

		$this->userSession->setUser($admin);
		$output->writeln('<comment>Seeding as admin user "' . $admin->getUID() . '".</comment>');
		return true;
	}//end impersonateAdmin()

	/**
	 * The --file option as a path, or null when it is absent or empty.
	 *
	 * @param InputInterface $input Console input.
	 *
	 * @return string|null The caseload file, or null for the shipped one.
	 */
	private function fileOption(InputInterface $input): ?string {
		$file = $input->getOption('file');
		if (is_string($file) === false || $file === '') {
			return null;
		}

		return $file;
	}//end fileOption()

	/**
	 * Seed the caseload and print what was created.
	 *
	 * @param OutputInterface $output Console output.
	 * @param string|null     $file   A caseload file instead of the shipped one.
	 *
	 * @return void
	 */
	private function seed(OutputInterface $output, ?string $file): void {
		$result = $this->seeder->seed(file: $file);
		$output->writeln('<info>dossiq:demo:seed done</info>');
		$output->writeln('  cases created = ' . $result['cases']);
		$output->writeln('  tasks created = ' . $result['tasks']);
		$output->writeln('  cases skipped = ' . $result['skipped'] . ' (already present)');
	}//end seed()

	/**
	 * Print what the dashboard will read.
	 *
	 * @param OutputInterface    $output  Console output.
	 * @param array<string, int> $buckets The read-back buckets.
	 *
	 * @return void
	 */
	private function printBuckets(OutputInterface $output, array $buckets): void {
		$output->writeln('');
		$output->writeln('<info>What the dashboard will read</info>');
		$output->writeln('  open cases          = ' . $buckets['open']);
		$output->writeln('  overdue             = ' . $buckets['overdue']);
		$output->writeln('  deadline within 3d  = ' . $buckets['dueSoon']);
		$output->writeln('  closed              = ' . $buckets['closed']);
		$output->writeln('  open tasks          = ' . $buckets['tasksOpen']);
		$output->writeln('  tasks due within 3d = ' . $buckets['tasksDue']);
	}//end printBuckets()

	/**
	 * Resolve the first member of the admin group, if any.
	 *
	 * @return IUser|null The admin user to impersonate, or null when none exists.
	 */
	private function resolveAdmin(): ?IUser {
		$adminGroup = $this->groupManager->get('admin');
		if ($adminGroup === null) {
			return null;
		}

		$users = $adminGroup->getUsers();
		if (count($users) === 0) {
			return null;
		}

		return reset($users);
	}//end resolveAdmin()
}//end class
