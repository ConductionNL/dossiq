<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * The gate in front of every endpoint that answers a figure about every case.
 *
 * Such an endpoint answers aggregates over cases the caller was never
 * granted, so OpenRegister's per-object refusal never gets a chance to speak.
 * Each one asks this gate first: no session, or a user outside the reporting
 * audience, is refused before anything is read.
 */
trait ReportingAudienceGuard {
	/**
	 * Refuse a caller who may not read a figure about every case.
	 *
	 * @param IUserSession      $userSession The session.
	 * @param ReportingAudienceInterface $audience    Who may read a figure about every case.
	 *
	 * @return JSONResponse|null The refusal, or null to proceed.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function refuseOutsideReportingAudience(IUserSession $userSession, ReportingAudienceInterface $audience): ?JSONResponse {
		$user = $userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_FORBIDDEN);
		}

		if ($audience->isInAudience(user: $user) === false) {
			return new JSONResponse(['message' => ReportingAudienceInterface::REFUSAL], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseOutsideReportingAudience()

	/**
	 * Refuse a caller who may not read the two Procesanalyse reports.
	 *
	 * @param IUserSession               $userSession The session.
	 * @param ReportingAudienceInterface $audience    Who may read the Procesanalyse reports.
	 *
	 * @return JSONResponse|null The refusal, or null to proceed.
	 *
	 * @spec openspec/specs/process-mining-bottlenecks/spec.md#requirement-report-endpoint-authorization
	 */
	private function refuseOutsideProcessAnalysisAudience(IUserSession $userSession, ReportingAudienceInterface $audience): ?JSONResponse {
		$user = $userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_FORBIDDEN);
		}

		if ($audience->isInProcessAnalysisAudience(user: $user) === false) {
			return new JSONResponse(['message' => ReportingAudienceInterface::PROCESS_ANALYSIS_REFUSAL], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseOutsideProcessAnalysisAudience()
}
