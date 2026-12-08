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
use OCA\Dossiq\Repair\Support\RunsOnceWithObjectService;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Delete the connection-status rows of the retired integration schema.
 *
 * The Integrations page reads integriq's connection registry, and dossiq
 * stopped writing its own status rows one release ago. The schema is gone
 * from the shipped register; an instance that ran an older version still
 * holds its rows. They carry no user data, only a connection's title and its
 * last status, and integriq rebuilds that from dossiq's declaration. The
 * step finds the schema through the config key the older register import
 * wrote, deletes each row, and then drops that key. An instance without the
 * key never had the schema and has nothing to remove.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
 */
class RemoveRetiredIntegrationRows implements IRepairStep {
	use RunsUnderSystemIdentity;
	use RunsOnceWithObjectService;

	/**
	 * The config key the older register import stored the schema under.
	 *
	 * @var string
	 */
	public const SCHEMA_KEY = 'dossiq_integration_schema';

	public const DONE_KEY = 'retired_integration_rows_removed';

	public const DONE_VERSION = '1';

	/**
	 * What the upgrade output says when OpenRegister is unavailable.
	 *
	 * @var string
	 */
	private const UNAVAILABLE_NOTE = 'Dossiq integrations: OpenRegister unavailable; the old connection-status rows stay until the next repair.';

	private const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register and schema configuration.
	 * @param IAppConfig $appConfig Where the step records that it ran.
	 * @param LoggerInterface $logger Where a row that could not go is named.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
	 */
	#[Override]
	public function run(IOutput $output): void {
		$this->onceWithObjectService(
			output: $output,
			work: function (object $objectService) use ($output): void {
				$this->removeAll(objectService: $objectService, output: $output);
			}
		);
	}//end run()

	/**
	 * Delete every row of the retired schema, then forget the schema's key.
	 *
	 * The key is only dropped, and the step only marked done, when every row
	 * went: a row that stayed is retried on the next repair.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-old-integration-schema-is-gone-and-its-rows-with-it-req-admin-028
	 */
	private function removeAll(object $objectService, IOutput $output): void {
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, self::SCHEMA_KEY, '');
		if ($register === '' || $schema === '') {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::DONE_KEY, self::DONE_VERSION);
			$output->info('Dossiq integrations: no old connection-status schema configured; nothing to remove.');
			return;
		}

		$removed = 0;
		$kept = 0;
		foreach ($this->rowIds(objectService: $objectService, register: $register, schema: $schema) as $id) {
			if ($this->removeOne(objectService: $objectService, register: $register, schema: $schema, id: $id) === true) {
				$removed++;
				continue;
			}

			$kept++;
		}

		if ($kept === 0) {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, self::SCHEMA_KEY);
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::DONE_KEY, self::DONE_VERSION);
		}

		$output->info(
			'Dossiq integrations: removed ' . $removed . ' old connection-status row(s), kept ' . $kept . ' named in the log.'
		);
	}//end removeAll()

	/**
	 * The ids of every row of the schema, read before any is deleted.
	 *
	 * Reading first keeps the paging stable: deleting while paging would skip
	 * the rows that move up a page.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register The register.
	 * @param string $schema The retired schema.
	 *
	 * @return array<int, string> The row ids.
	 */
	private function rowIds(object $objectService, string $register, string $schema): array {
		$source = new RepairSchema(objectService: $objectService, register: $register);
		$source->schema = $schema;
		$ids = [];
		try {
			foreach ($source->rows(pageSize: self::PAGE_SIZE) as $row) {
				$id = trim($source->idOf(row: $row));
				if ($id !== '') {
					$ids[] = $id;
				}
			}
		} catch (Throwable $e) {
			$this->logger->info(
				'Dossiq integrations: the old connection-status schema ' . $schema . ' could not be read (' . $e->getMessage() . '); treated as empty',
				['app' => AppIdentity::APP_ID],
			);
		}

		return $ids;
	}//end rowIds()

	/**
	 * Delete one row.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register The register.
	 * @param string $schema The retired schema.
	 * @param string $id The row.
	 *
	 * @return bool True when it went.
	 */
	private function removeOne(object $objectService, string $register, string $schema, string $id): bool {
		try {
			$objectService->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq integrations: old connection-status row ' . $id . ' could not go: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'exception' => $e],
			);

			return false;
		}

		return true;
	}//end removeOne()
}//end class
