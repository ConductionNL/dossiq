<?php

/**
 * ReferencedUuid and CastArray: reading ids and arrays out of loosely-typed values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\CastArray;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A reference is a string or a row; anything else references nothing. Any value casts to an array.
 */
#[CoversClass(ReferencedUuid::class)]
#[CoversClass(CastArray::class)]
final class ReferencedUuidAndCastArrayTest extends TestCase {

	public function testADossierReferenceIsReadFromTheFirstStringKeyInOrder(): void {
		$this->assertSame(expected: 'u-1', actual: (new ReferencedUuid())->inDossierReference(value: ' u-1 '));
		$this->assertSame(expected: 'id-1', actual: (new ReferencedUuid())->inDossierReference(value: ['uuid' => 'u-1', 'id' => ' id-1 ']));
		$this->assertSame(expected: 'u-1', actual: (new ReferencedUuid())->inDossierReference(value: ['id' => 7, 'uuid' => 'u-1']));
		$this->assertSame(expected: 'c-1', actual: (new ReferencedUuid())->inDossierReference(value: ['case' => 'c-1', 'target' => 't-1']));
		$this->assertSame(expected: 't-1', actual: (new ReferencedUuid())->inDossierReference(value: ['target' => 't-1']));
		$this->assertSame(expected: '', actual: (new ReferencedUuid())->inDossierReference(value: ['name' => 'x']));
		$this->assertSame(expected: '', actual: (new ReferencedUuid())->inDossierReference(value: 42));
		$this->assertSame(expected: '', actual: (new ReferencedUuid())->inDossierReference(value: null));
	}//end testADossierReferenceIsReadFromTheFirstStringKeyInOrder()

	public function testAPlainReferenceReadsOnlyTheId(): void {
		$this->assertSame(expected: 'x-1', actual: (new ReferencedUuid())->inReference(value: ' x-1 '));
		$this->assertSame(expected: 'id-1', actual: (new ReferencedUuid())->inReference(value: ['id' => ' id-1 ', 'uuid' => 'u-1']));
		$this->assertSame(expected: '', actual: (new ReferencedUuid())->inReference(value: ['uuid' => 'u-1']));
		$this->assertSame(expected: '', actual: (new ReferencedUuid())->inReference(value: 1.5));
	}//end testAPlainReferenceReadsOnlyTheId()

	public function testAnyValueCastsToAnArray(): void {
		$this->assertSame(expected: ['a' => 1], actual: (new CastArray())->toArray(value: ['a' => 1]));
		$this->assertSame(expected: ['b' => 2], actual: (new CastArray())->toArray(value: new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['b' => 2];
			}
		}));
		$object = new \stdClass();
		$object->c = 3;
		$this->assertSame(expected: ['c' => 3], actual: (new CastArray())->toArray(value: $object));
		$this->assertSame(expected: [], actual: (new CastArray())->toArray(value: 'text'));
		$this->assertSame(expected: [], actual: (new CastArray())->toArray(value: null));
	}//end testAnyValueCastsToAnArray()

	/**
	 * A stored JSON string decodes to its array; an array passes as it is; text that is no JSON list is empty.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 *
	 * @return void
	 */
	public function testAStoredJsonStringDecodesToItsArray(): void {
		$this->assertSame(expected: [['type' => 'call']], actual: (new CastArray())->decoded(value: '[{"type":"call"}]'));
		$this->assertSame(expected: ['k' => 1], actual: (new CastArray())->decoded(value: ['k' => 1]));
		$this->assertSame(expected: [], actual: (new CastArray())->decoded(value: ''));
		$this->assertSame(expected: [], actual: (new CastArray())->decoded(value: 'not json'));
		$this->assertSame(expected: [], actual: (new CastArray())->decoded(value: null));
	}//end testAStoredJsonStringDecodesToItsArray()
}//end class
