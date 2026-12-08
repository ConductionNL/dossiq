<?php

/**
 * Dossiq RetentionReport.
 *
 * Reads the closed cases with an archive action date, as the reader, and hands
 * them to RetentionFigures for the retention report behind the Archiving card
 * on the reports page (dossiq#5279).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Archival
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
 * @spec openspec/changes/retention-report/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Archival;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\RetentionReportInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Override;

/**
 * The retention report.
 *
 * @spec openspec/changes/retention-report/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */
class RetentionReport implements RetentionReportInterface {
	use SearchesObjects;

	/**
	 * At most this many closed cases are read.
	 */
	private const LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param SettingsService  $settingsService The app settings, for the object service and the case schema.
	 * @param RetentionFigures $figures         Counts the cases.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly RetentionFigures $figures = new RetentionFigures(),
	) {
	}//end __construct()

	/**
	 * The retention report for one year.
	 *
	 * @param int               $year  The year.
	 * @param DateTimeImmutable $today Today.
	 *
	 * @return array<string, mixed> `year`, `toDestroy`, `toTransfer`, `overdue`, `byYear` and `cases`.
	 *
	 * @spec openspec/changes/retention-report/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
	 */
	#[Override]
	public function forYear(int $year, DateTimeImmutable $today): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$caseSchema = (string)$this->settingsService->getConfigValue('case_schema');
		$cases = [];
		if ($objectService !== null && $register !== '' && $caseSchema !== '') {
			$cases = $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $caseSchema,
				filters: ['isFinalStatus' => true, '_limit' => self::LIMIT]
			);
		}

		return $this->figures->compute(cases: $cases, year: $year, today: $today->format('Y-m-d'));
	}//end forYear()
}//end class
