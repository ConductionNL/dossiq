<?php

/**
 * RepairSchema search tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Repair\Support\RepairSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One search over the schema passes the filters through with the register and schema.
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\RepairSchema::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class RepairSchemaCoverageTest extends TestCase {

	/**
	 * A search hands the filters, register and schema to the object service and answers its rows.
	 *
	 * @return void
	 */
	public function testSearchPassesTheFiltersAndAnswersTheRows(): void {
		$objects = new class {
			/**
			 * The queries asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * The rows.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return [['id' => 'r1', 'caseType' => 'ct-1']];
			}
		};

		$schema         = new RepairSchema(objectService: $objects, register: '5');
		$schema->schema = '7';

		self::assertSame(expected: [['id' => 'r1', 'caseType' => 'ct-1']], actual: $schema->search(filters: ['caseType' => 'ct-1', '_limit' => 10]));
		self::assertSame(
			expected: [['caseType' => 'ct-1', '_limit' => 10, '@self' => ['register' => 5, 'schema' => 7]]],
			actual: $objects->queries
		);
	}//end testSearchPassesTheFiltersAndAnswersTheRows()
}//end class
