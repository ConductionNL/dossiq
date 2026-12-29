<?php

/**
 * What a ZGW request carries: its body, the uuid in its path and the base url of its resource.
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

use OCP\IRequest;

/**
 * Reads the body of a ZGW request once, keeps it for the rest of the request
 * (a resolved field can replace one in it), and answers the uuid in the path
 * and the base url of the resource.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwRequestParts {

	/**
	 * The route parameters merged back into a JSON body.
	 *
	 * @var string[]
	 */
	private const ROUTE_KEYS = ['_route', 'zgwApi', 'resource', 'uuid'];

	/**
	 * The body as first read, with any field replaced since; null until read.
	 *
	 * @var array|null
	 */
	private ?array $body = null;

	/**
	 * The request body, read once: JSON from php://input with the route keys merged back, else the request parameters.
	 *
	 * Nextcloud's getParams() parser may flatten or drop JSON array values
	 * (`["uuid"]` becomes `[]`), so php://input is read directly. Malformed
	 * JSON is not repaired: that risks data corruption and may smuggle crafted
	 * values through a transform.
	 *
	 * @param IRequest $request The request object
	 *
	 * @return array The parsed request body
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function body(IRequest $request): array {
		if ($this->body !== null) {
			return $this->body;
		}

		$decoded = $this->jsonInput();
		if ($decoded === null) {
			// Non-JSON requests (multipart, form-encoded) answer their parameters.
			$this->body = $request->getParams();

			return $this->body;
		}

		$this->body = $this->withRouteKeys(decoded: $decoded, routeParams: $request->getParams());

		return $this->body;
	}//end body()

	/**
	 * The decoded JSON body with the route parameters laid over it, so a body field cannot override the route.
	 *
	 * @param array $decoded     The decoded JSON body
	 * @param array $routeParams The request parameters
	 *
	 * @return array The body
	 */
	private function withRouteKeys(array $decoded, array $routeParams): array {
		foreach (self::ROUTE_KEYS as $key) {
			if (isset($routeParams[$key]) === true) {
				$decoded[$key] = $routeParams[$key];
			}
		}

		return $decoded;
	}//end withRouteKeys()

	/**
	 * Replace a field in the body already read; before the body is read this changes nothing.
	 *
	 * @param string $key   The field name
	 * @param mixed  $value The new value
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function replaceField(string $key, mixed $value): void {
		if ($this->body !== null) {
			$this->body[$key] = $value;
		}
	}//end replaceField()

	/**
	 * The first uuid in the request path, else the injected one.
	 *
	 * Nextcloud's controller argument injection merges JSON body params into
	 * getParam(), so a body "uuid" field overrides the route's {uuid} param.
	 *
	 * @param IRequest $request The request object
	 * @param string   $uuid    The controller-injected uuid (potentially wrong)
	 *
	 * @return string The uuid from the path, or the injected one
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function pathUuid(IRequest $request, string $uuid): string {
		$uri = $request->getRequestUri();
		if (preg_match('/\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', $uri, $matches) === 1) {
			return $matches[1];
		}

		return $uuid;
	}//end pathUuid()

	/**
	 * The base url of a ZGW resource: scheme and host, the app's ZGW route, the API with v1, the resource.
	 *
	 * @param IRequest $request  The request object
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 *
	 * @return string The base url
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function baseUrl(IRequest $request, string $zgwApi, string $resource): string {
		return $request->getServerProtocol() . '://' . $request->getServerHost() . '/index.php/apps/dossiq/api/zgw/' . $zgwApi . '/v1/' . $resource;
	}//end baseUrl()

	/**
	 * The JSON in php://input as decoded, or null when there is none or it does not decode.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function jsonInput(): mixed {
		$rawBody = file_get_contents('php://input');
		if ($rawBody === false || $rawBody === '') {
			return null;
		}

		return json_decode($rawBody, true);
	}//end jsonInput()
}//end class
