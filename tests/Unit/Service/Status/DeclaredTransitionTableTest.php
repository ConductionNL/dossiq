<?php

/**
 * Tests for the declared transition table.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Status
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Status;

use OCA\Dossiq\Service\Status\DeclaredTransitionTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The table a package declares answers which moves are allowed.
 */
#[CoversClass(DeclaredTransitionTable::class)]
final class DeclaredTransitionTableTest extends TestCase {

	/**
	 * The subsidie package's table lets a received application enter assessment and nothing further.
	 *
	 * @return void
	 */
	public function testSubsidiePackageDeclaresTheApplicationMoves(): void {
		$table = new DeclaredTransitionTable(package: 'subsidie', key: 'applicationStatusMoves');

		$this->assertTrue(condition: $table->allows(from: 'received', to: 'in_assessment'));
		$this->assertTrue(condition: $table->allows(from: 'decision_prepared', to: 'granted'));
		$this->assertFalse(condition: $table->allows(from: 'received', to: 'granted'));
		$this->assertFalse(condition: $table->allows(from: 'granted', to: 'in_assessment'));
		$this->assertFalse(condition: $table->allows(from: 'rejected', to: 'granted'));
		$this->assertSame(
			expected: ['received', 'in_assessment', 'assessed', 'decision_prepared', 'granted', 'rejected', 'withdrawn'],
			actual: $table->statuses()
		);
	}//end testSubsidiePackageDeclaresTheApplicationMoves()

	/**
	 * A status the table does not name is unknown and moves nowhere.
	 *
	 * @return void
	 */
	public function testAnUnknownStatusIsNotKnownAndMovesNowhere(): void {
		$directory = sys_get_temp_dir() . '/declared-table-' . bin2hex(string: random_bytes(length: 4));
		mkdir(directory: $directory . '/demo', permissions: 0777, recursive: true);
		file_put_contents(
			filename: $directory . '/demo/case-type.json',
			data: json_encode(value: ['caseType' => ['moves' => ['open' => ['closed'], 'closed' => []]]])
		);
		$table = new DeclaredTransitionTable(package: 'demo', key: 'moves', directory: $directory);

		$this->assertTrue(condition: $table->knows(status: 'open'));
		$this->assertTrue(condition: $table->knows(status: 'closed'));
		$this->assertFalse(condition: $table->knows(status: 'onzin'));
		$this->assertFalse(condition: $table->allows(from: 'onzin', to: 'open'));
		$this->assertTrue(condition: $table->allows(from: 'open', to: 'closed'));
		$this->assertFalse(condition: $table->allows(from: 'closed', to: 'open'));

		unlink(filename: $directory . '/demo/case-type.json');
		rmdir(directory: $directory . '/demo');
		rmdir(directory: $directory);
	}//end testAnUnknownStatusIsNotKnownAndMovesNowhere()

	/**
	 * A package that is not shipped is refused by name.
	 *
	 * @return void
	 */
	public function testAMissingPackageIsRefusedByName(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'There is no nonexistent package.');

		(new DeclaredTransitionTable(package: 'nonexistent', key: 'applicationStatusMoves'))->statuses();
	}//end testAMissingPackageIsRefusedByName()

	/**
	 * A package without the requested table is refused by name.
	 *
	 * @return void
	 */
	public function testAMissingTableIsRefusedByName(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The subsidie package declares no missingMoves table.');

		(new DeclaredTransitionTable(package: 'subsidie', key: 'missingMoves'))->allows(from: 'a', to: 'b');
	}//end testAMissingTableIsRefusedByName()
}//end class
