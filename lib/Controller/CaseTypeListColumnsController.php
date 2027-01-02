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

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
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
	 * @param CaseTypeListColumns       $columns   Writes the case type's list columns.
	 * @param CaseTypeResolverInterface $caseTypes The case type's fields, parents and shared ones included.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTypeListColumns $columns,
		private readonly CaseTypeResolverInterface $caseTypes,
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
	 * Showing a name that is no field of the case type (its own, shared or
	 * inherited), no shared column and no column it already has is refused
	 * with 422, so the list never gets a column nothing fills. Hiding is
	 * always allowed, so a stale column can be taken off.
	 *
	 * @param string $id   The case type id.
	 * @param string $name The field's name.
	 *
	 * @return JSONResponse The case type, or why it was not written.
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function update(string $id, string $name): JSONResponse {
		$shown = $this->request->getParam(key: 'shown') === true;
		if ($shown === true && $this->isUnknownField(caseTypeId: $id, name: $name) === true) {
			return new JSONResponse(
				['error' => sprintf('%s is not a field of this case type', $name)],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$caseType = $this->columns->setShown(caseTypeId: $id, name: $name, shown: $shown);
		if ($caseType === null) {
			return new JSONResponse(['error' => 'The case type could not be read or saved'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($caseType);
	}//end update()

	/**
	 * Whether the name is no field the case type's list can show. An
	 * unreadable case type answers false, so the write answers its own 404.
	 *
	 * @param string $caseTypeId The case type id.
	 * @param string $name       The name to show.
	 *
	 * @return boolean True when nothing on the case type answers to the name.
	 */
	private function isUnknownField(string $caseTypeId, string $name): bool {
		$blueprint = $this->caseTypes->blueprintFor(caseTypeId: $caseTypeId);
		$caseType  = ($blueprint['caseType'] ?? []);
		if (is_array($caseType) === false || $caseType === []) {
			return false;
		}

		$known = array_merge(
			CaseTypeListColumns::SHARED_COLUMNS,
			$this->definedFieldNames(blueprint: $blueprint),
			$this->indexedColumnKeys(caseType: $caseType)
		);

		return in_array($name, $known, true) === false;
	}//end isUnknownField()

	/**
	 * The names of the fields the case type's blueprint defines.
	 *
	 * @param array<string, mixed> $blueprint The case type's blueprint.
	 *
	 * @return array<int, string> The field names.
	 */
	private function definedFieldNames(array $blueprint): array {
		$names = [];
		foreach ((array)($blueprint['propertyDefinitions'] ?? []) as $field) {
			if (is_array($field) === true && is_string($field['name'] ?? null) === true) {
				$names[] = $field['name'];
			}
		}

		return $names;
	}//end definedFieldNames()

	/**
	 * The keys of the columns the case type's own list index declares.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array<int, string> The column keys.
	 */
	private function indexedColumnKeys(array $caseType): array {
		$keys = [];
		foreach ((array)($caseType['x-index']['columns'] ?? []) as $column) {
			if (is_array($column) === true) {
				$column = ($column['key'] ?? null);
			}

			if (is_string($column) === true) {
				$keys[] = $column;
			}
		}

		return $keys;
	}//end indexedColumnKeys()
}//end class
