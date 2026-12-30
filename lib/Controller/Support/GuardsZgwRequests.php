<?php

/**
 * Dossiq GuardsZgwRequests support trait.
 *
 * The JWT and scope checks every ZGW controller runs before it hands a
 * request to the shared ZGW service, and the audit-trail endpoints that are
 * the same on every register. The using class provides a `$zgwService`
 * property ({@see \OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface}), the
 * controller's `$request`, a `ZGW_API` constant naming its register and the
 * `scopeDeniedResponse()` of {@see \OCA\Dossiq\Controller\ZgwController}.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * JWT and scope guards plus the audit-trail endpoints shared by the ZGW controllers.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
trait GuardsZgwRequests {
	/**
	 * The refusal for a request without a valid ZGW JWT, else null.
	 *
	 * @return JSONResponse|null The refusal, or null when the token is valid.
	 */
	private function requireValidJwt(): ?JSONResponse {
		return $this->zgwService->callerAuth()->refusal($this->request);
	}//end requireValidJwt()

	/**
	 * The JWT refusal, else the refusal for a consumer without the scope, else null.
	 *
	 * The JWT is checked first and the scope only for a valid token, so a
	 * write is refused before anything is read or written.
	 *
	 * @param string $component The ZGW component that grants the scope (e.g. drc).
	 * @param string $scope     The scope the write needs (canonical format).
	 *
	 * @return JSONResponse|null The refusal, or null when the write may go ahead.
	 */
	private function scopedWriteRefusal(string $component, string $scope): ?JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		if ($this->zgwService->callerAuth()->hasScope($this->request, $component, $scope) === false) {
			return $this->scopeDeniedResponse(scope: $scope);
		}

		return null;
	}//end scopedWriteRefusal()

	/**
	 * The audit trail of a resource, behind the JWT check.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 *
	 * @return JSONResponse
	 */
	private function audittrailList(string $resource, string $uuid): JSONResponse {
		return $this->requireValidJwt() ?? $this->zgwService->auditTrail()->listAnswer($this->request, self::ZGW_API, $resource, $uuid);
	}//end audittrailList()

	/**
	 * One audit trail entry of a resource, behind the JWT check.
	 *
	 * @param string $resource  The ZGW resource name.
	 * @param string $uuid      The resource UUID.
	 * @param string $auditUuid The audit trail entry UUID.
	 *
	 * @return JSONResponse
	 */
	private function audittrailEntry(string $resource, string $uuid, string $auditUuid): JSONResponse {
		return $this->requireValidJwt() ?? $this->zgwService->auditTrail()->entryAnswer(
			$this->request,
			self::ZGW_API,
			$resource,
			$uuid,
			$auditUuid
		);
	}//end audittrailEntry()

	/**
	 * A 404 when the resource no longer exists in its source register, else null.
	 *
	 * Without an object service or a mapping there is nothing to look in, so
	 * the request goes ahead.
	 *
	 * @param object|null $objectService OpenRegister's object store, null without OpenRegister.
	 * @param string      $resource      The ZGW resource name.
	 * @param string      $uuid          The resource UUID.
	 * @param string      $detail        The detail text of the 404.
	 *
	 * @return JSONResponse|null The 404, or null when the resource exists or cannot be checked.
	 */
	private function missingResourceRefusal(?object $objectService, string $resource, string $uuid, string $detail): ?JSONResponse {
		if ($objectService === null) {
			return null;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return null;
		}

		try {
			$objectService->find(
				$uuid,
				new ObjectFindOptions(
					register: $mappingConfig['sourceRegister'],
					schema: $mappingConfig['sourceSchema']
				)
			);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['detail' => $detail],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return null;
	}//end missingResourceRefusal()

	/**
	 * Update (PUT) one object of this register's resource, as a consumer that may force the write.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function forcedResourceUpdate(string $resource, string $uuid): JSONResponse {
		$route = $this->zgwRoute(resource: $resource, uuid: $uuid);
		return $this->zgwService->resources()->update($route, false, null, null, true);
	}//end forcedResourceUpdate()

	/**
	 * Patch (PATCH) one object of this register's resource, as a consumer that may force the write.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function forcedResourcePatch(string $resource, string $uuid): JSONResponse {
		$route = $this->zgwRoute(resource: $resource, uuid: $uuid);
		return $this->zgwService->resources()->update($route, true, null, null, true);
	}//end forcedResourcePatch()

	/**
	 * Delete one object of this register's resource, as a consumer that may force the write.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function forcedResourceDestroy(string $resource, string $uuid): JSONResponse {
		$route = $this->zgwRoute(resource: $resource, uuid: $uuid);
		return $this->zgwService->resources()->destroy($route, null, null, true);
	}//end forcedResourceDestroy()

	/**
	 * The route of the current request over one resource of this register's ZGW API.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID, empty for a collection.
	 *
	 * @return ResourceRoute The route.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	protected function zgwRoute(string $resource, string $uuid = ''): ResourceRoute {
		return new ResourceRoute(request: $this->request, api: self::ZGW_API, resource: $resource, uuid: $uuid);
	}//end zgwRoute()
}//end trait
