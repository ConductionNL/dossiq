<?php

/**
 * Dossiq portal report reveal recorder.
 *
 * Portaliq tells, through `PortalReportRevealedEvent`, that a custodian
 * allowed the reveal of who made a report filed without an account. This
 * writes that fact on the report's case, for the case type's custodian group
 * alone: who asked, why, which fields were shown and when. Never the values,
 * which the event does not carry either. The Whistleblowers Protection Act
 * keeps the reporter's identity from the handlers; even that a reveal
 * happened belongs to the custodians.
 *
 * A case type that names no custodian group has nobody who may read the
 * entry, so none is written. An OpenRegister that cannot keep an entry for
 * named groups gets none at all ({@see \OCA\Dossiq\Service\Timeline\CaseTimeline}).
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * Writes a reveal on the report's case for the custodian group.
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportRevealRecorder {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Reaches the register and the object service.
	 * @param CaseTimelineInterface    $timeline        Writes the entry.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTimelineInterface $timeline,
	) {
	}//end __construct()

	/**
	 * Record one reveal; answers the entry id, or '' when none was written.
	 *
	 * @param PortalReportReveal $reveal The reveal as portaliq told it.
	 *
	 * @return string The entry uuid, or ''.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function record(PortalReportReveal $reveal): string {
		$target = $this->revealTarget(reportId: $reveal->reportId);
		if (($target['caseId'] ?? '') === '' || ($target['custodianGroup'] ?? '') === '') {
			return '';
		}

		return $this->timeline->record(
			caseId: $target['caseId'],
			kind: TimelineKindsInterface::REPORTER_REVEALED,
			message: $reveal->message(),
			options: [
				'fields' => $reveal->fields(),
				'visibility' => CaseTimelineInterface::INTERNAL,
				'relatedCaseIds' => [],
				'audienceGroups' => [$target['custodianGroup']],
			],
		);
	}//end record()

	/**
	 * The report's case and its custodian group, read as the system; empty when
	 * there is no report, no OpenRegister or no register.
	 *
	 * @param string $reportId The report.
	 *
	 * @return array{caseId?: string, custodianGroup?: string} Where the entry goes.
	 */
	private function revealTarget(string $reportId): array {
		$objects  = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		if ($reportId === '' || $objects === null || $register === '') {
			return [];
		}

		// The handler who asked may not read the case type's declaration, and the custodian
		// need not be a handler; the read only finds where the entry goes.
		return (array)$this->runAsSystemIfAvailable(
			objectService: $objects,
			operation: fn (): array => $this->caseAndCustodians(objects: $objects, register: $register, reportId: $reportId)
		);
	}//end revealTarget()

	/**
	 * The report's case and its case type's custodian group.
	 *
	 * @param object $objects  The OpenRegister ObjectService.
	 * @param string $register The dossiq register.
	 * @param string $reportId The report.
	 *
	 * @return array{caseId?: string, custodianGroup?: string} Empty when the report opened no case.
	 */
	private function caseAndCustodians(object $objects, string $register, string $reportId): array {
		$cases = $this->searchObjectsAsArraysUnscoped(
			objectService: $objects,
			register: $register,
			schema: (string)$this->settingsService->getConfigValue('case_schema'),
			filters: [PortalReportCase::REPORT_REF => $reportId, '_limit' => 1]
		);
		$case  = ($cases[0] ?? []);
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ((string)($case[PortalReportCase::REPORT_REF] ?? '') !== $reportId || $caseTypeId === '') {
			return [];
		}

		$caseType = ($this->findObjectAsArrayUnscoped(
			objectService: $objects,
			register: $register,
			schema: (string)$this->settingsService->getConfigValue('case_type_schema'),
			id: $caseTypeId
		) ?? []);

		return [
			'caseId' => (string)($case['id'] ?? ($case['@self']['id'] ?? '')),
			'custodianGroup' => trim((string)($caseType[PortalReportCase::DECLARATION]['custodianGroup'] ?? '')),
		];
	}//end caseAndCustodians()
}//end class
