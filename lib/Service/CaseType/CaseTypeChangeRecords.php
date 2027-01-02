<?php

/**
 * Dossiq case type change records
 *
 * Reads and writes one case for a change of its case type: the case is read,
 * its workflow template follows the new case type, and the write moves the
 * status off the edges when it changes (CaseRecordAccess::writeMovingStatus).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CaseRecordAccess;

/**
 * One case read, re-templated and written for a change of its case type.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
final class CaseTypeChangeRecords {

	/**
	 * Re-pins the case's workflow template to the new case type.
	 *
	 * @var WorkflowTemplateBinding
	 */
	private readonly WorkflowTemplateBinding $templates;

	/**
	 * Constructor.
	 *
	 * @param SettingsService                     $settingsService Register/schema configuration and the object service.
	 * @param CaseTypeStore                       $store           The app's one case type reader.
	 * @param OpenRegisterCaseMovesInterface|null $moves           Moves the status off the case's edges.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeStore $store,
		private readonly ?OpenRegisterCaseMovesInterface $moves = null,
	) {
		$this->templates = new WorkflowTemplateBinding(store: $store);
	}//end __construct()

	/**
	 * Read the case, or refuse naming what was not done.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $done   What the change does to the case, e.g. "rebound".
	 *
	 * @return array<string, mixed> The case row.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function read(string $caseId, string $done): array {
		return $this->access(done: $done)->read(caseId: $caseId);
	}//end read()

	/**
	 * The case with its workflow template bound to the new case type.
	 *
	 * @param array<string, mixed> $case             The case.
	 * @param string               $targetCaseTypeId The new case type.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function bindTemplate(array $case, string $targetCaseTypeId): array {
		return $this->templates->bind(case: $case, targetCaseTypeId: $targetCaseTypeId);
	}//end bindTemplate()

	/**
	 * Write the case, moving its status off the edges when it changes.
	 *
	 * @param string                                                                              $caseId The case uuid.
	 * @param array{case: array<string, mixed>, fromStatus: string, done: string, rule: string} $change `case` the case, carrying its new
	 *                                                                                              status; `fromStatus` the status the case has now;
	 *                                                                                              `done` what the change does to the case; `rule` the
	 *                                                                                              refusal rule when the write fails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function write(string $caseId, array $change): void {
		$this->access(done: $change['done'])->writeMovingStatus(
			caseId: $caseId,
			case: $change['case'],
			rule: $change['rule'],
			fromStatus: $change['fromStatus']
		);
	}//end write()

	/**
	 * The record access for one change.
	 *
	 * @param string $done What the change does to the case.
	 *
	 * @return CaseRecordAccess The access.
	 */
	private function access(string $done): CaseRecordAccess {
		return new CaseRecordAccess(settingsService: $this->settingsService, store: $this->store, done: $done, moves: $this->moves);
	}//end access()
}//end class
