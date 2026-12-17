<?php

/**
 * Dossiq Case Type Rights Controller.
 *
 * A case type's rights per role, for the Rights card on the Overview of the
 * case type page. Its own controller because CaseTypeController is at the
 * collaborator count phpmd allows.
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
 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\RefusesUnreadableCaseTypes;
use OCA\Dossiq\Kernel\Contracts\CaseTypeRightsByRoleInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers a case type's rights per role.
 *
 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
 */
class CaseTypeRightsController extends Controller {

	use RefusesUnreadableCaseTypes;

	/**
	 * Constructor.
	 *
	 * @param string               $appName The app name.
	 * @param IRequest             $request The request.
	 * @param CaseTypeRightsByRoleInterface $rights  Reads the rights matrix per role.
	 * @param ReadableObjectsInterface      $readable Tells whether the caller may read a case type.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypeRightsByRoleInterface $rights,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The rights of a case type, one row per role.
	 *
	 * `#[NoAdminRequired]`: this READS a case type, which ordinary users do on
	 * the case page, so it answers only a caller who may read that case type
	 * (the guard its terms and rules reads share). Nothing is written.
	 *
	 * @param string $id The case type id.
	 *
	 * @return JSONResponse `{ rows }`, or 404 when the case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$refusal = $this->caseTypeRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$rows = $this->rights->rowsFor(caseTypeId: $id);
		if ($rows === null) {
			return new JSONResponse(['error' => 'Case type not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['rows' => $rows]);
	}//end index()
}//end class
