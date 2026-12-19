<?php

/**
 * Tests for PackageCapabilities.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/software/page/eupl
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Kernel\Contracts\StoredDecisionTablesInterface;
use OCA\Dossiq\Service\CaseDefinition\PackageCapabilities;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for PackageCapabilities.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */
class PackageCapabilitiesTest extends TestCase {

	/**
	 * The decision-tables requirement is refused when the register does not answer.
	 *
	 * @return void
	 */
	public function testDecisionTableRefusedWhenRegisterThrows(): void {
		$tables = $this->createMock(StoredDecisionTablesInterface::class);
		$tables->method('idOf')->willThrowException(new RuntimeException('no register'));

		$capabilities = new PackageCapabilities($this->createMock(IAppManager::class), $tables);

		$this->assertSame(
			[PackageCapabilities::DECISION_TABLE],
			$capabilities->missing(requires: [PackageCapabilities::DECISION_TABLE])
		);
	}//end testDecisionTableRefusedWhenRegisterThrows()

	/**
	 * Without a store the requirement cannot be met.
	 *
	 * @return void
	 */
	public function testDecisionTableRefusedWithoutStore(): void {
		$capabilities = new PackageCapabilities($this->createMock(IAppManager::class));

		$this->assertSame(
			['openregister:decision-table'],
			$capabilities->missing(requires: ['openregister:decision-table'])
		);
	}//end testDecisionTableRefusedWithoutStore()

	/**
	 * The requirement is met when the register answers a read.
	 *
	 * @return void
	 */
	public function testDecisionTableMetWhenRegisterAnswers(): void {
		$tables = $this->createMock(StoredDecisionTablesInterface::class);
		$tables->method('idOf')->willReturn(null);

		$capabilities = new PackageCapabilities($this->createMock(IAppManager::class), $tables);

		$this->assertSame([], $capabilities->missing(requires: [PackageCapabilities::DECISION_TABLE]));
	}//end testDecisionTableMetWhenRegisterAnswers()
}//end class
