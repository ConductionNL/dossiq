<?php

/**
 * Dossiq Case Type Reusable Steps Controller.
 *
 * The reusable steps a case type uses, for the Reusable steps card on the
 * Phases and tasks tab of the case type page, each with who else uses it.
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
 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\RefusesUnreadableCaseTypes;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReusableStepsInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the reusable steps of a case type.
 *
 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
 */
class CaseTypeReusableStepsController extends Controller {
	use RefusesUnreadableCaseTypes;

	/**
	 * Constructor.
	 *
	 * @param string                   $appName  The app name.
	 * @param IRequest                 $request  The request.
	 * @param CaseTypeReusableStepsInterface $steps The case type's reusable steps in words.
	 * @param ReadableObjectsInterface $readable Whether a caller is signed in and may read the requested object.
	 *
	 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypeReusableStepsInterface $steps,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The reusable steps of a case type.
	 *
	 * The case type is first read with the caller's own rights; one the caller
	 * may not read answers 404, the same as a missing one.
	 *
	 * @param string $id The case type id.
	 *
	 * @return JSONResponse The answer, 404 when the case type cannot be read, or
	 *                      503 when the register cannot be reached.
	 *
	 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$refusal = $this->caseTypeRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$steps = $this->steps->stepsFor(caseTypeId: $id);
		if ($steps === null) {
			return new JSONResponse(['error' => 'The reusable steps could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($steps);
	}//end index()
}//end class
