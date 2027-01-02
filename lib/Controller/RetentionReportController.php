<?php

/**
 * Dossiq retention report controller
 *
 * `GET /api/reports/retention?year=YYYY`: the retention report behind the
 * Archiving card on the reports page (dossiq#5279), for the reporting audience.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-is-for-the-reporting-audience
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use DateTimeImmutable;
use OCA\Dossiq\Controller\Support\ReportingAudienceGuard;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCA\Dossiq\Kernel\Contracts\RetentionReportInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * The retention report, behind the reporting audience gate.
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-is-for-the-reporting-audience
 */
class RetentionReportController extends Controller {
	use ReportingAudienceGuard;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request     The request.
	 * @param IUserSession               $userSession The reader.
	 * @param ReportingAudienceInterface $audience    Who may read a figure about every case.
	 * @param RetentionReportInterface   $report      The retention report.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ReportingAudienceInterface $audience,
		private readonly RetentionReportInterface $report,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The retention report for a year; the current year when none or an unreadable one is given.
	 *
	 * @param string $year The year, four digits.
	 *
	 * @return JSONResponse The report; 403 outside the reporting audience.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-is-for-the-reporting-audience
	 */
	#[NoAdminRequired]
	public function index(string $year = ''): JSONResponse {
		$denied = $this->ensureReportingAudience();
		if ($denied !== null) {
			return $denied;
		}

		$today = new DateTimeImmutable('today');
		$chosen = $this->chosenYear(year: $year, today: $today);

		try {
			return new JSONResponse($this->report->forYear(year: $chosen, today: $today));
		} catch (RuntimeException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end index()

	/**
	 * The year asked for, or the current year when it is not four digits.
	 *
	 * @param string            $year  The requested year.
	 * @param DateTimeImmutable $today Today.
	 *
	 * @return int The year.
	 */
	private function chosenYear(string $year, DateTimeImmutable $today): int {
		if (preg_match('/^\d{4}$/', $year) === 1) {
			return (int)$year;
		}

		return (int)$today->format('Y');
	}//end chosenYear()

	/**
	 * Refuse a caller outside the reporting audience.
	 *
	 * @return JSONResponse|null The refusal, or null to proceed.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-is-for-the-reporting-audience
	 */
	private function ensureReportingAudience(): ?JSONResponse {
		return $this->refuseOutsideReportingAudience(userSession: $this->userSession, audience: $this->audience);
	}//end ensureReportingAudience()
}//end class
