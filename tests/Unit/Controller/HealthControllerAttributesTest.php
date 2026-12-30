<?php

/**
 * The health endpoint is public and rate-limited, and its checks are declared in the manifest.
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
 * @spec openspec/specs/ops-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\HealthController;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The parts of the health probe that dossiq itself owns.
 */
class HealthControllerAttributesTest extends TestCase {

	/**
	 * An external probe needs no session or CSRF token, and is rate limited.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ops-observability/spec.md#scenario-a-probe-needs-no-session
	 */
	public function testTheProbeNeedsNoSessionAndIsRateLimited(): void {
		$method = new ReflectionMethod(HealthController::class, 'index');

		$this->assertCount(expectedCount: 1, haystack: $method->getAttributes(PublicPage::class));
		$this->assertCount(expectedCount: 1, haystack: $method->getAttributes(NoCSRFRequired::class));

		$limits = $method->getAttributes(AnonRateLimit::class);
		$this->assertCount(expectedCount: 1, haystack: $limits);
		$this->assertSame(expected: ['limit' => 240, 'period' => 60], actual: $limits[0]->getArguments());
	}//end testTheProbeNeedsNoSessionAndIsRateLimited()

	/**
	 * The manifest declares the database and OpenRegister checks as critical and the filesystem as degraded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ops-observability/spec.md#scenario-severity-tiering
	 * @spec openspec/specs/ops-observability/spec.md#scenario-openregister-hard-dep
	 * @spec openspec/specs/ops-observability/spec.md#scenario-shape-and-status-code-come-from-the-engine
	 */
	public function testTheManifestDeclaresThreeChecksWithTheirSeverity(): void {
		$manifest = json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../src/manifest.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		$health   = $manifest['observability']['health'];

		$this->assertSame(expected: 'adr006', actual: $health['statusCodePolicy']);

		$checks = [];
		foreach ($health['checks'] as $check) {
			$checks[$check['id']] = $check;
		}

		$this->assertSame(expected: ['database', 'openregister', 'filesystem'], actual: array_keys($checks));
		$this->assertSame(expected: 'critical', actual: $checks['database']['severity']);
		$this->assertSame(expected: 'critical', actual: $checks['openregister']['severity']);
		$this->assertSame(expected: 'degraded', actual: $checks['filesystem']['severity']);
		$this->assertSame(expected: 'appEnabled', actual: $checks['openregister']['type']);
		$this->assertSame(expected: 'openregister', actual: $checks['openregister']['app']);
	}//end testTheManifestDeclaresThreeChecksWithTheirSeverity()
}//end class
