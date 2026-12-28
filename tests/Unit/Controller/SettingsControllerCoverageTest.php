<?php

/**
 * SettingsController OpenRegister service resolution test.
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
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\Support\AdminCaller;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * With OpenRegister installed the object service comes from the container.
 */
#[CoversClass(\OCA\Dossiq\Controller\SettingsController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AdminCaller::class)]
class SettingsControllerCoverageTest extends TestCase {

	/**
	 * The container's ObjectService is answered when OpenRegister is installed.
	 *
	 * @return void
	 */
	public function testObjectServiceFromContainerWhenInstalled(): void {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($objectService);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['files', 'openregister']);

		$controller = new SettingsController(
			request: $this->createMock(originalClassName: IRequest::class),
			container: $container,
			appManager: $appManager,
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			adminCaller: new AdminCaller(
				userSession: $this->createMock(originalClassName: IUserSession::class),
				groupManager: $this->createMock(originalClassName: IGroupManager::class)
			),
			l10n: $this->createMock(originalClassName: IL10N::class),
		);

		$this->assertSame(expected: $objectService, actual: $controller->getObjectService());
	}//end testObjectServiceFromContainerWhenInstalled()
}//end class
