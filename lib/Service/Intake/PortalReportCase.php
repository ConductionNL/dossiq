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
		$at = $this->contextFor(report: $report);
		if ($at === null) {
			return '';
		}

		$existing = $this->existingCase(objectService: $at['objects'], register: $at['register'], reportId: $at['reportId']);
		if ($existing !== '') {
			return $existing;
		}

		return $this->writeCase(at: $at, report: $report);
	}//end open()

	/**
	 * Where and for which case type a report's case is opened, or null when it cannot or may not be.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return array{reportId: string, caseTypeId: string, objects: object, register: string, caseType: array<string, mixed>}|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	private function contextFor(array $report): ?array {
		$at = $this->fieldsOf(report: $report);
		if ($at === null) {
			return null;
		}

		$caseType = $this->acceptedCaseType(at: $at);
		if ($caseType === null) {
			return null;
		}

		$at['caseType'] = $caseType;

		return $at;
	}//end contextFor()

	/**
	 * The report's id and case type with the object service and register, or null when any is missing.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return array{reportId: string, caseTypeId: string, objects: object, register: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	private function fieldsOf(array $report): ?array {
		$reportId   = trim((string)($report['id'] ?? ''));
		$caseTypeId = trim((string)($report['caseType'] ?? ''));
		$objects    = $this->settingsService->getObjectService();
		$register   = $this->settingsService->getConfigValue('register');
		if ($objects === null || in_array('', [$reportId, $caseTypeId, $register], true) === true) {
			return null;
		}

		return ['reportId' => $reportId, 'caseTypeId' => $caseTypeId, 'objects' => $objects, 'register' => $register];
	}//end fieldsOf()

	/**
	 * The report's current case type when it declares that it takes reports; null (and a warning) otherwise.
	 *
	 * @param array{reportId: string, caseTypeId: string, objects: object, register: string} $at Where the case goes.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	private function acceptedCaseType(array $at): ?array {
		$caseType = $this->cases->currentCaseType(objectService: $at['objects'], register: $at['register'], caseTypeId: $at['caseTypeId']);
		if ($caseType === null || $this->declares(caseType: $caseType) === false) {
			$this->logger->warning(
				'PortalReportCase: the report names a case type that takes no reports, so no case was opened',
				['report' => $at['reportId'], 'caseType' => $at['caseTypeId']]
			);
			return null;
		}

		return $caseType;
	}//end acceptedCaseType()

	/**
	 * Write the report's case.
	 *
	 * @param array{objects: object, register: string, caseType: array<string, mixed>} $at     Where the case goes.
	 * @param array<string, mixed>                                                      $report The report.
	 *
	 * @return string The case uuid; '' when the write returned none.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	private function writeCase(array $at, array $report): string {
		$written = $this->cases->write(
			objectService: $at['objects'],
			register: $at['register'],
			case: $this->caseFor(report: $report, caseType: $at['caseType']),
			caseType: $at['caseType']
		);

		return (string)($written['id'] ?? '');
	}//end writeCase()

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
		$case = [
			'caseType' => (string)($caseType['id'] ?? ''),
			'title' => trim((string)($caseType['title'] ?? 'Melding')),
			self::REPORT_REF => trim((string)($report['id'] ?? '')),
		];

		$startDate = $this->startDateOf(received: (string)($report['receivedAt'] ?? ''));
		if ($startDate !== '') {
			$case['startDate'] = $startDate;
		}

		$handlerGroup = trim((string)($caseType[self::DECLARATION]['handlerGroup'] ?? ''));
		if ($handlerGroup !== '') {
			$case['assignedGroup'] = $handlerGroup;
		}

		return $case;
	}//end caseFor()

	/**
	 * The calendar date a report was received, or '' when it has none that reads.
	 *
	 * @param string $received The received timestamp.
	 *
	 * @return string Y-m-d, or ''.
	 */
	private function startDateOf(string $received): string {
		$date = date_create_immutable($received);
		if ($received === '' || $date === false) {
			return '';
		}

		return $date->format('Y-m-d');
	}//end startDateOf()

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

		return $this->caseIdFor(rows: $rows, reportId: $reportId);
	}//end existingCase()

	/**
	 * The id of the row that carries this report's reference, or ''.
	 *
	 * @param iterable<mixed> $rows     The rows found.
	 * @param string          $reportId The report.
	 *
	 * @return string
	 */
	private function caseIdFor(iterable $rows, string $reportId): string {
		foreach ($rows as $row) {
			if ((string)($row[self::REPORT_REF] ?? '') === $reportId) {
				return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			}
		}

		return '';
	}//end caseIdFor()
}//end class
