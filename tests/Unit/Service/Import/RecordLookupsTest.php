<?php

/**
 * A record import's declared lookups: a reference becomes the referenced object's field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Import
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Import;

use OCA\Dossiq\Service\Import\RecordLookups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Import\RecordLookups::class)]
class RecordLookupsTest extends TestCase {

	/**
	 * A reference by uuid or slug takes the looked-up field; a missing one takes nothing; each schema is read once.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 *
	 * @return void
	 */
	public function testAReferenceByUuidOrSlugTakesTheLookedUpField(): void {
		$reads = [];
		$list = static function (string $register, string $schema) use (&$reads): array {
			$reads[] = $register.'/'.$schema;

			return [
				['id' => 'cat-1', '@self' => ['slug' => 'bejegening'], 'name' => 'Bejegening', 'label' => 'B'],
				['id' => 'cat-2', 'name' => ''],
			];
		};
		$import = [
			'sourceRegister' => 'dossiq',
			'fields' => [
				['to' => 'properties', 'from' => 'category', 'lookup' => ['schema' => 'complaintCategory']],
				['to' => 'title', 'from' => 'subject'],
			],
		];
		$records = [
			['category' => 'cat-1', 'subject' => 'A'],
			['category' => 'bejegening'],
			['category' => 'cat-2'],
			['category' => 'cat-9'],
			['category' => ['not', 'a', 'reference']],
		];

		$resolved = (new RecordLookups())->resolved(import: $import, records: $records, list: $list);

		self::assertSame(expected: 'Bejegening', actual: $resolved[0]['category']);
		self::assertSame(expected: 'A', actual: $resolved[0]['subject']);
		self::assertSame(expected: 'Bejegening', actual: $resolved[1]['category']);
		self::assertNull(actual: $resolved[2]['category'], message: 'an empty name is no value');
		self::assertNull(actual: $resolved[3]['category'], message: 'a reference to nothing is no value, not a bare uuid');
		self::assertSame(expected: ['not', 'a', 'reference'], actual: $resolved[4]['category']);
		self::assertSame(expected: ['dossiq/complaintCategory'], actual: $reads);
	}//end testAReferenceByUuidOrSlugTakesTheLookedUpField()

	/**
	 * A lookup names its own register and field; a nested from is left alone; no lookup reads nothing.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 *
	 * @return void
	 */
	public function testALookupNamesItsOwnRegisterAndField(): void {
		$reads = [];
		$list = static function (string $register, string $schema) use (&$reads): array {
			$reads[] = $register.'/'.$schema;

			return [['id' => 'd-1', 'title' => 'Burgerzaken']];
		};
		$import = [
			'sourceRegister' => 'dossiq',
			'fields' => [
				['to' => 'properties', 'from' => 'department', 'lookup' => ['register' => 'org', 'schema' => 'department', 'field' => 'title']],
				['to' => 'properties', 'from' => 'nested.ref', 'lookup' => ['schema' => 'department']],
				['to' => 'title', 'from' => 'subject'],
			],
		];

		$resolved = (new RecordLookups())->resolved(import: $import, records: [['department' => 'd-1', 'nested' => ['ref' => 'd-1']]], list: $list);

		self::assertSame(expected: 'Burgerzaken', actual: $resolved[0]['department']);
		self::assertSame(expected: ['ref' => 'd-1'], actual: $resolved[0]['nested']);
		self::assertSame(expected: ['org/department'], actual: $reads);
	}//end testALookupNamesItsOwnRegisterAndField()
}//end class
