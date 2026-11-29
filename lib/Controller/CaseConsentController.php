<?php

/**
 * Case consent controller.
 *
 * `POST /api/cases/{caseId}/consents/{consentId}/withdraw`: the "Withdraw"
 * row action of the case's Consents card (board DqSociaalDomein, "Intrekken").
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
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Withdraws a consent recorded on a case.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */
class CaseConsentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string            $appName     The app name.
	 * @param IRequest          $request     The request.
	 * @param ConsentWithdrawal $withdrawal  Ends a consent today.
	 * @param IUserSession      $userSession The session.
	 * @param LoggerInterface   $logger      The logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConsentWithdrawal $withdrawal,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Withdraw one consent of the case, as the signed-in user.
	 *
	 * @param string $caseId    The case.
	 * @param string $consentId The consent.
	 *
	 * @return JSONResponse 200 with the consent; 404 when the case holds no such consent for this user;
	 *                      409 when the consent cannot be withdrawn; 401 without a user.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
	 */
	#[NoAdminRequired]
	public function withdraw(string $caseId, string $consentId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->withdrawal->withdraw(caseId: $caseId, consentId: $consentId);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: a consent could not be withdrawn', ['caseId' => $caseId, 'exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The consent was not withdrawn.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return match ($result['outcome']) {
			ConsentWithdrawal::WITHDRAWN => new JSONResponse(['consent' => $result['consent']]),
			ConsentWithdrawal::NOT_WITHDRAWABLE => new JSONResponse(['error' => 'This consent cannot be withdrawn.'], Http::STATUS_CONFLICT),
			default => new JSONResponse(['error' => 'This case holds no such consent.'], Http::STATUS_NOT_FOUND),
		};
	}//end withdraw()
}//end class
