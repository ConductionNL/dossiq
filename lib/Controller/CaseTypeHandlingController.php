<?php

/**
 * Dossiq Case Type Handling Controller.
 *
 * A case type's handling switches, for the Handling card on the Phases and tasks
 * tab of the case type page: the group a new case goes to, who it falls to,
 * the messages that go out by themselves and the intake screen. Read through
 * CaseTypeHandling, the one reader, so the card shows the legacy fallbacks an
 * un-migrated case type still answers with, not an empty block.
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
use OCA\Dossiq\Kernel\Contracts\CaseTypeHandlingInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers how a case of this type is handled.
 *
 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
 */
class CaseTypeHandlingController extends Controller {
	use RefusesUnreadableCaseTypes;

	/**
	 * Constructor.
	 *
	 * @param string                   $appName  The app name.
	 * @param IRequest                 $request  The request.
	 * @param CaseTypeResolverInterface $resolver The effective case type, the parent's fields where it is silent.
	 * @param CaseTypeHandlingInterface $handling The one reader of the handling switches.
	 * @param ReadableObjectsInterface $readable Whether a caller is signed in and may read the requested object.
	 *
	 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly CaseTypeHandlingInterface $handling,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * How a case of this type is handled.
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

		$caseType = $this->resolver->effectiveCaseType(caseTypeId: $id);
		if ($caseType === []) {
			return new JSONResponse(['error' => 'Case type not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($this->handling->block(caseType: $caseType));
	}//end index()
}//end class
