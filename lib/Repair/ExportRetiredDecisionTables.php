<?php

/**
 * Dossiq ExportRetiredDecisionTables repair step.
 *
 * The old `decisionTable` schema is retired: every decision table lives in
 * OpenRegister's `decision-tables` register. Rows an instance still holds in
 * the old schema (switched-off tables, or tables OpenRegister refused when
 * they were moved) are written to a JSON file in dossiq's app data folder,
 * `retired/decision-tables.json`, so none is lost when the schema goes.
 * Decided by Ruben on dossiq#10473: export, then remove.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-tables/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RepairSchemas;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\NotFoundException;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Writes the rows left in the retired decisionTable schema to app data.
 *
 * @spec openspec/specs/decision-tables/spec.md#requirement-the-upgrade-moves-the-stored-tables-req-dto-002
 */
class ExportRetiredDecisionTables implements IRepairStep {
	use RunsUnderSystemIdentity;
	use SearchesObjects;

	/**
	 * The app data folder the export is written to.
	 */
	public const FOLDER = 'retired';

	/**
	 * The file name of the export.
	 */
	public const FILE = 'decision-tables.json';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Resolves the old schema.
	 * @param IAppDataFactory          $appDataFactory  Dossiq's app data folder.
	 * @param LoggerInterface          $logger          Logs a failed read or write.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppDataFactory $appDataFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	* @spec openspec/specs/decision-tables/spec.md#requirement-the-upgrade-moves-the-stored-tables-req-dto-002
	 */
	#[Override]
	public function getName(): string {
		return 'Export the decision tables left in dossiq\'s retired decisionTable schema';
	}//end getName()

	/**
	 * Export the remaining rows, under the system identity.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	* @spec openspec/specs/decision-tables/spec.md#requirement-the-upgrade-moves-the-stored-tables-req-dto-002
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objects = $this->settingsService->getObjectService();
		$this->withSystemIdentity(objectService: $objects, work: fn () => $this->export(output: $output));
	}//end run()

	/**
	 * Write the rows, or say there are none.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 */
	private function export(IOutput $output): void {
		$rows = $this->oldRows();
		if ($rows === []) {
			$output->info('ExportRetiredDecisionTables: no decision tables left in the retired schema.');
			return;
		}

		try {
			$this->write(rows: $rows);
		} catch (Throwable $e) {
			$output->warning($this->failureMessage(count: count($rows), error: $e));
			return;
		}

		$this->reportExported(output: $output, count: count($rows));
	}//end export()

	/**
	 * Log that the rows could not be written, and the line the upgrade says; the upgrade goes on.
	 *
	 * @param int       $count The number of rows that were not written.
	 * @param Throwable $error What went wrong.
	 *
	 * @return string The warning for the upgrade output.
	 */
	private function failureMessage(int $count, Throwable $error): string {
		$this->logger->error(
			'ExportRetiredDecisionTables: the remaining decision tables could not be written to app data.',
			['count' => $count, 'exception' => $error->getMessage()]
		);

		return 'ExportRetiredDecisionTables: '.$count.' decision table(s) could not be exported (see the log).';
	}//end failureMessage()

	/**
	 * Write the rows as JSON to `retired/decision-tables.json`, replacing an earlier export.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return void
	 */
	private function write(array $rows): void {
		$appData = $this->appDataFactory->get('dossiq');
		try {
			$folder = $appData->getFolder(self::FOLDER);
		} catch (NotFoundException) {
			$folder = $appData->newFolder(self::FOLDER);
		}

		$json = json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		if ($folder->fileExists(self::FILE) === false) {
			$folder->newFile(self::FILE, $json);
			return;
		}

		$folder->getFile(self::FILE)->putContent($json);
	}//end write()

	/**
	 * Say how many rows were written, and where.
	 *
	 * @param IOutput $output The repair output.
	 * @param int     $count  The number of rows written.
	 *
	 * @return void
	 */
	private function reportExported(IOutput $output, int $count): void {
		$output->warning(
			'ExportRetiredDecisionTables: '.$count.' decision table(s) left in the retired schema were written to '
			.'dossiq\'s app data, '.self::FOLDER.'/'.self::FILE.'.'
		);
	}//end reportExported()

	/**
	 * The rows the old schema still holds; none when it was never configured.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function oldRows(): array {
		$target = (new RepairSchemas(settingsService: $this->settingsService))->configured(schemaKey: 'decision_table_schema');
		if ($target === null) {
			return [];
		}

		try {
			return $this->searchObjectsAsArraysUnscoped(
				objectService: $target->objectService,
				register: $target->register,
				schema: $target->schema,
				filters: ['_limit' => 500],
			);
		} catch (Throwable $e) {
			$this->logger->warning('ExportRetiredDecisionTables: the retired decision tables could not be read.', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end oldRows()
}//end class
