<?php

/**
 * SerialisedResult unit tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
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

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use JsonSerializable;
use OCA\Dossiq\Service\Support\SerialisedResult;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[CoversTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class SerialisedResultTest extends TestCase {

	/**
	 * An array is its own row; a serialisable object is its array.
	 *
	 * @return void
	 */
	public function testRowOfReadsArraysAndSerialisableObjects(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'abc'];
			}//end jsonSerialize()
		};

		self::assertSame(expected: ['a' => 1], actual: (new SerialisedResult())->rowOf(value: ['a' => 1]));
		self::assertSame(expected: ['id' => 'abc'], actual: (new SerialisedResult())->rowOf(value: $entity));
	}//end testRowOfReadsArraysAndSerialisableObjects()

	/**
	 * Anything else is no row: null from rowOf, an empty array from arrayOf.
	 *
	 * @return void
	 */
	public function testWhatIsNoRowIsNullOrEmpty(): void {
		$scalarSerialiser = new class implements JsonSerializable {
			/**
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'scalar';
			}//end jsonSerialize()
		};

		self::assertNull(actual: (new SerialisedResult())->rowOf(value: 'text'));
		self::assertNull(actual: (new SerialisedResult())->rowOf(value: new \stdClass()));
		self::assertNull(actual: (new SerialisedResult())->rowOf(value: $scalarSerialiser));
		self::assertSame(expected: [], actual: (new SerialisedResult())->arrayOf(value: null));
		self::assertSame(expected: [], actual: (new SerialisedResult())->arrayOf(value: $scalarSerialiser));
		self::assertSame(expected: ['b' => 2], actual: (new SerialisedResult())->arrayOf(value: ['b' => 2]));
	}//end testWhatIsNoRowIsNullOrEmpty()

	/**
	 * Both readings are instance methods, so no caller reaches them statically.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testBothReadingsAreInstanceMethods(): void {
		foreach (['rowOf', 'arrayOf'] as $method) {
			$reflection = new \ReflectionMethod(objectOrMethod: SerialisedResult::class, method: $method);
			self::assertFalse(condition: $reflection->isStatic(), message: $method.' is static');
		}
	}//end testBothReadingsAreInstanceMethods()
}//end class
