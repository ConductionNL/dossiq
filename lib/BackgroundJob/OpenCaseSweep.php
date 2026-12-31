<?php

/**
 * The open cases a background sweep walks, and where they live.
 *
 * The silence sweep and the payment projection both read the open, non-draft
 * cases of the configured register, capped per run, and the projection
 * writes back into the same place. Where that is, and the read itself, are
 * worked out here once.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/case-status-machinery/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * The configured case register, read and patched by a sweep.
 *
 * Built by the sweeping jobs with `(new OpenCaseSweep())->ofSettings()`; it carries no
 * state beyond where the cases live.
 *
 * @spec openspec/specs/case-status-machinery/spec.md
 */
final class OpenCaseSweep {

	use SearchesObjects;

	/**
	 * The OpenRegister object service.
	 *
	 * @var object
	 */
	public object $objectService;

	/**
	 * The configured register.
	 *
	 * @var string
	 */
	public string $register = '';

	/**
	 * The configured case schema.
	 *
	 * @var string
	 */
	public string $schema = '';

	/**
	 * The sweep over the configured case register, or null without an object service, a register or a case schema.
	 *
	 * @param SettingsServiceInterface $settingsService Bridge to OpenRegister plus config.
	 *
	 * @return self|null
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function ofSettings(SettingsServiceInterface $settingsService): ?self {
		$objectService = $settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$sweep = new self();
		$sweep->objectService = $objectService;
		$sweep->register = $settingsService->getConfigValue('register');
		$sweep->schema = $settingsService->getConfigValue('case_schema');
		if ($sweep->register === '' || $sweep->schema === '') {
			return null;
		}

		return $sweep;
	}//end ofSettings()

	/**
	 * The open, non-draft cases, at most `$limit` of them.
	 *
	 * @param int $limit How many cases one sweep looks at.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function openCases(int $limit): array {
		return $this->openCasesMatching(filters: ['_limit' => $limit]);
	}//end openCases()

	/**
	 * The open, non-draft cases that also match `$filters`.
	 *
	 * @param array<string, mixed> $filters Further filters, such as one `caseType`, `_limit` and `_offset`.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function openCasesMatching(array $filters): array {
		return $this->searchObjectsAsArrays(
			objectService: $this->objectService,
			register: $this->register,
			schema: $this->schema,
			filters: array_merge(['isFinalStatus' => 0, 'isDraft' => 0], $filters),
		);
	}//end openCasesMatching()

	/**
	 * The case types, at most `$limit` of them; empty when no case type schema is given.
	 *
	 * Case types are configuration, a few dozen on any instance, so one bounded
	 * read answers which of them opted in to something.
	 *
	 * @param string $caseTypeSchema The configured case type schema.
	 * @param int    $limit          How many case types one read returns.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function caseTypes(string $caseTypeSchema, int $limit): array {
		if ($caseTypeSchema === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(
			objectService: $this->objectService,
			register: $this->register,
			schema: $caseTypeSchema,
			filters: ['_limit' => $limit],
		);
	}//end caseTypes()

	/**
	 * Patch one case inside a system operation when the store offers one.
	 *
	 * @param string               $caseId  The case.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function patchAsSystem(string $caseId, array $changes): void {
		$this->runAsSystemIfAvailable(
			objectService: $this->objectService,
			operation: fn () => $this->patchObjectAsArray(
				objectService: $this->objectService,
				register: $this->register,
				schema: $this->schema,
				id: $caseId,
				changes: $changes,
			),
		);
	}//end patchAsSystem()
}//end class
