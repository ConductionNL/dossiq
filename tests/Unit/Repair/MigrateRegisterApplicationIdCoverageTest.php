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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The repair step names what it moves.
 *
 * @covers \OCA\Dossiq\Repair\MigrateRegisterApplicationId
 */
class MigrateRegisterApplicationIdCoverageTest extends TestCase {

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
