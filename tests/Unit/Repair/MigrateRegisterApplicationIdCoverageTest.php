<?php

/**
 * MigrateRegisterApplicationId name test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\MigrateRegisterApplicationId;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The repair step names what it moves.
 */
#[CoversClass(\OCA\Dossiq\Repair\MigrateRegisterApplicationId::class)]
class MigrateRegisterApplicationIdCoverageTest extends TestCase {

	/**
	 * Put every shadowed function back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without OpenRegister's migrator the step says it skips, and asks the container for nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheMigratorItSaysItSkips(): void {
		FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === 'OCA\\OpenRegister\\Service\\SchemaApplicationMigrator' ? false : \class_exists($class, $autoload)));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'OpenRegister\'s SchemaApplicationMigrator is not available; skipping the procest -> dossiq application migration.'
		);
		$output->expects($this->never())->method('warning');

		(new MigrateRegisterApplicationId(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run(output: $output);
	}//end testWithoutTheMigratorItSaysItSkips()

	/**
	 * The step's name says what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new MigrateRegisterApplicationId(
			container: $this->createMock(originalClassName: ContainerInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		self::assertSame(expected: 'Move the Dossiq register and schemas onto the dossiq application id', actual: $step->getName());
	}//end testName()
}//end class
