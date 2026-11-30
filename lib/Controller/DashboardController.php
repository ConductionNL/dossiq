<?php

/**
 * Dossiq Dashboard Controller
 *
 * SPA host implemented by COMPOSITION, not inheritance. The SPA shell
 * (`page()` / `catchAll()`) is behaviourally identical to the OpenRegister
 * AppHost `GenericDashboardController` this class used to subclass, but is
 * implemented locally against OCP only. The two dossiq-specific PWA asset
 * endpoints (`serviceWorker()` / `webManifest()`) — required by the
 * mobiel-inspectie-offline Progressive Web App — remain bespoke here.
 *
 * ⚠️ DO NOT "simplify" this back into a subclass of the AppHost generic, and do
 * not `use`-import an OpenRegister class here. Nextcloud's router
 * `ReflectionClass()`es every file in `lib/Controller/` while MATCHING a route,
 * so an unresolvable parent makes EVERY route in dossiq return HTTP 500 —
 * including routes with no OpenRegister involvement at all. Dossiq does not
 * declare `<app>openregister</app>`, so an admin can create exactly that
 * configuration. `extends` is resolved by the AUTOLOADER, not the DI container,
 * so no amount of lazy registration can rescue it. See decidesk#377 / #388.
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
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\PublicAssetDownloads;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Settings\MenuStructure;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Controller for the main Dossiq dashboard page plus the PWA assets.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
 */
class DashboardController extends Controller {

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * App-config key, and the initial-state key it is served under.
	 *
	 * ONE spelling, read by `src/services/casePlanSource.js` under the same
	 * name. A flag whose two halves are spelled separately is a flag that is
	 * on in one place and off in the other, and nothing says so.
	 *
	 * @var string
	 */
	/**
	 * The load events every dossiq page dispatches: none (the Viewer's moved to {@see filesSurfaces()}).
	 *
	 * @var list<string> Class names, looked up at run time because the Viewer app is not a dependency.
	 */
	public const PAGE_SURFACE_EVENTS = SurfaceLoadEvents::PAGE_SURFACE_EVENTS;

	/**
	 * The load events behind the files browser's actions and the Viewer, served by {@see filesSurfaces()}.
	 *
	 * On this event the Files app and its plugins (files_sharing, text,
	 * versions, and whatever else is installed) register their file actions
	 * and New menu entries into the shared registries `@nextcloud/files`
	 * reads, so the files browser on an object's page offers the actions the
	 * Files app does. Those scripts weigh megabytes and took about a second
	 * of the main thread on every dossiq page, the lists included, which show
	 * no files. So the page does not dispatch it; the bundle fetches
	 * {@see filesSurfaces()} once it opens an object's page and adds the
	 * scripts that response names. Not the Files sidebar: on Nextcloud 34 it
	 * is bound to the Files app's own router and cannot open from another
	 * app's page.
	 *
	 * @var list<string> Class names, looked up at run time because the Files app is not a dependency.
	 */
	public const FILES_SURFACE_EVENTS = SurfaceLoadEvents::FILES_SURFACE_EVENTS;

	/**
	 * The committed feature list the Features & roadmap page reads (ADR-018).
	 *
	 * @var string
	 */
	private const FEATURES_JSON = __DIR__ . '/../../docs/features.json';

	/**
	 * The bundled PWA assets as downloads.
	 *
	 * @var PublicAssetDownloads
	 */
	private readonly PublicAssetDownloads $assets;

	/**
	 * Constructor.
	 *
	 * Supplies the dossiq app id so Nextcloud's DI can auto-wire this
	 * controller from its two collaborators alone.
	 *
	 * @param IRequest      $request      HTTP request.
	 * @param IInitialState $initialState Page initial state, for the roadmap feature list.
	 * @param IAppConfig    $appConfig    App configuration.
	 * @param SurfaceLoadEvents $surfaces The Files and Viewer load events a page dispatches.
	 * @param ContainerInterface|null $container Resolves the preferences controller only when the page renders.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
		private readonly IAppConfig $appConfig,
		private readonly SurfaceLoadEvents $surfaces,
		private readonly ?ContainerInterface $container=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->assets = new PublicAssetDownloads();
	}//end __construct()

	/**
	 * Render the main SPA page from `templates/index.php`.
	 *
	 * `#[NoAdminRequired]` / `#[NoCSRFRequired]` were previously INHERITED from
	 * the AppHost generic; they are declared explicitly here so the auth posture
	 * is byte-for-byte unchanged by dropping the inheritance.
	 *
	 * @return TemplateResponse The rendered dossiq index template.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function page(): TemplateResponse {
		return $this->renderIndex();
	}//end page()

	/**
	 * Serve the SPA for deep links (Vue history mode). Delegates to {@see page()}.
	 *
	 * @return TemplateResponse The rendered dossiq index template.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function catchAll(): TemplateResponse {
		return $this->page();
	}//end catchAll()

	/**
	 * Build the `index` TemplateResponse.
	 *
	 * Hands the Features & roadmap page its feature list on the way. The
	 * page (`type: roadmap`) reads `features_roadmap_features` from initial
	 * state when the manifest gives it no `config.features`; dossiq supplied
	 * neither, so the Features tab was empty while `docs/features.json` held
	 * every shipped capability (ADR-018).
	 *
	 * @return TemplateResponse The rendered dossiq index template.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	protected function renderIndex(): TemplateResponse {
		$this->surfaces->forPage();
		$this->initialState->provideInitialState('features_roadmap_features', $this->roadmapFeatures());
		$this->initialState->provideInitialState(MenuStructure::KEY, $this->menuStructure());
		$this->initialState->provideInitialState('version', $this->installedVersion());
		$this->initialState->provideInitialState('features_roadmap_app_version', $this->installedVersion());
		$this->initialState->provideInitialState(
			'staff_app_name',
			$this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'staff_app_name', default: '')
		);
		$this->initialState->provideInitialState('config', $this->listConfig());
		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): ?array => $this->walkthroughPreferences());

		return new TemplateResponse($this->appName, 'index');
	}//end renderIndex()

	/**
	 * The app config the pages resolve `@config.<key>` tokens against.
	 *
	 * The contacts and organisations lists open on the municipality's own city
	 * (`@config.municipalityCity`). An empty value tells the bundle to leave
	 * that lens out rather than filter on nothing. `portalName` is the resident
	 * portal's name as portaliq holds it ("Mijn Zuiddrecht"); empty when
	 * portaliq names none, and the bundle then says "the portal".
	 *
	 * @return array{municipalityCity: string, portalName: string} The config.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/specs/receipt-confirmation-card/spec.md#requirement-outbound-messages-read-as-lines
	 */
	private function listConfig(): array {
		return [
			'municipalityCity' => trim(
				$this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'municipality_city', default: '')
			),
			'portalName'       => trim(
				$this->appConfig->getValueString(app: 'portaliq', key: 'portalName', default: '')
			),
		];
	}//end listConfig()

	/**
	 * The dossiq version Nextcloud has installed.
	 *
	 * The settings dialog footer prints it. The bundle cannot know it: the
	 * release writes its version into info.xml after the bundle is built, so a
	 * build-time value read "dossiq 0.4.47-unstable" on 0.4.48-beta. The
	 * bundle's `appVersion` reads this initial state in the browser.
	 *
	 * @return string The installed version, or '' when none is recorded.
	 *
	 * @spec openspec/specs/notification-labels/spec.md
	 */
	private function installedVersion(): string {
		return $this->appConfig->getValueString(
			app: AppIdentity::APP_ID,
			key: 'installed_version',
			default: ''
		);
	}//end installedVersion()

	/**
	 * The scripts, stylesheets and initial state of the files browser's actions, as a bare page.
	 *
	 * The bundle fetches this once it opens an object's page and adds what
	 * the response names that its own page lacks (see
	 * `src/services/filesSurfaces.js`). Rendered as the base layout: no
	 * header or navigation, only the script, style and initial-state tags.
	 *
	 * @return TemplateResponse The base-layout page carrying the Files app's additional scripts.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function filesSurfaces(): TemplateResponse {
		$this->surfaces->forFiles();

		return new TemplateResponse($this->appName, 'surfaces', [], TemplateResponse::RENDER_AS_BASE);
	}//end filesSurfaces()

	/**
	 * Which structure this instance shows: `simple` or `full`.
	 *
	 * The frontend picks its layout file from this before it builds a single
	 * route, so it travels as initial state and not over HTTP: a menu that
	 * arrives after the first render makes the navigation rebuild in front of
	 * the reader. The default is asked for as an empty string and decided in
	 * one place, {@see MenuStructure::normalise()}.
	 *
	 * @return string `simple` or `full`.
	 *
	 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-007
	 */
	protected function menuStructure(): string {
		return (new MenuStructure())->normalise(
			stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructure::KEY, '')
		);
	}//end menuStructure()

	/**
	 * The committed feature list, or an empty list when it cannot be read.
	 *
	 * The roadmap page falls back to `[]` itself, so a missing or malformed
	 * file degrades to the empty tab it showed before rather than a 500 on
	 * every page load.
	 *
	 * @return array<int, array<string, mixed>> The features from docs/features.json.
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.1
	 */
	private function roadmapFeatures(): array {
		if (is_readable(self::FEATURES_JSON) === false) {
			return [];
		}

		$raw = file_get_contents(self::FEATURES_JSON);
		if ($raw === false) {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, 'is_array'));
	}//end roadmapFeatures()

	/**
	 * Serve the mobiel-inspectie-offline Service Worker script.
	 *
	 * Served from the app scope root with the `Service-Worker-Allowed` header
	 * so the worker may control the whole `/apps/dossiq/` scope. Public +
	 * no-CSRF because the worker must register before the user is interactive
	 * and runs without the SPA's request context.
	 *
	 * ⚠️ THE CSP ON THIS RESPONSE IS LOAD-BEARING. A Service Worker inherits
	 * the Content-Security-Policy of its OWN script response, not the one on
	 * the page that registered it. Nextcloud's default for a controller
	 * response is an EmptyContentSecurityPolicy — `default-src 'none'` with no
	 * `connect-src` — under which EVERY `fetch()` the worker makes is blocked
	 * and rejects with `TypeError: Failed to fetch`. Measured on a Nextcloud
	 * 32 instance: with the default policy, `fetch(request)`,
	 * `fetch(request.url)` and `fetch(url, {mode: 'same-origin'})` all threw
	 * inside the worker, so both strategies in `public/service-worker.js`
	 * (`cacheFirst` / `networkFirst`) could never populate a cache and always
	 * fell through to `Response.error()`. Any request the worker claimed with
	 * `respondWith()` was therefore guaranteed to fail in the page.
	 *
	 * Rate-limit rationale: PWA assets — the browser fetches these on install
	 * and on every update check, so the ceiling only exists to stop them being
	 * used as a load generator. No credential, so no brute-force counter.
	 *
	 * @return DataDownloadResponse The service-worker JavaScript.
	 *
	 * @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-offline-daily-planning-synchronization
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[NoCSRFRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function serviceWorker(): DataDownloadResponse {
		return $this->assets->serviceWorker();
	}//end serviceWorker()

	/**
	 * Serve the PWA web app manifest.
	 *
	 * @return DataDownloadResponse The web app manifest JSON.
	 *
	 * @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-offline-daily-planning-synchronization
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[NoCSRFRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function webManifest(): DataDownloadResponse {
		return $this->assets->webManifest();
	}//end webManifest()

	/**
	 * The two walkthrough preferences the shell reads on every page, or null when either read fails.
	 *
	 * The CnAppRoot of nextcloud-vue reads `walkthrough_preferences` (`{seen,
	 * progress}`, each the stored value or null) before it asks `GET
	 * /api/preferences/{key}` for them; carried here, those two requests leave
	 * the page's boot burst. Read through the preferences controller, so the
	 * key sanitising and the signed-in user are the endpoint's own. Null means
	 * the shell asks the endpoint as before.
	 *
	 * @return array{seen: string|null, progress: string|null}|null The preferences, or null.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function walkthroughPreferences(): ?array {
		if ($this->container === null) {
			return null;
		}

		try {
			$preferences = $this->container->get(PreferencesController::class);
			$seen        = $this->preferenceValue(response: $preferences->getPreference(key: self::WALKTHROUGH_KEY));
			$progress    = $this->preferenceValue(response: $preferences->getPreference(key: self::WALKTHROUGH_KEY . '-progress'));
		} catch (Throwable) {
			return null;
		}

		if ($seen === false || $progress === false) {
			return null;
		}

		return ['seen' => $seen, 'progress' => $progress];
	}//end walkthroughPreferences()

	/**
	 * The stored value a `GET /api/preferences/{key}` answer carries, or false when it is not a plain answer.
	 *
	 * @param JSONResponse $response The preferences endpoint's answer.
	 *
	 * @return string|null|false The value (null when unset), or false on a failed read.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function preferenceValue(JSONResponse $response): string|null|false {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false || array_key_exists('value', $data) === false) {
			return false;
		}

		if (is_string($data['value']) === false) {
			return null;
		}

		return $data['value'];
	}//end preferenceValue()
}//end class
