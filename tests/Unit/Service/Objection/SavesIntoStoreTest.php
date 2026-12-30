<?php

/**
 * Saving into a store returns the stored record, or the record itself when the save returns nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Objection
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec exclude shared save step; each using bezwaar service carries its own spec
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Objection;

use OCA\Dossiq\Service\Objection\SavesIntoStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Objection\SavesIntoStore::class)]
class SavesIntoStoreTest extends TestCase {

	/**
	 * A service whose save answers $saved, and records what it was handed.
	 *
	 * @param array<string, mixed>|null $saved What the save returns.
	 *
	 * @return object
	 */
	private static function service(?array $saved): object {
		return new class ($saved) {
			use SavesIntoStore;

			public array $handed = [];

			public function __construct(private readonly ?array $saved) {
			}

			public function save(array $store, array $record): array {
				return $this->saveIntoStore(store: $store, record: $record);
			}

			private function saveObjectAsArray(mixed $objectService, mixed $register, mixed $schema, array $object): ?array {
				$this->handed = [$objectService, $register, $schema, $object];
				return $this->saved;
			}
		};
	}

	/**
	 * The store's object service, register and schema are handed to the save with the record.
	 *
	 * @return void
	 */
	public function testTheStoreAndRecordAreHandedToTheSave(): void {
		$service = self::service(saved: ['id' => 'o1', 'title' => 'Bezwaar']);
		$store = ['objectService' => 'os', 'register' => 'dossiq', 'schema' => 'objection'];

		$this->assertSame(['id' => 'o1', 'title' => 'Bezwaar'], $service->save($store, ['title' => 'Bezwaar']));
		$this->assertSame(['os', 'dossiq', 'objection', ['title' => 'Bezwaar']], $service->handed);
	}

	/**
	 * When the save returns nothing, the record itself comes back.
	 *
	 * @return void
	 */
	public function testANullSaveReturnsTheRecord(): void {
		$store = ['objectService' => 'os', 'register' => 'dossiq', 'schema' => 'objection'];

		$this->assertSame(['title' => 'Bezwaar'], self::service(saved: null)->save($store, ['title' => 'Bezwaar']));
	}
}
