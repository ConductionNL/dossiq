<?php

/**
 * Dossiq termijn: the case row whose deadline follows its statutory term.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a case and writes the statutory deadline onto it, for {@see CaseDeadlineMirror}.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class MirroredCaseDeadline {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register and case schema config, and the object service.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The stored case, or null when it is not there. A failed read throws.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The case.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function stored(string $caseId): ?array {
		[$objectService, $register, $schema] = $this->caseStore();
		if ($objectService === null) {
			return null;
		}

		return $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			id: $caseId
		);
	}//end stored()

	/**
	 * Write the statutory end date onto the case.
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $deadline The `Y-m-d` date.
	 *
	 * @return bool True when the write went through.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function writeDeadline(string $caseId, string $deadline): bool {
		[$objectService, $register, $schema] = $this->caseStore();
		if ($objectService === null) {
			return false;
		}

		try {
			$this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseId,
				changes: [CaseDeadlineMirrorInterface::FIELD => $deadline]
			);
		} catch (Throwable $e) {
			// The term itself is saved, and it is the source. A case whose copy
			// lags is repaired on its next save by the listener and by the
			// repair step, so this is a warning rather than a failure of the
			// act a handler just took.
			$this->logger->warning(
				'Dossiq termijn: the case deadline could not follow its statutory term',
				['case' => $caseId, 'deadline' => $deadline, 'error' => $e->getMessage()]
			);

			return false;
		}

		return true;
	}//end writeDeadline()

	/**
	 * The object service, register and case schema, or a null service when unconfigured.
	 *
	 * @return array{0: object|null, 1: string, 2: string} The three.
	 */
	private function caseStore(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($register === '' || $schema === '') {
			$objectService = null;
		}

		return [$objectService, $register, $schema];
	}//end caseStore()
}//end class
