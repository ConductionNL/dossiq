<?php

/**
 * Dossiq stored case-type reader.
 *
 * Creating a case read the case type behind it more than once: the slug
 * resolver (for the statutory term) and the case plan projection (for the
 * handling model) each asked OpenRegister for the same object, unscoped, in
 * the same request. This class is the one read both share: the stored values
 * of a case type, read without RBAC or multitenancy (as the system when
 * nobody is signed in), and kept for the rest of the request.
 *
 * A miss is kept too, so an unreadable case type costs one lookup per request.
 * An error is not kept: it is thrown to the caller, which logs it its own way,
 * and the next call tries again.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUserSession;

/**
 * Reads a case type's stored values once per request.
 */
class StoredCaseTypeReader {

	use SearchesObjects;

	/**
	 * Case types read so far, keyed by uuid; null marks a case type that is not there.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $read = [];

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService Register/schema configuration and the ObjectService.
	 * @param IUserSession|null $userSession     Who is signed in; nobody means a background
	 *                                           run, which reads as the system.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * The stored case type, or null when it is not there or OpenRegister or a
	 * setting is missing.
	 *
	 * @param string $caseTypeId The caseType uuid.
	 *
	 * @return array<string, mixed>|null The case type's stored values.
	 *
	 * @throws \Throwable When OpenRegister fails the read; nothing is kept then.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function read(string $caseTypeId): array|null {
		if ($caseTypeId === '') {
			return null;
		}

		if (array_key_exists($caseTypeId, $this->read) === true) {
			return $this->read[$caseTypeId];
		}

		$source = $this->source();
		if ($source === null) {
			return null;
		}

		$this->read[$caseTypeId] = $this->fetched(source: $source, caseTypeId: $caseTypeId);

		return $this->read[$caseTypeId];
	}//end read()

	/**
	 * The object service, register and case type schema; null when OpenRegister or a setting is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function source(): array|null {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_type_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end source()

	/**
	 * One case type as stored, read as the system.
	 *
	 * @param array{0: object, 1: string, 2: string} $source     The object service, register and schema.
	 * @param string                                 $caseTypeId The caseType uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function fetched(array $source, string $caseTypeId): array|null {
		[$objectService, $register, $schema] = $source;

		return $this->asSystemWithoutUser(
			objectService: $objectService,
			userSession: $this->userSession,
			operation: fn (): ?array => $this->findStoredObjectAsArrayUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseTypeId,
			),
		);
	}//end fetched()

	/**
	 * Drop what was read for one case type, so the next read asks OpenRegister again.
	 *
	 * @param string $caseTypeId The caseType uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function forget(string $caseTypeId): void {
		unset($this->read[$caseTypeId]);
	}//end forget()

}//end class
