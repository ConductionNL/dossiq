<?php

/**
 * Removes the retired `dossiqIntegration` schema and its leftover rows.
 *
 * The Integrations page reads integriq's connection registry since
 * adopt-connection-registry (archived 2026-10-10). The old schema stayed in the
 * register for one release so a revert could bring the old page back; that
 * release has shipped, so the register no longer declares it (#2716). Dropping
 * the declaration does not remove what an existing install already holds, so
 * this step does: the schema with its rows, its id in any register, and the
 * `dossiq_integration_schema` setting.
 *
 * Nothing reads or writes these rows any more, so deleting them loses nothing.
 * A failure is reported and never fails the upgrade; the step runs again on the
 * next upgrade.
 *
 * @category  Repair
 * @package   OCA\Dossiq\Repair
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Deletes the retired integration schema, its rows and its setting.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class RetireIntegrationSchema implements IRepairStep {

	/**
	 * Slug of the retired schema.
	 *
	 * @var string
	 */
	public const SCHEMA_SLUG = 'dossiqIntegration';

	/**
	 * The app setting that pointed at the retired schema.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'dossiq_integration_schema';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager Tells whether OpenRegister is installed.
	 * @param ContainerInterface $container  Resolves OpenRegister's mappers and deletion service.
	 * @param IAppConfig         $appConfig  Holds the retired setting.
	 * @param LoggerInterface    $logger     Records a failed retirement.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Step name shown by `occ maintenance:repair`.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Remove the retired Dossiq integration schema';
	}//end getName()

	/**
	 * Delete the schema with its rows, unlink it, and drop its setting.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$this->appConfig->deleteKey(AppIdentity::APP_ID, self::CONFIG_KEY);

		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$output->info('Integration schema: OpenRegister is not installed; nothing to remove.');
			return;
		}

		try {
			$removed = $this->retireAll();
		} catch (Throwable $e) {
			$output->warning('Integration schema: could not remove it: ' . $e->getMessage());
			$this->logger->warning(
				'Dossiq: removing the retired integration schema failed',
				['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);
			return;
		}

		if ($removed === []) {
			$output->info('Integration schema: already gone; nothing to remove.');
			return;
		}

		$output->info(
			'Integration schema: removed ' . count($removed) . ' schema(s) with '
			. array_sum($removed) . ' leftover row(s).'
		);
	}//end run()

	/**
	 * Retire every `dossiqIntegration` schema of this app.
	 *
	 * @return array<int, int> Schema id => rows deleted with it.
	 */
	private function retireAll(): array {
		$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
		$schemas = $schemaMapper->findAll(
			filters: [
				'application' => AppIdentity::APP_ID,
				'slug' => self::SCHEMA_SLUG,
			],
			_rbac: false,
			_multitenancy: false
		);

		$removed = [];
		foreach ($schemas as $schema) {
			$schemaId = (int)$schema->getId();
			$this->unlink(schemaId: $schemaId);
			$result = $this->container->get('OCA\OpenRegister\Service\SchemaDeletionService')
				->cascadeDeleteSchema(schema: $schema);
			$removed[$schemaId] = (int)($result['deletedCount'] ?? 0);
		}

		return $removed;
	}//end retireAll()

	/**
	 * Take the schema id out of every register that lists it.
	 *
	 * @param int $schemaId The schema being retired.
	 *
	 * @return void
	 */
	private function unlink(int $schemaId): void {
		$registerMapper = $this->container->get('OCA\OpenRegister\Db\RegisterMapper');
		foreach ($registerMapper->findAll(_rbac: false, _multitenancy: false) as $register) {
			$schemas = ($register->getSchemas() ?? []);
			$kept = array_values(
				array_filter(
					$schemas,
					static fn ($id): bool => (is_numeric($id) === false || (int)$id !== $schemaId)
				)
			);
			if (count($kept) === count($schemas)) {
				continue;
			}

			$register->setSchemas($kept);
			$registerMapper->update($register);
		}
	}//end unlink()
}//end class
