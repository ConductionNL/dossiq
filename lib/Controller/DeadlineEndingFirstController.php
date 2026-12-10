<?php

/**
 * Dossiq DeadlineEndingFirstController.
 *
 * The running statutory terms that end first (board DqDeadlines, "Verloopt
 * het eerst").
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
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/termijn-reporting/spec.md#requirement-the-term-dashboard-lists-the-terms-that-end-first
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ReportingAudienceGuard;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCA\Dossiq\Kernel\Contracts\TermsEndingFirstInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The terms that end first, behind the reporting audience gate.
 *
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/termijn-reporting/spec.md#requirement-the-term-dashboard-lists-the-terms-that-end-first
 */
class DeadlineEndingFirstController extends Controller {
	use ReportingAudienceGuard;

	/**
	 * Constructor.
	 *
	 * @param string            $appName     App id.
	 * @param IRequest          $request     Request.
	 * @param IUserSession      $userSession User session.
	 * @param LoggerInterface   $logger      Logger.
	 * @param ReportingAudienceInterface $audience    Who may read a figure about every case.
	 * @param TermsEndingFirstInterface  $terms       The running terms that end first.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ReportingAudienceInterface $audience,
		private readonly TermsEndingFirstInterface $terms,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * GET /api/deadlines/ending-first?limit=n: the running statutory terms,
	 * soonest end first, for a caller in the reporting audience.
	 *
	 * The limit is read as text: an int parameter named `limit` passes the
	 * framework's own 1..500 range check first, which answered limit=0, 1000
	 * or a word with a 500 error page before this method ran. The list clamps
	 * a number to 1..25; anything that is not a number gives the default.
	 *
	 * @param string $limit How many terms (default 5, at most 25).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/termijn-reporting/spec.md#requirement-the-term-dashboard-lists-the-terms-that-end-first
	 */
	#[NoAdminRequired]
	public function index(string $limit = ''): JSONResponse {
		$denied = $this->refuseOutsideReportingAudience(userSession: $this->userSession, audience: $this->audience);
		if ($denied !== null) {
			return $denied;
		}

		try {
			return new JSONResponse($this->terms->list(limit: self::limitOf(limit: $limit)));
		} catch (Throwable $e) {
			$this->logger->error('Terms ending first could not be read', ['error' => $e->getMessage()]);

			return new JSONResponse(['message' => 'Internal error'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()

	/**
	 * The number of terms asked for: the number written, or the default when none or no number is.
	 *
	 * @param string $limit The limit as sent.
	 *
	 * @return int The limit to hand to the list, which clamps it to 1..25.
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/termijn-reporting/spec.md#requirement-the-term-dashboard-lists-the-terms-that-end-first
	 */
	private static function limitOf(string $limit): int {
		$limit = trim($limit);
		if ($limit === '' || ctype_digit($limit) === false) {
			return TermsEndingFirstInterface::DEFAULT_LIMIT;
		}

		return (int)$limit;
	}//end limitOf()
}//end class
