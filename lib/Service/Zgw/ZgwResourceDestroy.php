<?php

/**
 * The delete of one stored object of a ZGW resource: the rule check, the delete and its notification.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Deletes one stored object of a ZGW resource over OpenRegister's object store.
 *
 * The business rules are asked first; a refusal is their validation error.
 * A rule check or delete that fails is the ZGW service's store failure answer
 * for `ZGW delete`. Once the object is gone the delete is announced through
 * the ZGW service, and a notification that fails does not fail the delete.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwResourceDestroy {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw           The ZGW service: the store failure answer and the delete notification.
	 * @param ZgwWriteRules       $rules         The business rules of a write.
	 * @param object              $objectService OpenRegister's ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwWriteRules $rules,
		private readonly object $objectService,
	) {
	}//end __construct()

	/**
	 * Validate and delete a stored object, then announce it.
	 *
	 * @param ResourceWrite $write The write on the stored object.
	 * @param RuleFlags     $flags The action and parent state flags.
	 *
	 * @return JSONResponse The 204, or the refusal
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function destroy(ResourceWrite $write, RuleFlags $flags): JSONResponse {
		$route = $write->route;
		try {
			$ruleResult = $this->rules->check(write: $write, flags: $flags);
			if ($ruleResult['valid'] === false) {
				return $this->rules->refusal(ruleResult: $ruleResult);
			}

			$this->objectService->deleteObject(new ObjectDeletion(uuid: $route->uuid));
		} catch (\Throwable $e) {
			return $this->zgw->errorAnswers()->storeFailure(error: $e, operation: 'ZGW delete', object: $route->objectLabel());
		}//end try

		// The object is gone. A notification that fails does not make the delete fail.
		$this->zgw->notifications()->deleted(request: $route->request, zgwApi: $route->api, resource: $route->resource, uuid: $route->uuid);

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end destroy()
}//end class
