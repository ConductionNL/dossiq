<?php

/**
 * Dossiq portal report case.
 *
 * A report filed without an account on a portal becomes a case of the case
 * type that declares it. The case holds the report reference only: no
 * requester, no portal subject and no party, because who made the report
 * stays with the portal, apart from the report and apart from the case.
 * Only a case type that carries `portalReportDeclaration` takes a report; a
 * report naming any other case type opens nothing, so a portal cannot turn a
 * report into a case of a type that never agreed to receive one.
 *
 * Runs as the system: a report arrives without a Nextcloud user. A report
 * that already has its case opens no second one.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Opens the case for one report filed without an account.
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportCase {

	use SearchesObjects;

	/**
	 * The case type property that says a case type receives such reports.
	 * The same key portaliq reads (`ReportTermsService::DECLARATION`).
	 *
	 * @var string
	 */
	public const DECLARATION = 'portalReportDeclaration';

	/**
	 * The case property holding the report reference.
	 *
	 * @var string
	 */
	public const REPORT_REF = 'portalReportRef';

	/**
	 * Writes and reads cases as the system.
	 *
	 * @var SystemCaseStore
	 */
	private readonly SystemCaseStore $cases;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register and the case schema.
	 * @param LoggerInterface          $logger          Where a refusal or a failure is told.
	 * @param SystemCaseStore|null     $cases           Writes the case; a fresh one when null.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		?SystemCaseStore $cases = null,
	) {
		$this->cases = ($cases ?? new SystemCaseStore(settingsService: $settingsService, logger: $logger));
	}//end __construct()

	/**
	 * Open the case for a report, when its case type declares that it takes reports.
	 *
	 * @param array<string, mixed> $report The report as the portal stored it: its `id`,
	 *                                     `caseType`, `subject` and `receivedAt`.
	 *
	 * @return string The case uuid; '' when no case was opened.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function open(array $report): string {
		$reportId   = trim((string)($report['id'] ?? ''));
		$caseTypeId = trim((string)($report['caseType'] ?? ''));
		$objects    = $this->settingsService->getObjectService();
		$register   = $this->settingsService->getConfigValue('register');
		if ($reportId === '' || $caseTypeId === '' || $objects === null || $register === '') {
			return '';
		}

		$caseType = $this->cases->currentCaseType(objectService: $objects, register: $register, caseTypeId: $caseTypeId);
		if ($caseType === null || $this->declares(caseType: $caseType) === false) {
			$this->logger->warning(
				'PortalReportCase: the report names a case type that takes no reports, so no case was opened',
				['report' => $reportId, 'caseType' => $caseTypeId]
			);
			return '';
		}

		$existing = $this->existingCase(objectService: $objects, register: $register, reportId: $reportId);
		if ($existing !== '') {
			return $existing;
		}

		$written = $this->cases->write(
			objectService: $objects,
			register: $register,
			case: $this->caseFor(report: $report, caseType: $caseType),
			caseType: $caseType
		);

		return (string)($written['id'] ?? '');
	}//end open()

	/**
	 * Whether a case type declares that it takes reports filed without an account.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return bool True when the declaration names a custodian group.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function declares(array $caseType): bool {
		$declaration = ($caseType[self::DECLARATION] ?? null);
		if (is_array($declaration) === false) {
			return false;
		}

		return trim((string)($declaration['custodianGroup'] ?? '')) !== '';
	}//end declares()

	/**
	 * The case for a report: its case type, a title that says nothing about the
	 * reporter, the day it was received and the report reference. Nothing else:
	 * no requester, no portal subject, no party, no answer from the form.
	 *
	 * @param array<string, mixed> $report   The report.
	 * @param array<string, mixed> $caseType The case type, with its `id`.
	 *
	 * @return array<string, mixed> The case to write.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function caseFor(array $report, array $caseType): array {
		$received = (string)($report['receivedAt'] ?? '');
		$date     = date_create_immutable($received);
		$case     = [
			'caseType' => (string)($caseType['id'] ?? ''),
			'title' => trim((string)($caseType['title'] ?? 'Melding')),
			self::REPORT_REF => trim((string)($report['id'] ?? '')),
		];

		if ($received !== '' && $date !== false) {
			$case['startDate'] = $date->format('Y-m-d');
		}

		$handlerGroup = trim((string)($caseType[self::DECLARATION]['handlerGroup'] ?? ''));
		if ($handlerGroup !== '') {
			$case['assignedGroup'] = $handlerGroup;
		}

		return $case;
	}//end caseFor()

	/**
	 * The case already opened for this report, or ''.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $register      The dossiq register.
	 * @param string $reportId      The report.
	 *
	 * @return string The case uuid, or ''.
	 */
	private function existingCase(object $objectService, string $register, string $reportId): string {
		try {
			$rows = $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $this->settingsService->getConfigValue('case_schema'),
				filters: [self::REPORT_REF => $reportId, '_limit' => 1]
			);
		} catch (Throwable $e) {
			$this->logger->warning('PortalReportCase: could not check for an existing case', ['report' => $reportId, 'error' => $e->getMessage()]);
			return '';
		}

		foreach ($rows as $row) {
			if ((string)($row[self::REPORT_REF] ?? '') === $reportId) {
				return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			}
		}

		return '';
	}//end existingCase()
}//end class
