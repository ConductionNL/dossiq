<?php

/**
 * EngineInboxQuery engine resolution tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineInboxQuery;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../../Support/function-shadows.php';

#[CoversClass(\OCA\Dossiq\Service\Task\EngineInboxQuery::class)]
#[UsesClass(\OCA\Dossiq\Service\Task\InboxCriteria::class)]
class EngineInboxQueryResolutionTest extends TestCase {

	/**
	 * Without OpenRegister the container is never asked and the read is empty, saying why.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheContainerIsNotAsked(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->expects(self::atLeastOnce())->method('isOpenRegisterAvailable')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$logger->expects(self::never())->method('error');

		$query = new EngineInboxQuery(settings: $settings, container: $container, logger: $logger);

		self::assertSame([], $query->rows(criteria: [], limit: 10, failure: ['unused', []]));
		self::assertSame('the task engine is not available', $query->lastError());
		self::assertSame(0, $query->total(criteria: [], failure: ['unused', []]));
	}//end testWithoutOpenRegisterTheContainerIsNotAsked()

	/**
	 * An OpenRegister whose inbox service is absent or cannot be built is the same: no engine.
	 *
	 * @return void
	 */
	public function testAnOpenRegisterWithoutAUsableInboxServiceIsNoEngine(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		$query = new EngineInboxQuery(settings: $settings, container: $container, logger: $this->createMock(LoggerInterface::class));

		self::assertSame([], $query->rows(criteria: [], limit: 10, failure: ['unused', []]));
		self::assertSame('the task engine is not available', $query->lastError());
	}//end testAnOpenRegisterWithoutAUsableInboxServiceIsNoEngine()

	/**
	 * With OpenRegister's inbox service installed, the container's instance is the engine; one it cannot build is none.
	 *
	 * @return void
	 */
	public function testAnInstalledInboxServiceIsTakenFromTheContainer(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$inbox = new class {
			/**
			 * One page of the inbox.
			 *
			 * @param object      $criteria The criteria.
			 * @param object|null $page     The page.
			 *
			 * @return array<string, mixed>
			 */
			public function inbox(object $criteria, ?object $page = null): array {
				return ['results' => [['id' => 't-1']], 'total' => 7];
			}
		};
		$built = $this->createMock(ContainerInterface::class);
		$built->expects(self::exactly(2))->method('get')->with('OCA\OpenRegister\Service\Task\TaskInboxService')->willReturn($inbox);
		$broken = $this->createMock(ContainerInterface::class);
		$broken->expects(self::once())->method('get')->willThrowException(new RuntimeException('not registered'));
		$logger = $this->createMock(LoggerInterface::class);
		$withEngine = new EngineInboxQuery(settings: $settings, container: $built, logger: $logger);
		$withoutEngine = new EngineInboxQuery(settings: $settings, container: $broken, logger: $logger);

		[$rows, $total, $none] = FunctionShadow::with(
			'class_exists',
			static fn (string $class): bool => $class === 'OCA\OpenRegister\Service\Task\TaskInboxService' || \class_exists($class),
			static fn (): array => [
				$withEngine->rows(criteria: ['uid' => 'jan'], limit: 10, failure: ['unused', []]),
				$withEngine->total(criteria: ['uid' => 'jan'], failure: ['unused', []]),
				$withoutEngine->rows(criteria: ['uid' => 'jan'], limit: 10, failure: ['unused', []]),
			]
		);

		self::assertSame([['id' => 't-1']], $rows);
		self::assertSame(7, $total);
		self::assertSame('', $withEngine->lastError());
		self::assertSame([], $none);
		self::assertSame('the task engine is not available', $withoutEngine->lastError());
	}//end testAnInstalledInboxServiceIsTakenFromTheContainer()
}//end class
