<?php

/**
 * SystemOperationTest
 *
 * One write runs inside OpenRegister's SystemOperationContext when the class
 * exists, and plainly when it does not; a failing write reaches the caller
 * either way. Each test runs in its own process, so whether the context class
 * exists is decided per test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\SystemOperation;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

/**
 * Where one write runs.
 */
class SystemOperationTest extends TestCase {

	/**
	 * Inside OpenRegister the write runs once, as a system operation.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testInsideOpenRegisterTheWriteRunsAsTheSystem(): void {
		self::defineSystemOperationContext();
		$context = 'OCA\\OpenRegister\\Service\\SystemOperationContext';
		$inside = [];

		(new SystemOperation())->run(
			static function () use (&$inside, $context): void {
				$inside[] = $context::$active;
			}
		);

		self::assertSame(expected: [true], actual: $inside);
		self::assertSame(expected: 1, actual: $context::$runs);
	}//end testInsideOpenRegisterTheWriteRunsAsTheSystem()

	/**
	 * isActive() answers whether a system operation is running, and false without OpenRegister's context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[RunInSeparateProcess]
	public function testIsActiveOnlyInsideASystemOperation(): void {
		self::assertFalse(condition: (new SystemOperation())->isActive(), message: 'Without OpenRegister there is no system operation.');
		self::defineSystemOperationContext();
		$inside = [];

		(new SystemOperation())->run(
			static function () use (&$inside): void {
				$inside[] = (new SystemOperation())->isActive();
			}
		);

		self::assertSame(expected: [true], actual: $inside);
		self::assertFalse(condition: (new SystemOperation())->isActive());
	}//end testIsActiveOnlyInsideASystemOperation()

	/**
	 * Without OpenRegister's context class the write runs once, plainly.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutTheContextTheWriteRunsPlainly(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		$runs = 0;

		(new SystemOperation())->run(
			static function () use (&$runs): void {
				$runs++;
			}
		);

		self::assertSame(expected: 1, actual: $runs);
	}//end testWithoutTheContextTheWriteRunsPlainly()

	/**
	 * A failing write reaches the caller, with and without the context.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAFailingWriteIsNotSwallowed(): void {
		$fail = static function (): void {
			throw new RuntimeException('refused');
		};

		foreach ([false, true] as $withContext) {
			if ($withContext === true) {
				self::defineSystemOperationContext();
			}

			try {
				(new SystemOperation())->run($fail);
				self::fail(message: 'the failure must reach the caller');
			} catch (RuntimeException $e) {
				self::assertSame(expected: 'refused', actual: $e->getMessage());
			}
		}
	}//end testAFailingWriteIsNotSwallowed()

	/**
	 * With OpenRegister's contract published, the write runs through the injected service.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheContractRunsTheWriteAndAnswersIsActive(): void {
		$service = self::defineContract();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(SystemOperation::CONTRACT)->willReturn($service);
		$operation = new SystemOperation(container: $container);
		$inside = [];

		self::assertFalse(condition: $operation->isActive());
		$operation->run(
			static function () use (&$inside, $operation): void {
				$inside[] = $operation->isActive();
			}
		);

		self::assertSame(expected: [true], actual: $inside);
		self::assertSame(expected: 1, actual: $service->runs);
		self::assertFalse(condition: $operation->isActive());
	}//end testTheContractRunsTheWriteAndAnswersIsActive()

	/**
	 * The contract wins over a static class, and an instance-method class is never called statically.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheContractIsPreferredOverTheStaticClass(): void {
		self::defineSystemOperationContext();
		$service = self::defineContract();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($service);

		(new SystemOperation(container: $container))->run(static function (): void {
		});

		self::assertSame(expected: 1, actual: $service->runs);
		$context = 'OCA\\OpenRegister\\Service\\SystemOperationContext';
		self::assertSame(expected: 0, actual: $context::$runs);
	}//end testTheContractIsPreferredOverTheStaticClass()

	/**
	 * A container that cannot hand out the contract falls back to the plain write.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAContainerWithoutTheServiceFallsBackToThePlainWrite(): void {
		self::defineContract();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(
			new class ('absent') extends \RuntimeException implements NotFoundExceptionInterface {
			}
		);
		$runs = 0;
		$operation = new SystemOperation(container: $container);

		$operation->run(
			static function () use (&$runs): void {
				$runs++;
			}
		);

		self::assertSame(expected: 1, actual: $runs);
		self::assertFalse(condition: $operation->isActive());
	}//end testAContainerWithoutTheServiceFallsBackToThePlainWrite()

	/**
	 * Without the contract interface the container is never asked.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutTheContractTheContainerIsNotAsked(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$runs = 0;

		(new SystemOperation(container: $container))->run(
			static function () use (&$runs): void {
				$runs++;
			}
		);

		self::assertSame(expected: 1, actual: $runs);
	}//end testWithoutTheContractTheContainerIsNotAsked()

	/**
	 * Define a stand-in for OpenRegister's SystemOperationContextInterface and return an implementation.
	 *
	 * @return object The implementation, with a public $runs counter.
	 */
	private static function defineContract(): object {
		eval(
			'namespace OCA\\OpenRegister\\Kernel\\Contracts;'
			. 'interface SystemOperationContextInterface {'
			. 'public function run(callable $operation);'
			. 'public function isActive(): bool; }'
		);

		return eval(
			'return new class implements \\OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface {'
			. 'public int $runs = 0; private int $depth = 0;'
			. 'public function isActive(): bool { return $this->depth > 0; }'
			. 'public function run(callable $operation) { $this->runs++; $this->depth++;'
			. 'try { return $operation(); } finally { $this->depth--; } } };'
		);
	}//end defineContract()

	/**
	 * Define a stand-in for OpenRegister's SystemOperationContext.
	 *
	 * @return void
	 */
	private static function defineSystemOperationContext(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static int $runs = 0;'
			. 'public static bool $active = false;'
			. 'public static function isActive(): bool { return self::$active; }'
			. 'public static function run(callable $write): mixed {'
			. 'self::$runs++; self::$active = true;'
			. 'try { return $write(); } finally { self::$active = false; } } }'
		);
	}//end defineSystemOperationContext()
}//end class
