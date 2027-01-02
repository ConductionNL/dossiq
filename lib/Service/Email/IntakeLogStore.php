<?php

/**
 * Dossiq Intake Log store
 *
 * Where the intake log's entries are stored in OpenRegister, and the reads and
 * writes of them there.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;

/**
 * Reads and writes the intake log's entries where the configuration stores them.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
class IntakeLogStore {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The app's OpenRegister configuration.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * Where entries are stored, or null when the log is not provisioned.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null The store, register and schema.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function target(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue(IntakeLog::SCHEMA_KEY);
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end target()

	/**
	 * Read one entry of the log.
	 *
	 * @param array<string, mixed> $target  Where the log is stored.
	 * @param string               $entryId The entry id.
	 *
	 * @return array<string, mixed>|null The entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function findIn(array $target, string $entryId): ?array {
		return $this->findObjectAsArray(
			objectService: $target['objectService'],
			register: $target['register'],
			schema: $target['schema'],
			id: $entryId
		);
	}//end findIn()

	/**
	 * Search the log.
	 *
	 * @param array<string, mixed> $target  Where the log is stored.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function searchIn(array $target, array $filters): array {
		return $this->searchObjectsAsArrays(
			objectService: $target['objectService'],
			register: $target['register'],
			schema: $target['schema'],
			filters: $filters
		);
	}//end searchIn()

	/**
	 * Patch one entry of the log.
	 *
	 * @param array<string, mixed> $target  Where the log is stored.
	 * @param array<string, mixed> $patch  The `entryId` and the `changes`, the fields to change.
	 *
	 * @return array<string, mixed>|null The patched entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function patchIn(array $target, array $patch): ?array {
		return $this->patchObjectAsArray(
			objectService: $target['objectService'],
			register: $target['register'],
			schema: $target['schema'],
			id: $patch['entryId'],
			changes: $patch['changes']
		);
	}//end patchIn()

	/**
	 * Save one entry into the log.
	 *
	 * @param array<string, mixed> $write Where the log is stored, and the entry under `object`.
	 *
	 * @return array<string, mixed>|null The stored entry.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function saveIn(array $write): ?array {
		return $this->saveObjectAsArray(
			objectService: $write['objectService'],
			write: new ObjectWrite(register: $write['register'], schema: $write['schema'], object: $write['object'])
		);
	}//end saveIn()
}//end class
