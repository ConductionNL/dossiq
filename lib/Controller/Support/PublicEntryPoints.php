<?php

/**
 * The routes of the app shell that open without a session.
 *
 * OpenRegister's public pages (the shell or the page's own answer) and the
 * bundled PWA assets (service worker and web app manifest). Used by the
 * dashboard controller, which supplies `$initialState`, `$container`,
 * `$appName` and `page()`.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use Throwable;

/**
 * Public page and PWA asset routes for the app shell.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
trait PublicEntryPoints {

	/**
	 * Serve a page the manifest declares public, to a visitor with or without a session.
	 *
	 * `dashboard#publicPage` on `/public/{path}` (OpenRegister AppHost
	 * `Routes::standardWithPublicPages()`). OpenRegister's PublicPageResolver
	 * reads dossiq's bundled manifest: a page with `config.mode: "public"`
	 * under a `/public/` route (the citizen status page) gets the public
	 * shell; any other path gets the login, or the app for a signed-in user.
	 * The resolver is looked up by name for the reason this class does not
	 * extend the AppHost generic: an OpenRegister class must not be loaded
	 * here when OpenRegister is absent, and then nothing is public.
	 *
	 * @param string $path The path under `/public/`, without the prefix.
	 *
	 * @return Response The public shell, the ordinary shell, the login redirect, or a 404.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function publicPage(string $path = ''): Response {
		$resolver = $this->publicPageResolver();
		if ($resolver === null) {
			return new TemplateResponse('core', '404', [], TemplateResponse::RENDER_AS_GUEST);
		}

		$wanted = '/public/' . ltrim($path, '/');
		if ($resolver->isDeclared($this->appName, $wanted) === true) {
			$this->initialState->provideInitialState('public_page', true);

			return $resolver->publicShell($this->appName);
		}

		$answer = $resolver->respond($this->appName, $wanted);
		if ($answer instanceof Response) {
			return $answer;
		}

		return $this->page();
	}//end publicPage()

	/**
	 * OpenRegister's public-page resolver, or null when OpenRegister cannot provide one.
	 *
	 * @return object|null The resolver.
	 */
	private function publicPageResolver(): ?object {
		$class = 'OCA\OpenRegister\AppHost\Service\PublicPageResolver';
		if ($this->container === null || class_exists($class) === false) {
			return null;
		}

		try {
			return $this->container->get($class);
		} catch (Throwable) {
			return null;
		}
	}//end publicPageResolver()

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoCSRFRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function serviceWorker(): DataDownloadResponse {
		return (new PublicAssetDownloads())->serviceWorker();
	}//end serviceWorker()

	/**
	 * Serve the PWA web app manifest.
	 *
	 * @return DataDownloadResponse The web app manifest JSON.
	 *
	 * @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-offline-daily-planning-synchronization
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoCSRFRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function webManifest(): DataDownloadResponse {
		return (new PublicAssetDownloads())->webManifest();
	}//end webManifest()
}//end trait
