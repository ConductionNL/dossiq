<?php

/**
 * Dossiq Case Type Phase Cards Controller.
 *
 * Two cards of the Phases and tasks tab of the case type page: how a case of
 * the type is handled, and the reusable steps the type uses with who else uses
 * them. Its own controller because CaseTypeController is at the collaborator
 * count phpmd allows.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Controller\Support\RefusesUnreadableCaseTypes;
use OCA\Dossiq\Kernel\Contracts\CaseTypePhaseCardsInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the Handling and Reusable steps cards of a case type.
 *
 * Both read the case type with the caller's own rights first: one the caller
 * may not read answers 404, the same as a missing one.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypePhaseCardsController extends Controller {
	use RefusesUnreadableCaseTypes;

	/**
	 * The status of a case type that cannot be found.
	 */
	private const NOT_FOUND = 404;

	/**
	 * The status of steps the register cannot give.
	 */
	private const UNAVAILABLE = 503;

	/**
	 * Constructor.
	 *
	 * @param string                      $appName  The app name.
	 * @param IRequest                    $request  The request.
	 * @param CaseTypePhaseCardsInterface $cards    The handling block and the reusable steps of a case type.
	 * @param ReadableObjectsInterface    $readable Whether a caller is signed in and may read the requested object.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypePhaseCardsInterface $cards,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * How a case of this type is handled.
	 *
	 * @param string $id The case type id.
	 *
	 * @return JSONResponse The handling block, or 401/404/503 from the read guard,
	 *                      or 404 when the case type cannot be found.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[NoAdminRequired]
	public function handling(string $id): JSONResponse {
		return $this->guarded(
			id: $id,
			read: fn (): ?array => $this->cards->handlingFor(caseTypeId: $id),
			absent: new JSONResponse(['error' => 'Case type not found'], self::NOT_FOUND),
		);
	}//end handling()

	/**
	 * The reusable steps a case type uses.
	 *
	 * @param string $id The case type id.
	 *
	 * @return JSONResponse The steps, or 401/404/503 from the read guard, or 503
	 *                      when the register cannot be read.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[NoAdminRequired]
	public function reusableSteps(string $id): JSONResponse {
		return $this->guarded(
			id: $id,
			read: fn (): ?array => $this->cards->reusableStepsFor(caseTypeId: $id),
			absent: new JSONResponse(['error' => 'The reusable steps could not be read. Try again later.'], self::UNAVAILABLE),
		);
	}//end reusableSteps()

	/**
	 * The forms of other apps that open a case of this type.
	 *
	 * @param string $id The case type id.
	 *
	 * @return JSONResponse The forms, or 401/404/503 from the read guard, or 404
	 *                      when the case type cannot be found.
	 *
	 * @spec openspec/changes/case-type-bound-forms/specs/case-types/spec.md
	 */
	#[NoAdminRequired]
	public function boundForms(string $id): JSONResponse {
		return $this->guarded(
			id: $id,
			read: fn (): ?array => $this->cards->boundFormsFor(caseTypeId: $id),
			absent: new JSONResponse(['error' => 'Case type not found'], self::NOT_FOUND),
		);
	}//end boundForms()

	/**
	 * The read guard's refusal, else what `read` answers, else `absent`.
	 *
	 * @param string                    $id     The case type id.
	 * @param Closure(): (array|null)   $read   Reads the card's answer.
	 * @param JSONResponse              $absent The answer when `read` gives null.
	 *
	 * @return JSONResponse The answer.
	 */
	private function guarded(string $id, Closure $read, JSONResponse $absent): JSONResponse {
		$answer = ($this->caseTypeRefusal(id: $id) ?? $read());
		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		if ($answer === null) {
			return $absent;
		}

		return new JSONResponse($answer);
	}//end guarded()
}//end class
