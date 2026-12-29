<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RepairSchema;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Override;
use Throwable;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Delete the connection-status rows of the retired integration schema.
 *
 * The Integrations page reads integriq's connection registry, and dossiq
 * stopped writing its own status rows one release ago. The schema is gone
 * from the shipped register; an instance that ran an older version still
 * holds its rows. They carry no user data, only a connection's title and its
 * last status, and integriq rebuilds that from dossiq's declaration.
 *
 * The config key the older register import wrote is both the way to the
 * schema and the step's own bookmark: it is dropped once every row went, so
 * an instance without it (a fresh install, or one already cleaned) has
 * nothing to do, and a row that stayed is tried again on the next repair.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
 */
class RemoveRetiredIntegrationRows implements IRepairStep {
	use RunsUnderSystemIdentity;

	/**
	 * The config key the older register import stored the schema under.
	 *
	 * @var string
	 */
	public const SCHEMA_KEY = 'dossiq_integration_schema';

	/**
	 * The step reads the schema key, finds OpenRegister, and logs what stayed.
	 *
	 * @param IAppConfig $appConfig Where the schema key lives.
	 * @param SettingsServiceInterface $settingsService The register and OpenRegister's object service.
	 * @param LoggerInterface $logger Where a row that could not go is named.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Delete every row of the retired schema, then drop its key when none stayed.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
	 */
	#[Override]
	public function run(IOutput $output): void {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, self::SCHEMA_KEY, '');
		if ($schema === '') {
			return;
		}

		$source = $this->source();
		if ($source === null) {
			$output->info('Dossiq integrations: OpenRegister or the register is unavailable; the old connection-status rows wait for the next repair.');
			return;
		}

		$source->schema = $schema;
		$this->report(output: $output, tally: $this->removeAll(source: $source));
	}//end run()

	/**
	 * Drop the schema key when no row stayed, and say what happened.
	 *
	 * @param IOutput $output The repair output.
	 * @param array{removed: int, kept: int} $tally How many rows went and how many stayed.
	 *
	 * @return void
	 */
	private function report(IOutput $output, array $tally): void {
		if ($tally['kept'] === 0) {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, self::SCHEMA_KEY);
		}

		$output->info(
			sprintf('Dossiq integrations: removed %d old connection-status row(s), kept %d named in the log.', $tally['removed'], $tally['kept'])
		);
	}//end report()

	/**
	 * @return string The step's name.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
	 */
	#[Override]
	public function getName(): string {
		return 'Delete the connection-status rows Dossiq no longer uses';
	}//end getName()

	/**
	 * The register to read, or null when OpenRegister or the register is missing.
	 *
	 * @return RepairSchema|null The register, its schema not yet set.
	 */
	private function source(): RepairSchema|null {
		$objects = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $register === '') {
			return null;
		}

		return new RepairSchema(objectService: $objects, register: $register);
	}//end source()

	/**
	 * Delete every row of the schema as the system user, and count the outcomes.
	 *
	 * @param RepairSchema $source The register, its schema set to the retired one.
	 *
	 * @return array{removed: int, kept: int} How many rows went and how many stayed.
	 */
	private function removeAll(RepairSchema $source): array {
		$tally = ['removed' => 0, 'kept' => 0];
		$this->withSystemIdentity(
			objectService: $source->objectService,
			work: function () use ($source, &$tally): void {
				$tally = $this->removeRows(source: $source);
			}
		);

		return $tally;
	}//end removeAll()

	/**
	 * Delete every row of the schema, each on its own; a refusal keeps that row.
	 *
	 * @param RepairSchema $source The register, its schema set to the retired one.
	 *
	 * @return array{removed: int, kept: int} How many rows went and how many stayed.
	 */
	private function removeRows(RepairSchema $source): array {
		$tally = ['removed' => 0, 'kept' => 0];
		$target = new ObjectFindTarget(register: $source->register, schema: $source->schema);
		foreach ($this->rowIds(source: $source, schema: $source->schema) as $id) {
			$outcome = 'kept';
			if ($this->deleted(objects: $source->objectService, deletion: new ObjectDeletion(uuid: $id, target: $target)) === true) {
				$outcome = 'removed';
			}

			$tally[$outcome]++;
		}

		return $tally;
	}//end removeRows()

	/**
	 * The ids of every row of the schema, all read before any is deleted.
	 *
	 * Reading first keeps the paging stable: deleting while paging would skip
	 * the rows that move up a page. A schema OpenRegister no longer finds
	 * reads as empty.
	 *
	 * @param RepairSchema $source The register to read.
	 * @param string $schema The retired schema.
	 *
	 * @return array<int, string> The row ids.
	 */
	private function rowIds(RepairSchema $source, string $schema): array {
		$source->schema = $schema;
		$ids = [];
		try {
			foreach ($source->rows(pageSize: 200) as $row) {
				$ids[] = trim($source->idOf(row: $row));
			}
		} catch (Throwable $e) {
			$this->logger->info('Dossiq integrations: schema ' . $schema . ' reads as empty: ' . $e->getMessage(), ['app' => AppIdentity::APP_ID]);
		}

		return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
	}//end rowIds()

	/**
	 * Whether one row went; a refusal is named in the log.
	 *
	 * @param object $objects OpenRegister's object service.
	 * @param ObjectDeletion $deletion The row to delete.
	 *
	 * @return bool True when it went.
	 */
	private function deleted(object $objects, ObjectDeletion $deletion): bool {
		try {
			$objects->deleteObject($deletion);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq integrations: row ' . $deletion->uuid . ' stays: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'exception' => $e]
			);
			return false;
		}
	}//end deleted()
}//end class
