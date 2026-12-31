<?php

/**
 * CastArray turns arrays, serialisable objects, plain objects and JSON strings into arrays.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use JsonSerializable;
use OCA\Dossiq\Service\Support\CastArray;
use PHPUnit\Framework\TestCase;
use stdClass;

class CastArrayTest extends TestCase {

	public function testAnArrayIsReturnedAsItIs(): void {
		$this->assertSame(['a' => 1], (new CastArray())->toArray(['a' => 1]));
	}

	public function testAJsonSerializableObjectUsesItsSerialisation(): void {
		$object = new class implements JsonSerializable {
			public string $hidden = 'property';

			public function jsonSerialize(): array {
				return ['id' => 'x'];
			}
		};

		$this->assertSame(['id' => 'x'], (new CastArray())->toArray($object));
	}

	public function testAPlainObjectIsCastToItsProperties(): void {
		$object = new stdClass();
		$object->id = 'y';

		$this->assertSame(['id' => 'y'], (new CastArray())->toArray($object));
	}

	public function testScalarsAndNullGiveAnEmptyArray(): void {
		$cast = new CastArray();

		$this->assertSame([], $cast->toArray('text'));
		$this->assertSame([], $cast->toArray(null));
		$this->assertSame([], $cast->toArray(4));
	}

	public function testDecodedReadsAJsonStringAndGivesEmptyForBrokenJson(): void {
		$cast = new CastArray();

		$this->assertSame(['a' => 1], $cast->decoded('{"a":1}'));
		$this->assertSame([], $cast->decoded('{broken'));
		$this->assertSame(['a' => 2], $cast->decoded(['a' => 2]));
	}
}
