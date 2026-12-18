<?php

/**
 * Dossiq Store Controller
 *
 * HTTP surface for the case-configuration store:
 *   - GET  /api/store/items                  — search the remote registry.
 *   - POST /api/store/items/{slug}/install   — install one item locally.
 *   - GET  /api/store/settings               — read the registry connection.
 *   - PUT  /api/store/settings               — save the registry connection.
 *
 * ADR-080: DISCOVERY is OpenRegister's. This controller INJECTS AppHost's
 * GenericStoreService, which owns the SSRF-guarded, redirect-refusing,
 * token-private fetch. Dossiq builds no registry URL and holds no HTTP client.
 *
 * Composition, NOT inheritance, and deliberately so. A cross-app `extends` is
 * resolved by the AUTOLOADER rather than the container, which breaks in three
 * places: Nextcloud's router reflects every controller during route MATCHING,
 * so an absent OpenRegister would 500 EVERY route in this app rather than only
 * the store's; the unit suite stubs OpenRegister rather than autoloading it, so
 * the subclass could not load at all; and phpstan refuses to ignore "extends
 * unknown class". An injected type-hint has none of those problems.
 *
 * INSTALL stays here, and only install. Writing a case type, its statuses and
 * its workflow into this instance is dossiq-specific and differently
 * authorized from cloning a virtual app or instantiating an agent template.
 * That is the ADR-080 Decision 3 seam.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/dossiq-store-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ReadsStringParams;
use OCA\Dossiq\Controller\Support\StoreEngineCalls;
use OCA\Dossiq\Controller\Support\StoreItemInstall;
use OCA\Dossiq\Controller\Support\StoreRegistrySettings;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Store search, dossiq's own install, publish, and the registry connection settings.
 *
 * The engine calls are StoreEngineCalls, the install StoreItemInstall and the
 * registry connection StoreRegistrySettings; this class answers the routes.
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class StoreController extends Controller {
	use ReadsStringParams;

	/**
	 * Kebab-case slug pattern for a remote store item.
	 */
	private const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]*[a-z0-9]$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request          The current HTTP request.
	 * @param IUserSession          $userSession      Current Nextcloud user session.
	 * @param StoreEngineCalls      $engine           Search, resolve and publish through the engine.
	 * @param StoreItemInstall      $itemInstall      Writes an item's configuration components.
	 * @param StoreRegistrySettings $registrySettings The registry connection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly StoreEngineCalls $engine,
		private readonly StoreItemInstall $itemInstall,
		private readonly StoreRegistrySettings $registrySettings,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Search the remote store.
	 *
	 * Login-required through an in-body guard, so an anonymous caller gets an
	 * explicit 401 rather than a login redirect. Returns normalised cards and a
	 * generic outcome, NEVER the registry URL or token.
	 *
	 * With no registry configured the engine returns `not_configured` without
	 * making a network call, which is what lets the page fall back to dossiq's
	 * built-in templates (ADR-080 Decision 4).
	 *
	 * @return JSONResponse 200 with `{outcome, cards}`; 401 for anonymous.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 *
	 * @no-admin-idor-exempt Addresses no dossiq-owned object. The query and kind
	 *   filter are forwarded to an EXTERNAL registry, so there is nothing of
	 *   another tenant's to reach by guessing an identifier.
	 */
	#[NoAdminRequired]
	public function search(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['outcome' => 'unauthenticated', 'cards' => []],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return $this->engine->search(query: $this->stringParam(name: 'q'), kind: $this->stringParam(name: 'kind'));
	}//end search()

	/**
	 * Install one store item into this instance.
	 *
	 * Administrative: the components written here are the shape of the work
	 * every handler then operates against.
	 *
	 * The write runs as the calling administrator and NOT through
	 * `runAsSystem()`. That elevation is documented as being for operations
	 * whose inputs originate from code or the app's own seed data; a store
	 * payload is neither. It comes off the network.
	 *
	 * @param string $slug The remote item slug.
	 *
	 * @return JSONResponse 200 with a per-component report; 400 for a bad slug; 404 when unresolved.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function install(string $slug): JSONResponse {
		if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'Malformed item slug.'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$item = $this->engine->resolve(slug: $slug);

		if ($item === null) {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'The store item could not be resolved.'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(
			data: $this->itemInstall->install(item: $item),
			statusCode: Http::STATUS_OK
		);
	}//end install()

	/**
	 * Publish one store item through the engine.
	 *
	 * OpenRegister's canonical routes include `POST /api/store/publish`, and
	 * dossiq answers its own store routes here rather than through the
	 * engine's GenericStoreController, so this action must exist or the route
	 * fails at dispatch. The engine decides: dossiq's descriptor declares no
	 * publish fields or groups, so it answers `not_publishable`.
	 *
	 * @return JSONResponse `{outcome, slug}`; 401 anonymous, 403 not admitted, 400 without an item.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function publish(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(
				data: ['outcome' => 'unauthenticated', 'slug' => ''],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return $this->engine->publish(user: $user, item: $this->request->getParam('item'));
	}//end publish()

	/**
	 * Read the registry connection, minus the token value.
	 *
	 * @return JSONResponse 200 with the connection, minus the token value.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function getSettings(): JSONResponse {
		return new JSONResponse(data: $this->registrySettings->read(), statusCode: Http::STATUS_OK);
	}//end getSettings()

	/**
	 * Save the registry connection; an empty token leaves the stored one untouched.
	 *
	 * @return JSONResponse 200 with the connection, minus the token value.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function saveSettings(): JSONResponse {
		$this->registrySettings->save(
			url: $this->request->getParam('registryUrl'),
			register: $this->request->getParam('registryRegister'),
			token: $this->request->getParam('registryToken'),
		);

		return $this->getSettings();
	}//end saveSettings()
}//end class
