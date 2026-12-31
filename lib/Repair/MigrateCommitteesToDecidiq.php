<?php

/**
 * Dossiq Migrate Committees To Decidiq Repair
 *
 * Migration repair step: for each local `objectionAdvisoryCommittee`, cause a
 * GovernanceBody to exist in the decision app and record its id back on the
 * local row. A bezwaaradviescommissie IS a governance body, and governance
 * bodies belong to the decision app; dossiq carrying a second register of who
 * sits on what is the duplication this step ends.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\CommitteeDelegationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Raises a GovernanceBody per local committee and records the mapping.
 *
 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
 */
class MigrateCommitteesToDecidiq implements IRepairStep {

	use SearchesObjects;

	/**
	 * Committees read per pass.
	 *
	 * @var integer
	 */
	private const BATCH_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param CommitteeDelegationServiceInterface $delegation Raises the body in the decision app.
	 * @param SettingsServiceInterface            $settings   Resolves OpenRegister and the schema slugs.
	 * @param LoggerInterface            $logger     Logger.
	 */
	public function __construct(
		private readonly CommitteeDelegationServiceInterface $delegation,
		private readonly SettingsServiceInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name shown during the upgrade.
	 *
	 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Dossiq: hold objection advisory committees as governance bodies';

	}//end getName()

	/**
	 * Migrate every committee that has not been migrated yet.
	 *
	 * @param IOutput $output The migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objectService = $this->availableObjectService(output: $output);
		if ($objectService === null) {
			return;
		}

		$run = $this->migrationRun(objectService: $objectService, output: $output);
		if ($run === null) {
			return;
		}

		$this->report(output: $output, counts: $this->migrateAll(run: $run));

	}//end run()

	/**
	 * Where the committees live, or null when the register or schema is not configured.
	 *
	 * @param object  $objectService OpenRegister's object service.
	 * @param IOutput $output        The migration output.
	 *
	 * @return CommitteeMigrationRun|null The run, or null when the migration is skipped.
	 */
	private function migrationRun(object $objectService, IOutput $output): CommitteeMigrationRun|null {
		$register = $this->settings->getConfigValue(key: 'register');
		$schema = $this->settings->getConfigValue(key: 'objection_advisory_committee_schema');
		if ($register === '' || $schema === '') {
			$output->warning('Dossiq: the committee register/schema is not configured; committees were not migrated.');
			return null;
		}

		return new CommitteeMigrationRun(objectService: $objectService, register: $register, schema: $schema, output: $output);

	}//end migrationRun()

	/**
	 * Say how many committees were migrated, already mapped and failed.
	 *
	 * @param IOutput            $output The migration output.
	 * @param array<string, int> $counts The migrated, skipped and failed counts.
	 *
	 * @return void
	 */
	private function report(IOutput $output, array $counts): void {
		$output->info(
			sprintf(
				'Dossiq committees: %d migrated, %d already mapped, %d failed.',
				$counts['migrated'],
				$counts['skipped'],
				$counts['failed']
			)
		);

	}//end report()

	/**
	 * OpenRegister's object service when the decision app and OpenRegister are both present.
	 *
	 * @param IOutput $output The migration output.
	 *
	 * @return object|null The object service, or null when the migration is skipped.
	 */
	private function availableObjectService(IOutput $output): ?object {
		if ($this->delegation->isAvailable() === false) {
			// The decision app is an OPTIONAL runtime dependency. An install
			// without it keeps its local committees and keeps working; this is
			// the one case where skipping is correct rather than a silent
			// no-op, so it is reported as a skip and not as a success.
			$output->info('Dossiq: the decision app is not installed; committees stay local.');
			return null;
		}

		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			$output->warning('Dossiq: OpenRegister is not available; committees were not migrated.');
			return null;
		}

		return $objectService;
	}//end availableObjectService()

	/**
	 * Migrate every local committee under the system identity.
	 *
	 * @param CommitteeMigrationRun $run Where the committees live and where the migration reports.
	 *
	 * @return array<string, int> The migrated, skipped and failed counts.
	 *
	 * @throws RuntimeException When OpenRegister exposes no runAsSystem().
	 */
	private function migrateAll(CommitteeMigrationRun $run): array {
		// 🔴 A repair step runs during `occ upgrade`, where there is NO session.
		// Without a system identity OpenRegister resolves the actor as Anonymous
		// and refuses every write — and $output->warning() does not fail an
		// upgrade, so the migration would do nothing while the upgrade reported
		// success. The shared trait falls back to running the operation bare
		// when runAsSystem() is absent; here that fallback is the exact silent
		// no-op the spec forbids, so this step FAILS instead.
		$this->requireRunAsSystem(objectService: $run->objectService);

		$counts = ['migrated' => 0, 'skipped' => 0, 'failed' => 0];

		$run->objectService->runAsSystem(
			function () use ($run, &$counts): void {
				$committees = $this->readCommittees(run: $run);

				foreach ($committees as $committee) {
					$counts[$this->migrateOne(run: $run, committee: $committee)]++;
				}
			}
		);

		return $counts;
	}//end migrateAll()

	/**
	 * Refuse to run when OpenRegister cannot establish a system identity.
	 *
	 * @param object $objectService OpenRegister's object service.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister exposes no runAsSystem().
	 */
	private function requireRunAsSystem(object $objectService): void {
		if (method_exists($objectService, 'runAsSystem') === false) {
			throw new RuntimeException(
				'Dossiq: OpenRegister exposes no runAsSystem(); the committee migration cannot establish an identity and refuses to run as Anonymous.'
			);
		}
	}//end requireRunAsSystem()

	/**
	 * Read the local committees.
	 *
	 * @param CommitteeMigrationRun $run Where the committees live and where the migration reports.
	 *
	 * @return array<int, array<string, mixed>> The committee rows.
	 */
	private function readCommittees(CommitteeMigrationRun $run): array {
		try {
			$filters = ['_limit' => self::BATCH_LIMIT];
			return $this->searchObjectsAsArrays(objectService: $run->objectService, register: $run->register, schema: $run->schema, filters: $filters);
		} catch (Throwable $e) {
			$run->output->warning('Dossiq: could not list committees: ' . $e->getMessage());
			$this->logger->warning(
				'MigrateCommitteesToDecidiq: list failed',
				['error' => $e->getMessage()]
			);

			return [];
		}

	}//end readCommittees()

	/**
	 * Migrate one committee, or account for why it was not migrated.
	 *
	 * @param CommitteeMigrationRun $run       Where the committees live and where the migration reports.
	 * @param array<string, mixed>  $committee The committee row.
	 *
	 * @return string The tally it counts in: `migrated`, `skipped` or `failed`.
	 */
	private function migrateOne(CommitteeMigrationRun $run, array $committee): string {
		$id = $this->idOf(committee: $committee);
		if ($id === '') {
			return 'failed';
		}

		if (trim((string)($committee['governanceBodyId'] ?? '')) !== '') {
			return 'skipped';
		}

		$bodyId = $this->raisedBody(run: $run, committee: $committee);
		if ($bodyId === null) {
			return 'failed';
		}

		return $this->recorded(run: $run, committee: array_merge($committee, ['governanceBodyId' => $bodyId]));

	}//end migrateOne()

	/**
	 * The committee's id, from the row itself or from its `@self` block.
	 *
	 * @param array<string, mixed> $committee The committee row.
	 *
	 * @return string The id, or '' when the row carries none.
	 */
	private function idOf(array $committee): string {
		return (string)($committee['id'] ?? ($committee['@self']['id'] ?? ''));

	}//end idOf()

	/**
	 * Raise (or find) the decision app's governance body for one committee.
	 *
	 * @param CommitteeMigrationRun $run       Where the migration reports.
	 * @param array<string, mixed>  $committee The committee row.
	 *
	 * @return string|null The body id, or null when it could not be raised.
	 */
	private function raisedBody(CommitteeMigrationRun $run, array $committee): string|null {
		try {
			return $this->delegation->ensureGovernanceBody(committee: $committee);
		} catch (Throwable $e) {
			// One committee that cannot be raised must not abandon the rest.
			// It is counted and named, so the summary line reports a partial
			// run as partial rather than as a clean one.
			$id = $this->idOf(committee: $committee);
			$run->output->warning('Dossiq: could not migrate committee ' . $id . ': ' . $e->getMessage());
			$this->logger->warning(
				'MigrateCommitteesToDecidiq: committee failed',
				['committee' => $id, 'error' => $e->getMessage()]
			);

			return null;
		}

	}//end raisedBody()

	/**
	 * Record the body id on the local committee.
	 *
	 * @param CommitteeMigrationRun $run       Where the committees live and where the migration reports.
	 * @param array<string, mixed>  $committee The committee row, its governanceBodyId already set.
	 *
	 * @return string `migrated`, or `failed` when the note could not be saved.
	 */
	private function recorded(CommitteeMigrationRun $run, array $committee): string {
		$id = $this->idOf(committee: $committee);
		$target = new ObjectFindTarget(register: $run->register, schema: $run->schema);
		try {
			$run->objectService->saveObject(object: $committee, options: new ObjectSaveOptions(target: $target, uuid: $id));
		} catch (Throwable $e) {
			// The body exists; only the local note failed. Counted as failed so
			// the summary is honest, and harmless to retry: the other side
			// resolves on (sourceApp, externalReference) and will match the
			// body it already has rather than minting a second.
			$run->output->warning('Dossiq: raised a body for committee ' . $id . ' but could not record it: ' . $e->getMessage());

			return 'failed';
		}

		return 'migrated';

	}//end recorded()

}//end class
