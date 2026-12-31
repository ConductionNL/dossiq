<?php

/**
 * DeclaredClassificationLevels read-from-declaration tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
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
 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md#3.4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\DeclaredClassificationLevels;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The classification levels, read from the shipped informatieobject declaration.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\DeclaredClassificationLevels::class)]
class DeclaredClassificationLevelsCoverageTest extends TestCase {

	/**
	 * Forget the levels any earlier test read, so this one reads the declaration.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		(new ReflectionProperty(DeclaredClassificationLevels::class, 'levels'))->setValue(null, null);
	}//end setUp()

	/**
	 * The levels come from the declaration lowest first, and are kept after the first read.
	 *
	 * @return void
	 */
	public function testTheLevelsAreReadLowestFirstAndKept(): void {
		$levels = new DeclaredClassificationLevels();

		$ordered = $levels->ordered();
		$this->assertSame(expected: 'openbaar', actual: $ordered[0]);
		$this->assertSame(expected: 'zeer_geheim', actual: $ordered[array_key_last($ordered)]);
		$this->assertSame(expected: array_keys($ordered), actual: range(0, count($ordered) - 1));
		$this->assertContains(needle: 'zaakvertrouwelijk', haystack: $ordered);

		$kept = (new ReflectionProperty(DeclaredClassificationLevels::class, 'levels'))->getValue();
		$this->assertSame(expected: $ordered, actual: $kept);
		$this->assertSame(expected: $ordered, actual: (new DeclaredClassificationLevels())->ordered());
	}//end testTheLevelsAreReadLowestFirstAndKept()

	/**
	 * A declared level is known and anything else is not.
	 *
	 * @return void
	 */
	public function testHasKnowsOnlyTheDeclaredLevels(): void {
		$levels = new DeclaredClassificationLevels();

		$this->assertTrue(condition: $levels->has(level: 'geheim'));
		$this->assertFalse(condition: $levels->has(level: 'GEHEIM'));
		$this->assertFalse(condition: $levels->has(level: 'top'));
	}//end testHasKnowsOnlyTheDeclaredLevels()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An unreadable declaration is refused, and no levels are kept.
	 *
	 * @return void
	 */
	public function testAnUnreadableDeclarationIsRefused(): void {
		FunctionShadow::override('file_get_contents', static fn (): bool => false);

		try {
			(new DeclaredClassificationLevels())->ordered();
			$this->fail('an unreadable declaration was not refused');
		} catch (\RuntimeException $e) {
			$this->assertSame(expected: 'The informatieobject schema declares no classification levels', actual: $e->getMessage());
		}

		$this->assertNull((new ReflectionProperty(DeclaredClassificationLevels::class, 'levels'))->getValue());
	}//end testAnUnreadableDeclarationIsRefused()
}//end class
