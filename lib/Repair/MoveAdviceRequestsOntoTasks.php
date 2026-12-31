<?php

/**
 * Move every advice request and consultation onto an OpenRegister task.
 *
 * Task 4.6 of advice-onto-task. While `advice_store` is `task`, a request written
 * before that (or before this release) has a schema row and no task, so the
 * task store the reads move to would miss it. This step writes the missing
 * task for every `adviceRequestRecord` and `consultation` row, in the state the
 * row is in, keyed on the row so a second run writes nothing. The rows stay:
 * the schemas leave the register only in the remove step, one release later.
 *
 * With `advice_store` set to `schema` it does nothing: a task written then
 * would not follow the row's later transitions. An unset setting reads as
 * `schema` (design decision 7), so only an instance set to `task` moves its rows.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Writes the advice task of every advice row that has none.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class MoveAdviceRequestsOntoTasks implements IRepairStep {
	use RunsUnderSystemIdentity;

	/**
	 * Rows read per page.
	 *
	 * @var integer
	 */
	private const PAGE_SIZE = 200;

	/**
	 * The schemas moved: the slug the task key carries, by the setting naming the schema.
	 *
	 * @var array<string, string>
	 */
	private const SCHEMAS = [
		'advice_request_record_schema' => 'adviceRequestRecord',
		'consultation_schema' => 'consultation',
	];

	/**
	 * Build the step.
	 *
	 * @param SettingsService $settingsService OpenRegister access and the configured schemas.
	 * @param AdviceTaskStore $taskStore       The advice_store gateway that writes each task.
	 * @param LoggerInterface $logger          Logs the counts.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly AdviceTaskStore $taskStore,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	#[Override]
	public function getName(): string {
		return 'Move Dossiq advice requests and consultations onto OpenRegister tasks';
	}//end getName()

	/**
	 * Run the step.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->settingsService->isOpenRegisterAvailable() === false || $this->taskStore->writesTasks() === false) {
			$output->info('advice_store is not task, or OpenRegister is not available: no advice moved.');
			return;
		}

		$counts = ['moved' => 0, 'present' => 0, 'failed' => 0, 'skipped' => 0];

		// No session, so OpenRegister sees Anonymous: the reads run under the
		// system identity every other writing step uses.
		$this->withSystemIdentity(
			objectService: $this->settingsService->getObjectService(),
			work: function () use (&$counts): void {
				foreach (self::SCHEMAS as $schemaKey => $slug) {
					$counts = $this->moveSchema(schemaKey: $schemaKey, slug: $slug, counts: $counts);
				}
			}
		);

		$this->logger->info('Dossiq advice requests moved onto tasks', $counts);
		$output->info(
			sprintf(
				'Advice onto tasks: %d moved, %d already there, %d failed, %d skipped.',
				$counts['moved'],
				$counts['present'],
				$counts['failed'],
				$counts['skipped']
			)
		);
	}//end run()

	/**
	 * Page through one schema's rows and move each.
	 *
	 * @param string             $schemaKey The setting naming the schema.
	 * @param string             $slug      The slug the task key carries.
	 * @param array<string, int> $counts    The running counts.
	 *
	 * @return array<string, int> The counts.
	 */
	private function moveSchema(string $schemaKey, string $slug, array $counts): array {
		$rows = new ConfiguredSchemaRows(settingsService: $this->settingsService);
		$page = 1;
		$full = true;
		while ($full === true) {
			$found = $rows->search(schemaKey: $schemaKey, filters: ['_limit' => self::PAGE_SIZE, '_page' => $page]);
			foreach ($found as $row) {
				$counts[$this->taskStore->move(slug: $slug, row: $row)]++;
			}

			$full = (count($found) === self::PAGE_SIZE);
			$page++;
		}

		return $counts;
	}//end moveSchema()
}//end class
