<?php

/**
 * Show or hide a field of a case type in its case list.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-the-velden-table-shows-inherited-fields-and-where-each-comes-from
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Service\CaseType\CaseTypeListColumns;
use OCA\Dossiq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The "In the list" switch of the case type Fields table (dossiq#6402).
 */
class CaseTypeListColumnsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string              $appName The app name.
	 * @param IRequest            $request The request.
	 * @param CaseTypeListColumns $columns Writes the case type's list columns.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypeListColumns $columns,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Show or hide one field of the case type as a column of its case list,
	 * and answer the case type as saved, which the Fields table takes over.
	 *
	 * Admin-only, as every other write to a case type's definition.
	 *
	 * The body is `{ "shown": true|false }`; anything but `true` hides it.
	 *
	 * @param string $id   The case type id.
	 * @param string $name The field's name.
	 *
	 * @return JSONResponse The case type, or why it was not written.
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function update(string $id, string $name): JSONResponse {
		$shown = $this->request->getParam(key: 'shown') === true;
		$caseType = $this->columns->setShown(caseTypeId: $id, name: $name, shown: $shown);
		if ($caseType === null) {
			return new JSONResponse(['error' => 'The case type could not be read or saved'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($caseType);
	}//end update()
}//end class
