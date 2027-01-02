<?php

/**
 * Tests for the package declarations.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Package
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Package;

use DateTimeImmutable;
use OCA\Dossiq\Service\Package\PackageDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A package answers for the tables and formats its case type declares.
 */
#[CoversClass(PackageDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Numbering\DeclaredNumberFormat::class)]
#[UsesClass(\OCA\Dossiq\Service\Package\DeclaredCaseTypeValue::class)]
#[UsesClass(\OCA\Dossiq\Service\Status\DeclaredTransitionTable::class)]
final class PackageDeclarationsTest extends TestCase {

	/**
	 * The subsidie package hands out its status table.
	 *
	 * @return void
	 */
	public function testTransitionsReadTheDeclaredTable(): void {
		$table = (new PackageDeclarations(package: 'subsidie'))->transitions(key: 'applicationStatusMoves');

		$this->assertTrue(condition: $table->allows(from: 'received', to: 'in_assessment'));
		$this->assertFalse(condition: $table->allows(from: 'received', to: 'granted'));
	}//end testTransitionsReadTheDeclaredTable()

	/**
	 * The subsidie package declares a 13 week decision term.
	 *
	 * @return void
	 */
	public function testWholeNumberReadsTheDeclaredTerm(): void {
		$this->assertSame(expected: 13, actual: (new PackageDeclarations(package: 'subsidie'))->wholeNumber(key: 'decisionTermWeeks'));
	}//end testWholeNumberReadsTheDeclaredTerm()

	/**
	 * A number the package does not declare is refused, not guessed.
	 *
	 * @return void
	 */
	public function testMissingNumberIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		(new PackageDeclarations(package: 'subsidie'))->wholeNumber(key: 'noSuchNumber');
	}//end testMissingNumberIsRefused()

	/**
	 * The subsidie package hands out its decision number format.
	 *
	 * @return void
	 */
	public function testNumberFormatReadsTheDeclaredFormat(): void {
		$format = (new PackageDeclarations(package: 'subsidie'))->numberFormat(key: 'decisionNumberFormat');

		$this->assertSame(expected: 'SUB-2027-000007', actual: $format->number(sequence: 7, now: new DateTimeImmutable('2027-01-02')));
	}//end testNumberFormatReadsTheDeclaredFormat()
}//end class
