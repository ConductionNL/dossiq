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
use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The caller check and the field mapper are built by the container, with or without OpenRegister.
 *
 * @covers \OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar
 * @uses \OCA\Dossiq\Service\Zgw\ZgwCallerAuth
 * @uses \OCA\Dossiq\Service\Zgw\ZgwFieldMapping
 * @uses \OCA\Dossiq\Service\CommunicationChannel
 *
 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
 */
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
	 * A container holding dossiq's services, and OpenRegister's when given.
	 *
	 * @param array<string, object> $openRegister OpenRegister's services by class name.
	 * @param LoggerInterface       $logger       The logger.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $openRegister, LoggerInterface $logger): ContainerInterface {
		$own = [
			LoggerInterface::class => $logger,
			ApiCredentialResolver::class => $this->createMock(ApiCredentialResolver::class),
			CommunicationChannel::class => new CommunicationChannel(),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($own, $openRegister): object {
				return ($own[$id] ?? $openRegister[$id] ?? throw new RuntimeException('no '.$id));
			}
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
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$auth = $this->factories()[ZgwCallerAuth::class]($this->container(openRegister: ['OCA\\OpenRegister\\Db\\ConsumerMapper' => $consumers], logger: $logger));

		$this->assertSame($consumers, $auth->consumers());
	}//end testTheCallerCheckTakesOpenRegistersConsumers()

	/**
	 * Without OpenRegister both parts are still built, and the missing service is logged.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterBothPartsAreBuiltAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');
		$container = $this->container(openRegister: [], logger: $logger);
		$factories = $this->factories();

		$auth = $factories[ZgwCallerAuth::class]($container);
		$mapping = $factories[ZgwFieldMapping::class]($container);

		$this->assertNull($auth->consumers());
		$this->assertInstanceOf(ZgwFieldMapping::class, $mapping);
	}//end testWithoutOpenRegisterBothPartsAreBuiltAndLogged()
}//end class
