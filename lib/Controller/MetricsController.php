<?php

/**
 * Dossiq Metrics Controller
 *
 * Thin adopter of the OpenRegister AppHost engine's GenericMetricsController
 * (ADR-040). The Prometheus metric set is declared in `src/manifest.json`
 * (`observability.metrics`) and rendered by the engine through OpenRegister's
 * portable object/table aggregation — no PHP-side JSON aggregation. This
 * class exists only because Nextcloud resolves the `metrics#index` route
 * to this app-namespaced class by name.
 *
 * Auth posture is the engine's: there is intentionally NO `#[NoAdminRequired]`
 * / `#[PublicPage]`, so NC requires an admin session (ADR-006). Only
 * `#[NoCSRFRequired]` is set (machine clients carry no CSRF token).
 *
 * The engine is held, not inherited: Nextcloud reflects every
 * `*Controller.php` in lib/Controller on each route load, so an OpenRegister
 * parent class made every page answer 500 while OpenRegister was disabled.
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
use OCA\OpenRegister\AppHost\Controller\GenericMetricsController;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TextPlainResponse;
use OCP\IRequest;

/**
 * Admin-only declarative Prometheus metrics endpoint backed by the AppHost engine.
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
 */
class MetricsController extends Controller {

	/**
	 * OpenRegister's engine, built for dossiq (held, not inherited; see the file header).
	 *
	 * @var GenericMetricsController
	 */
	private GenericMetricsController $engine;

	/**
	 * Constructor.
	 *
	 * Pins the engine's `$appName` to dossiq so the engine reads dossiq's
	 * manifest metric descriptors.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param ManifestLoader $manifestLoader Loads dossiq's observability config.
	 * @param MetricsEngine $engine Renders the declarative metrics.
	 * @param MetricsAccessGuard $accessGuard Decides who is served: an admin session, the
	 *        scraper token or an allowed address. Without it OpenRegister's generic
	 *        controller refuses every request, an admin's included (found live
	 *        29 Nov 2026: /api/metrics answered 403 Forbidden to the admin).
	 */
	public function __construct(
		IRequest $request,
		ManifestLoader $manifestLoader,
		MetricsEngine $engine,
		MetricsAccessGuard $accessGuard
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->engine = new GenericMetricsController(
			appName: AppIdentity::APP_ID,
			request: $request,
			manifestLoader: $manifestLoader,
			engine: $engine,
			accessGuard: $accessGuard
		);
	}//end __construct()

	/**
	 * GET /api/metrics — declarative Prometheus metrics (admin-only, ADR-006).
	 *
	 * Admin-only by the deliberate absence of `#[NoAdminRequired]`.
	 *
	 * @return TextPlainResponse Prometheus text exposition 0.0.4.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
	 */
	#[NoCSRFRequired]
	public function index(): TextPlainResponse {
		return $this->engine->index();
	}//end index()
}//end class
