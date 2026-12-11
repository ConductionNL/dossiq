<?php

/**
 * The composition root: what Application::register() and boot() hand to Nextcloud.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OC\AppFramework\DependencyInjection\DIContainer;
use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\AppInfo\ConfigLexicon;
use OCA\Dossiq\Capabilities;
use OCA\Dossiq\Mcp\DossiqScannableServices;
use OCA\Dossiq\SetupCheck\DsoIntakeCheck;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\IContentSecurityPolicyManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;

/**
 * @covers \OCA\Dossiq\AppInfo\Application
 */
class ApplicationTest extends TestCase {

	use RecordsRegistrations;

	/**
	 * The service aliases register() stated, as [alias, target] pairs.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $aliases = [];

	/**
	 * An Application without its constructor, which needs a live server.
	 *
	 * @return Application
	 */
	private static function application(): Application {
		return (new ReflectionClass(Application::class))->newInstanceWithoutConstructor();
	}//end application()

	/**
	 * register() states the OpenRegister alias, the MCP scan alias, the setup check,
	 * the capability and the config lexicon, and runs the listener registrars.
	 *
	 * @return void
	 */
	public function testRegisterWiresTheApp(): void {
		if (class_exists(DIContainer::class) === false) {
			require_once __DIR__ . '/../Stubs/DIContainerStub.php';
		}

		if ((new ReflectionClass(DIContainer::class))->getFileName() !== realpath(__DIR__ . '/../Stubs/DIContainerStub.php')) {
			$this->markTestSkipped('The server\'s own DIContainer is loadable here; it needs a live server.');
		}

		$application = self::application();
		(new ReflectionProperty(App::class, 'container'))->setValue($application, new DIContainer());

		$context = $this->recordingContext();
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[] = [$alias, $target];
			}
		);
		$setupChecks = [];
		$context->method('registerSetupCheck')->willReturnCallback(
			static function (string $check) use (&$setupChecks): void {
				$setupChecks[] = $check;
			}
		);
		$context->expects($this->once())->method('registerCapability')->with(Capabilities::class);
		$context->expects($this->once())->method('registerConfigLexicon')->with(ConfigLexicon::class);

		$application->register($context);

		$this->assertContains(needle: [ObjectServiceInterface::class, 'OCA\OpenRegister\Service\ObjectService'], haystack: $this->aliases);
		$this->assertContains(
			needle: ['OCA\\OpenRegister\\Mcp\\IMcpScannableServices::dossiq', DossiqScannableServices::class],
			haystack: $this->aliases
		);
		$this->assertSame(expected: DsoIntakeCheck::class, actual: ($setupChecks[0] ?? null), message: 'the DSO intake check is registered first');
		$this->assertSame(expected: [ObjectServiceInterface::class, 'OCA\OpenRegister\Service\ObjectService'], actual: $this->aliases[0], message: 'the OpenRegister alias comes first');
		$this->assertNotSame(expected: [], actual: $this->listeners, message: 'the listener registrars ran');
	}//end testRegisterWiresTheApp()

	/**
	 * boot() hands the server's event dispatcher to the objection subscriptions and
	 * adds the map's content security policy.
	 *
	 * @return void
	 */
	public function testBootSubscribesListenersAndAddsTheMapPolicy(): void {
		$subscriptions = 0;
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			static function () use (&$subscriptions): void {
				$subscriptions++;
			}
		);
		$dispatcher->method('addListener')->willReturnCallback(
			static function () use (&$subscriptions): void {
				$subscriptions++;
			}
		);
		$csp = $this->createMock(originalClassName: IContentSecurityPolicyManager::class);
		$csp->expects($this->once())->method('addDefaultPolicy');
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($dispatcher, $csp): object {
				return match ($id) {
					IEventDispatcher::class => $dispatcher,
					IContentSecurityPolicyManager::class => $csp,
					LoggerInterface::class => new NullLogger(),
					default => throw new \RuntimeException('no ' . $id),
				};
			}
		);
		$context = $this->createMock(originalClassName: IBootContext::class);
		$context->expects($this->once())->method('getServerContainer')->willReturn($server);

		self::application()->boot($context);

		$this->assertGreaterThan(expected: 0, actual: $subscriptions);
	}//end testBootSubscribesListenersAndAddsTheMapPolicy()
}//end class
