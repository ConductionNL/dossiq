<?php

/**
 * MetricsController hands its access guard to OpenRegister's generic metrics controller.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\MetricsController;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Without a guard the generic controller refuses every request, an admin's
 * included; with dossiq's guard an allowed request gets the metrics.
 */
class MetricsControllerTest extends TestCase {

	/**
	 * The controller with a guard that answers the given status.
	 *
	 * @param int $verdict What the guard decides.
	 *
	 * @return MetricsController
	 */
	private function controller(int $verdict): MetricsController {
		$guard = $this->createMock(originalClassName: MetricsAccessGuard::class);
		$guard->method('decide')->willReturn($verdict);

		$loader = $this->createMock(originalClassName: ManifestLoader::class);
		$loader->method('load')->willReturn(new \stdClass());

		$engine = $this->createMock(originalClassName: MetricsEngine::class);
		$engine->method('render')->willReturn("# HELP dossiq_info Dossiq\n# TYPE dossiq_info gauge\ndossiq_info 1\n");

		return new MetricsController(
			request: $this->createMock(originalClassName: IRequest::class),
			manifestLoader: $loader,
			engine: $engine,
			accessGuard: $guard
		);
	}//end controller()

	/**
	 * An admin session, as the guard decides, is served the Prometheus text
	 * (found live 29 Nov 2026: without the guard it answered 403).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
	 */
	public function testAnAllowedRequestGetsTheMetrics(): void {
		$response = $this->controller(verdict: Http::STATUS_OK)->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertInstanceOf(expected: \OCP\AppFramework\Http\TextPlainResponse::class, actual: $response);
		$this->assertStringContainsString(needle: 'text/plain', haystack: $response->getHeaders()['Content-Type']);
		$this->assertStringStartsWith(prefix: '# HELP', string: $response->render());
		$this->assertStringContainsString(needle: 'dossiq_info', haystack: $response->render());
	}//end testAnAllowedRequestGetsTheMetrics()

	/**
	 * The guard's refusal stands, and carries no metric data.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
	 */
	public function testARefusedRequestGetsNoMetrics(): void {
		$response = $this->controller(verdict: Http::STATUS_FORBIDDEN)->index();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertStringNotContainsString(needle: 'dossiq_info', haystack: $response->render());
	}//end testARefusedRequestGetsNoMetrics()

	/**
	 * A scrape job carries no CSRF token, so the endpoint declares it needs none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md
	 */
	public function testTheEndpointNeedsNoCsrfToken(): void {
		$attributes = (new \ReflectionMethod(objectOrMethod: MetricsController::class, method: 'index'))->getAttributes(
			name: \OCP\AppFramework\Http\Attribute\NoCSRFRequired::class
		);

		$this->assertCount(expectedCount: 1, haystack: $attributes);
	}//end testTheEndpointNeedsNoCsrfToken()

	/**
	 * Only an admin session (or the scraper the guard lets through) reaches the
	 * metrics: the action declares neither the signed-in-user nor the public
	 * attribute, so Nextcloud itself refuses a non-admin before the guard runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md
	 */
	public function testTheEndpointIsNeitherOpenToSignedInUsersNorPublic(): void {
		$method = new \ReflectionMethod(objectOrMethod: MetricsController::class, method: 'index');

		$this->assertCount(
			expectedCount: 0,
			haystack: $method->getAttributes(name: \OCP\AppFramework\Http\Attribute\NoAdminRequired::class)
		);
		$this->assertCount(
			expectedCount: 0,
			haystack: $method->getAttributes(name: \OCP\AppFramework\Http\Attribute\PublicPage::class)
		);
	}//end testTheEndpointIsNeitherOpenToSignedInUsersNorPublic()
}//end class
