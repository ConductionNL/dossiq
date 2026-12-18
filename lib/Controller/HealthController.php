<?php

/**
 * Dossiq Health Controller
 *
 * Thin adopter of the OpenRegister AppHost engine's GenericHealthController
 * (ADR-040). The health checks + the `{status, app, version, checks}` shape
 * are declared in `src/manifest.json` (`observability.health`) and executed
 * by the engine; this class exists only because Nextcloud resolves the
 * `health#index` route to this app-namespaced class by name. The auth posture
 * (`#[PublicPage]`) is re-declared here so it is visible to NC's middleware
 * and to the route-auth gate, then delegates to the engine.
 *
 * The engine is held, not inherited, and built in the constructor: Nextcloud
 * reflects every `*Controller.php` in lib/Controller on each route load, so
 * an OpenRegister parent class made every page answer 500 while OpenRegister
 * was disabled. Now only a request to `/api/health` needs OpenRegister.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\OpenRegister\AppHost\Controller\GenericHealthController;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Public, declarative health endpoint backed by the AppHost engine.
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
 */
class HealthController extends Controller {

	/**
	 * OpenRegister's engine, built for dossiq.
	 *
	 * Held, not inherited: Nextcloud reflects every `*Controller.php` in
	 * lib/Controller on each route load (Router::getAttributeRoutes), so a
	 * parent class from OpenRegister made every page answer 500 while
	 * OpenRegister was disabled. A `new` autoloads only when it runs.
	 *
	 * @var GenericHealthController
	 */
	private GenericHealthController $engine;

	/**
	 * Constructor.
	 *
	 * Pins the engine's `$appName` to dossiq so the engine reads dossiq's
	 * manifest + resolves dossiq's version.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param ManifestLoader $manifestLoader Loads dossiq's observability config.
	 * @param HealthCheckExecutor $executor Runs the declarative checks.
	 */
	public function __construct(
		IRequest $request,
		ManifestLoader $manifestLoader,
		HealthCheckExecutor $executor
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->engine = new GenericHealthController(
			appName: AppIdentity::APP_ID,
			request: $request,
			manifestLoader: $manifestLoader,
			executor: $executor
		);
	}//end __construct()

	/**
	 * GET /api/health — declarative health check (ADR-006), public probe.
	 *
	 * @return JSONResponse `{status, app, version, checks}` with HTTP code per policy.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function index(): JSONResponse {
		return $this->engine->index();
	}//end index()
}//end class
