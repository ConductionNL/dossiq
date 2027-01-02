<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\ReferenceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A reference stored as a bare id or as an expanded object names the same id.
 *
 * @covers \OCA\Dossiq\Service\Support\ReferenceId
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class ReferenceIdStoredIdTest extends TestCase {
	/**
	 * The references and the id each names.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function references(): array {
		return [
			'a bare id, trimmed' => [' st-1 ', 'st-1'],
			'an integer id' => [42, '42'],
			'an object with an id' => [['id' => 'ct-1', '@self' => ['id' => 'other']], 'ct-1'],
			'an object with only its stored id' => [['@self' => ['id' => ' ct-2 ']], 'ct-2'],
			'an object without an id' => [['name' => 'x'], ''],
			'nothing' => [null, ''],
			'an empty string' => ['', ''],
		];
	}//end references()

	/**
	 * Each reference gives the id it names.
	 *
	 * @param mixed  $value    The reference.
	 * @param string $expected The id.
	 *
	 * @return void
	 */
	#[DataProvider('references')]
	public function testTheStoredIdIsRead(mixed $value, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new ReferenceId())->storedIdOf(value: $value));
	}//end testTheStoredIdIsRead()

	/**
	 * A uuid key is not read, unlike idOf(): the stored id comes from `@self`.
	 *
	 * @return void
	 */
	public function testAUuidKeyIsNotTheStoredId(): void {
		$this->assertSame(expected: '', actual: (new ReferenceId())->storedIdOf(value: ['uuid' => 'u-1']));
		$this->assertSame(expected: 'u-1', actual: (new ReferenceId())->idOf(value: ['uuid' => 'u-1']));
	}//end testAUuidKeyIsNotTheStoredId()
}//end class
