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
			if ($this->fill(store: $store, where: $where, slug: $slug, phase: $phase) === true) {
				$filled++;
			}
		}

		$output->info("Copied the phase onto {$filled} stored status type(s).");
	}//end run()

	/**
	 * Give one stored status type the shipped phase, when it is held and names none.
	 *
	 * @param object                                 $store The OpenRegister object service.
	 * @param array{register: string, schema: string} $where The register and the status type schema.
	 * @param string                                 $slug  The shipped slug.
	 * @param mixed                                  $phase The shipped phase.
	 *
	 * @return bool Whether the row was written.
	 */
	private function fill(object $store, array $where, string $slug, mixed $phase): bool {
		try {
			return (bool)$this->runAsSystemIfAvailable(
				objectService: $store,
				operation: function () use ($store, $where, $slug, $phase): bool {
					$row = (
						$this->findObjectAsArray(objectService: $store, register: $where['register'], schema: $where['schema'], id: $slug) ?? []
					);
					if ((string)($row['id'] ?? '') === '' || empty($row['phase']) === false) {
						return false;
					}

					$this->patchObjectAsArray(
						objectService: $store,
						register: $where['register'],
						schema: $where['schema'],
						id: (string)$row['id'],
						changes: ['phase' => $phase]
					);
					return true;
				}
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CopyShippedStatusPhases: a status type kept its row without a phase',
				['statusType' => $slug, 'error' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end fill()
}//end class
