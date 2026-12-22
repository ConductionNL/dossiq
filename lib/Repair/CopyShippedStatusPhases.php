<?php

/**
 * Dossiq repair step: shipped status phases reach stored status types
 *
 * A status type names the phase it belongs to (`phase`), which the process
 * analysis groups its days by. The register import creates a shipped object
 * once and leaves a stored one alone, so an instance that stored its status
 * types before the property existed has them without a phase, and the
 * analysis draws each such status as a column of its own. This step gives
 * such a row the shipped phase, found by its shipped slug.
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

use OCA\Dossiq\Repair\Support\ShippedStatusPhases;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Gives each stored status type without a phase the shipped one. Idempotent, non-fatal.
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */
class CopyShippedStatusPhases implements IRepairStep {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService     $settingsService Bridge to OpenRegister and the status type schema.
	 * @param LoggerInterface     $logger          Told which status type kept no phase, and why.
	 * @param ShippedStatusPhases $shipped         The phases the register ships, by slug.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ShippedStatusPhases $shipped = new ShippedStatusPhases(),
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	#[Override]
	public function getName(): string {
		return 'Copy the shipped status phases onto stored status types';
	}//end getName()

	/**
	 * Fill every missing phase. Never throws.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	#[Override]
	public function run(IOutput $output): void {
		$store = $this->settingsService->getObjectService();
		$where = [
			'register' => $this->settingsService->getConfigValue('register'),
			'schema'   => $this->settingsService->getConfigValue('status_type_schema'),
		];
		if ($store === null || in_array('', $where, true) === true) {
			$output->info('OpenRegister or the status type schema is unavailable, skipping the status phases.');
			return;
		}

		$filled = 0;
		foreach ($this->shipped->bySlug() as $slug => $phase) {
			if ($this->fill(store: $store, target: ($where + ['slug' => $slug, 'phase' => $phase])) === true) {
				$filled++;
			}
		}

		$output->info("Copied the phase onto {$filled} stored status type(s).");
	}//end run()

	/**
	 * Give one stored status type the shipped phase, when it is held and names none.
	 *
	 * @param object                                                         $store  The OpenRegister object service.
	 * @param array{register: string, schema: string, slug: string, phase: mixed} $target The register, schema, shipped slug and shipped phase.
	 *
	 * @return bool Whether the row was written.
	 */
	private function fill(object $store, array $target): bool {
		try {
			return (bool)$this->runAsSystemIfAvailable(
				objectService: $store,
				operation: fn (): bool => $this->copyPhase(store: $store, target: $target)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CopyShippedStatusPhases: a status type kept its row without a phase',
				['statusType' => $target['slug'], 'error' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end fill()

	/**
	 * Write the shipped phase onto the stored status type, when it has none.
	 *
	 * @param object                                                         $store  The OpenRegister object service.
	 * @param array{register: string, schema: string, slug: string, phase: mixed} $target The register, schema, shipped slug and shipped phase.
	 *
	 * @return bool Whether the row was written.
	 */
	private function copyPhase(object $store, array $target): bool {
		$id = $this->phaselessRowId(store: $store, target: $target);
		if ($id === '') {
			return false;
		}

		$changes = ['phase' => $target['phase']];
		$this->patchObjectAsArray(objectService: $store, register: $target['register'], schema: $target['schema'], id: $id, changes: $changes);

		return true;
	}//end copyPhase()

	/**
	 * The id of the stored status type, or '' when it is not held or already names a phase.
	 *
	 * @param object                                                         $store  The OpenRegister object service.
	 * @param array{register: string, schema: string, slug: string, phase: mixed} $target The register, schema, shipped slug and shipped phase.
	 *
	 * @return string The row id, or ''.
	 */
	private function phaselessRowId(object $store, array $target): string {
		$row = ($this->findObjectAsArray(objectService: $store, register: $target['register'], schema: $target['schema'], id: $target['slug']) ?? []);
		if (empty($row['phase']) === false) {
			return '';
		}

		return (string)($row['id'] ?? '');
	}//end phaselessRowId()
}//end class
