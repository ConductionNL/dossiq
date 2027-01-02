<?php

/**
 * Unit test for DecisionDocumentAdapterRegistrar.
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

use OCA\Dossiq\Service\DecisionDocument\ArchivalAdapterInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\OpenRegisterArchivalAdapter;
use OCA\Dossiq\Service\DecisionDocument\PackageKindMoves;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCA\Dossiq\Service\Grant\GrantService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The beschikking registrar aliases archival, binds no signing adapter and builds the grant decision service.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar::class)]
class DecisionDocumentAdapterRegistrarTest extends TestCase {

	/**
	 * Archival is aliased onto the OpenRegister archival adapter, and signing is
	 * no longer bound here: filinq signs (signing-through-filinq).
	 *
	 * @return void
	 */
	public function testOnlyArchivalIsBound(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->with(GrantDecisionService::class, $this->isCallable());
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new DecisionDocumentAdapterRegistrar())->register(context: $context);

		$this->assertSame([ArchivalAdapterInterface::class => OpenRegisterArchivalAdapter::class], $aliases);
	}//end testOnlyArchivalIsBound()

	/**
	 * The grant decision service is built with the subsidie package's decision kind as its moves.
	 *
	 * @return void
	 */
	public function testTheGrantDecisionServiceGetsTheMovesThePackageDeclares(): void {
		$factory = null;
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $closure) use (&$factory): void {
				$factory = $closure;
			}
		);
		(new DecisionDocumentAdapterRegistrar())->register(context: $context);

		$bound = [
			SettingsService::class => $this->createMock(SettingsService::class),
			GrantService::class => $this->createMock(GrantService::class),
			IUserSession::class => $this->createMock(IUserSession::class),
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			DecisionDocumentLifecycle::class => BareDecisionDocumentLifecycle::make(),
			TermTimerService::class => $this->createMock(TermTimerService::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $bound[$id]);

		$service = $factory($container);

		$this->assertInstanceOf(GrantDecisionService::class, $service);
		$moves = (new ReflectionProperty(GrantDecisionService::class, 'moves'))->getValue($service);
		$this->assertInstanceOf(PackageKindMoves::class, $moves);
		$this->assertSame('signed', $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => 'marieke']));
		$this->assertSame('draft', $moves->storedStatusOf(decision: ['status' => 'draft']));
	}//end testTheGrantDecisionServiceGetsTheMovesThePackageDeclares()
}//end class
