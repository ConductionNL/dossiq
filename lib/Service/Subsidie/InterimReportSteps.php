<?php

/**
 * Dossiq interim report steps.
 *
 * The interim report service as callers reach it: every report it records or
 * assesses also lands on the history of its case (REQ-SUB-CASE-01, "the
 * history SHALL show both steps"). TussenrapportageService stores the report;
 * InterimReportHistory writes the line. This class is what
 * TussenrapportageServiceInterface resolves to, so the grant routes and any
 * other caller get both without knowing about the history.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Subsidie
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Subsidie;

use OCA\Dossiq\Kernel\Contracts\TussenrapportageServiceInterface;
use Override;

/**
 * Records and assesses interim reports, and puts each step on the case's history.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */
class InterimReportSteps implements TussenrapportageServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param TussenrapportageService $reports Stores the reports.
	 * @param InterimReportHistory    $history Writes their steps on the case's history.
	 */
	public function __construct(
		private readonly TussenrapportageService $reports,
		private readonly InterimReportHistory $history,
	) {
	}//end __construct()

	/**
	 * Assess a report as the report service does, then put the assessment on the case's history.
	 *
	 * @param string      $reportId            The report id.
	 * @param string|null $beoordelingsoordeel Optional assessment narrative.
	 * @param float|null  $approvedAmount      Optional approved amount.
	 *
	 * @return array<string, mixed> The approved report record.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	 */
	#[Override]
	public function approveReport(string $reportId, ?string $beoordelingsoordeel = null, ?float $approvedAmount = null): array {
		$report = $this->reports->approveReport(
			reportId: $reportId,
			beoordelingsoordeel: $beoordelingsoordeel,
			approvedAmount: $approvedAmount
		);
		$this->history->assessed(report: ($report + ['id' => $reportId]));

		return $report;
	}//end approveReport()

	/**
	 * Record a report as the report service does, then put its arrival on the case's history.
	 *
	 * @param string               $uitvoeringId The execution id.
	 * @param array<string, mixed> $payload      The report properties.
	 *
	 * @return array<string, mixed> The created report record.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
	 */
	#[Override]
	public function createExpected(string $uitvoeringId, array $payload): array {
		$report = $this->reports->createExpected(uitvoeringId: $uitvoeringId, payload: $payload);
		$this->history->recorded(report: $report);

		return $report;
	}//end createExpected()
}//end class
