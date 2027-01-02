<?php

/**
 * Dossiq Public Status Controller.
 *
 *  - GET /api/public/status/{token}
 *
 * One read-only answer for a case's public status page, whatever kind of link
 * the citizen holds. An OpenRegister access link is tried first, then a case
 * token minted before access links existed. When the case behind the link was
 * merged into another case, the answer is the surviving case and `mergedFrom`
 * names the case the link pointed at. Every failure, whether the token is
 * unknown, revoked or expired, or the public group may not read the case,
 * gets the same 404.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\PublicStatusAnswer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The status of a case for the holder of any public link.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
class PublicStatusController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string             $appName The app name.
	 * @param IRequest           $request The HTTP request.
	 * @param PublicStatusAnswer $answers Answers a status request from a link or a case token.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PublicStatusAnswer $answers,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The status of the case this token names.
	 *
	 * Ten a minute per address keeps a real link comfortable and makes guessing
	 * the token space pointless.
	 *
	 * @param string $token The public link token.
	 *
	 * @return JSONResponse `{object, label, timeline, source}`, plus `mergedFrom` for a merged case, or a uniform 404.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 60)]
	public function show(string $token): JSONResponse {
		$answer = $this->answers->answer(token: $token);
		if ($answer === null) {
			return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($answer);
	}//end show()
}//end class
