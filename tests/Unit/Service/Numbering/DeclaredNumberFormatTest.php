<?php

/**
 * Tests for the declared number format.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Numbering
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Numbering;

use DateTimeImmutable;
use OCA\Dossiq\Service\Numbering\DeclaredNumberFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The format a package declares decides how a running number is written.
 */
#[CoversClass(DeclaredNumberFormat::class)]
#[UsesClass(\OCA\Dossiq\Service\Package\DeclaredCaseTypeValue::class)]
final class DeclaredNumberFormatTest extends TestCase {

	/**
	 * The subsidie package writes SUB, the year and a six digit sequence.
	 *
	 * @return void
	 */
	public function testSubsidiePackageFormatsTheDecisionNumber(): void {
		$format = new DeclaredNumberFormat(package: 'subsidie', key: 'decisionNumberFormat');
		$now = new DateTimeImmutable('2026-03-01');

		$this->assertSame(expected: 'SUB-2026-000042', actual: $format->number(sequence: 42, now: $now));
		$this->assertSame(expected: 'SUB-2026-000001', actual: $format->number(sequence: 0, now: $now));
	}//end testSubsidiePackageFormatsTheDecisionNumber()

	/**
	 * A package without the format is refused, not guessed.
	 *
	 * @return void
	 */
	public function testMissingFormatIsRefused(): void {
		$format = new DeclaredNumberFormat(package: 'subsidie', key: 'noSuchFormat');

		$this->expectException(exception: RuntimeException::class);
		$format->number(sequence: 1);
	}//end testMissingFormatIsRefused()

	/**
	 * A package that does not exist is refused.
	 *
	 * @return void
	 */
	public function testMissingPackageIsRefused(): void {
		$format = new DeclaredNumberFormat(package: 'nope', key: 'decisionNumberFormat');

		$this->expectException(exception: RuntimeException::class);
		$format->number(sequence: 1);
	}//end testMissingPackageIsRefused()
}//end class
