<?php

/**
 * Unit test for ZgwPartsRegistrar.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Registrar;

use OCA\Dossiq\Service\CommunicationChannel;
use OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The caller check and the field mapper are built by the container, with or without OpenRegister.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwCallerAuth::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\CommunicationChannel::class)]
class ZgwPartsRegistrarTest extends TestCase {

	/**
	 * The factories the registrar bound, by name.
	 *
	 * @return array<string, callable>
	 */
	private function factories(): array {
		$bound = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(2))->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$bound): void {
				$bound[$name] = $factory;
			}
		);

		(new ZgwPartsRegistrar())->register(context: $context);

		return $bound;
	}//end factories()

	/**
	 * A container holding dossiq's services, with OpenRegister's behind the bridge when given.
	 *
	 * @param array<string, object> $openRegister OpenRegister's services by class name.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $openRegister): ContainerInterface {
		$bridge = $this->createMock(OpenRegisterBridge::class);
		$bridge->method('classNamed')->willReturnCallback(
			static fn (string $class): ?object => ($openRegister[$class] ?? null)
		);
		$own = [
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			ApiCredentialResolver::class => $this->createMock(ApiCredentialResolver::class),
			CommunicationChannel::class => new CommunicationChannel(),
			OpenRegisterBridge::class => $bridge,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($own[$id] ?? throw new RuntimeException('no '.$id))
		);

		return $container;
	}//end container()

	/**
	 * Both parts are registered under their own class.
	 *
	 * @return void
	 */
	public function testBothPartsAreRegistered(): void {
		$this->assertSame([ZgwCallerAuth::class, ZgwFieldMapping::class], array_keys($this->factories()));
	}//end testBothPartsAreRegistered()

	/**
	 * With OpenRegister the caller check reads its consumer store.
	 *
	 * @return void
	 */
	public function testTheCallerCheckTakesOpenRegistersConsumers(): void {
		$consumers = new \stdClass();

		$auth = $this->factories()[ZgwCallerAuth::class]($this->container(openRegister: ['OCA\\OpenRegister\\Db\\ConsumerMapper' => $consumers]));

		$this->assertSame($consumers, $auth->consumers());
	}//end testTheCallerCheckTakesOpenRegistersConsumers()

	/**
	 * Without OpenRegister both parts are still built.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterBothPartsAreBuilt(): void {
		$container = $this->container(openRegister: []);
		$factories = $this->factories();

		$auth = $factories[ZgwCallerAuth::class]($container);
		$mapping = $factories[ZgwFieldMapping::class]($container);

		$this->assertNull($auth->consumers());
		$this->assertInstanceOf(ZgwFieldMapping::class, $mapping);
	}//end testWithoutOpenRegisterBothPartsAreBuilt()
}//end class
