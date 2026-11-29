<?php

/**
 * Dossiq repair step: shipped status phases reach stored status types
 *
 * A status type names the phase it belongs to (`phase`), which the process
 * analysis groups its days by. The register import creates a shipped object
 * once and leaves a stored one alone, so an instance that stored its status
 * types before the property existed has them without a phase, and the
 * analysis draws each such status as a column of its own. This step copies
 * the shipped phase onto such a row, found by its shipped slug.
 *
 * It writes only a row that names no phase, so an administrator's choice
 * survives, it never creates a row, and a second run writes nothing.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies each shipped status type's phase onto its stored row. Idempotent, non-fatal.
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */
class CopyShippedStatusPhases implements IRepairStep {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the status type schema.
	 * @param LoggerInterface $logger          Logger.
	 * @param string          $registerFile    The shipped register file; '' for the app's own.
	 * @param string          $fragmentDir     The shipped register fragments; '' for the app's own.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly string $registerFile = '',
		private readonly string $fragmentDir = '',
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function getName(): string {
		return 'Copy the shipped status phases onto stored status types';
	}//end getName()

	/**
	 * Copy every missing phase. Never throws.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function run(IOutput $output): void {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('status_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			$output->info('OpenRegister or the status type schema is unavailable, skipping the status phases.');
			return;
		}

		$copied = 0;
		foreach ($this->shippedPhases() as $slug => $phase) {
			try {
				$stored = (array)$this->runAsSystemIfAvailable(
					objectService: $objectService,
					operation: fn (): array => ($this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $slug) ?? [])
				);
				$id = (string)($stored['id'] ?? '');
				if ($id === '' || empty($stored['phase']) === false) {
					continue;
				}

				$this->runAsSystemIfAvailable(
					objectService: $objectService,
					operation: fn (): ?array => $this->patchObjectAsArray(
						objectService: $objectService,
						register: $register,
						schema: $schema,
						id: $id,
						changes: ['phase' => $phase],
					)
				);
				$copied++;
			} catch (Throwable $e) {
				$this->logger->warning(
					'CopyShippedStatusPhases: a status type kept its row without a phase',
					['statusType' => $slug, 'error' => $e->getMessage()]
				);
			}//end try
		}//end foreach

		$output->info("Copied the phase onto {$copied} stored status type(s).");
	}//end run()

	/**
	 * The phase the shipped register gives each status type, by its slug.
	 *
	 * The register file with its fragments merged in, as the import reads it.
	 *
	 * @return array<string, mixed> The phase (a translatable text) by slug.
	 */
	private function shippedPhases(): array {
		$settings = dirname(__DIR__) . '/Settings';
		$file = $this->registerFile;
		if ($file === '') {
			$file = $settings . '/dossiq_register.json';
		}

		$dir = $this->fragmentDir;
		if ($dir === '') {
			$dir = $settings . '/register.d';
		}

		if (file_exists($file) === false) {
			return [];
		}

		$base = json_decode((string)file_get_contents($file), true);
		if (is_array($base) === false) {
			return [];
		}

		[$config] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $dir);

		$found = [];
		foreach ((array)($config['components']['objects'] ?? []) as $row) {
			if (is_array($row) === false || ($row['@self']['schema'] ?? '') !== 'statusType') {
				continue;
			}

			$slug = (string)($row['@self']['slug'] ?? '');
			if ($slug !== '' && empty($row['phase']) === false) {
				$found[$slug] = $row['phase'];
			}
		}

		return $found;
	}//end shippedPhases()
}//end class
