<?php

/**
 * HealthController wiring tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\HealthController;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The health endpoint is the AppHost engine pinned to dossiq.
 */
#[CoversClass(\OCA\Dossiq\Controller\HealthController::class)]
class HealthControllerCoverageTest extends TestCase {

	/**
	 * The engine is built for the dossiq app id and the probe answers through it.
	 *
	 * @return void
	 */
	public function testTheProbeIsPinnedToDossiq(): void {
		$controller = new HealthController(
			request: $this->createMock(originalClassName: IRequest::class),
			manifestLoader: $this->createMock(originalClassName: ManifestLoader::class),
			executor: $this->createMock(originalClassName: HealthCheckExecutor::class),
		);

		$this->assertSame(
			expected: 'dossiq',
			actual: (new ReflectionProperty(HealthController::class, 'appName'))->getValue($controller)
		);
		$this->assertInstanceOf(expected: JSONResponse::class, actual: $controller->index());
	}//end testTheProbeIsPinnedToDossiq()
}//end class
