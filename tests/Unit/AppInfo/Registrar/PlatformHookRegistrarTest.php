<?php

/**
 * The setup checks and the unified search provider are registered.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Tests\Unit\AppInfo\Registrar;

use OCA\Dossiq\AppInfo\Registrar\BootRegistrar;
use OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar;
use OCA\Dossiq\Search\CaseSearchProvider;
use OCA\Dossiq\Service\Map\MapLayerHosts;
use OCA\Dossiq\SetupCheck\ApiConsumerUserCheck;
use OCA\Dossiq\SetupCheck\BackgroundServiceAccountCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\Security\IContentSecurityPolicyManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\AppInfo\Registrar\PlatformHookRegistrar
 * @covers \OCA\Dossiq\AppInfo\Registrar\BootRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\FilteredSubscription
 * @uses \OCA\Dossiq\AppInfo\Registrar\MapCspRegistrar
 */
class PlatformHookRegistrarTest extends TestCase {

	/**
	 * Both setup checks and the case search provider are registered.
	 *
	 * @return void
	 */
	public function testSetupChecksAndSearchProviderAreRegistered(): void {
		$checks  = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerSetupCheck')->willReturnCallback(
			static function (string $class) use (&$checks): void {
				$checks[] = $class;
			}
		);
		$context->expects($this->once())->method('registerSearchProvider')->with(CaseSearchProvider::class);

		(new PlatformHookRegistrar())->register(context: $context);

		$this->assertSame(expected: [BackgroundServiceAccountCheck::class, ApiConsumerUserCheck::class], actual: $checks);
	}//end testSetupChecksAndSearchProviderAreRegistered()

	/**
	 * Boot subscribes the objection listeners and the map policy, and reads
	 * neither the CSP manager nor the map layer hosts: a request that builds no
	 * page must not pay for them.
	 *
	 * @return void
	 */
	public function testBootRunsTheObjectionAndMapRegistrars(): void {
		$asked  = [];
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				if ($id === LoggerInterface::class) {
					return $this->createMock(originalClassName: LoggerInterface::class);
				}

				throw new RuntimeException('not registered');
			}
		);

		$proxyLoaded = class_exists('\\OCA\\OpenRegister\\Event\\ObjectEventSubscription');
		$dispatcher  = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->exactly(count: ($proxyLoaded === true ? 0 : 4)))->method('addServiceListener');
		$dispatcher->expects($this->once())->method('addListener')
			->with(AddContentSecurityPolicyEvent::class, $this->isType('callable'));

		(new BootRegistrar())->boot(dispatcher: $dispatcher, server: $server);

		$this->assertNotContains(needle: IContentSecurityPolicyManager::class, haystack: $asked);
		$this->assertNotContains(needle: MapLayerHosts::class, haystack: $asked);
	}//end testBootRunsTheObjectionAndMapRegistrars()
}//end class
