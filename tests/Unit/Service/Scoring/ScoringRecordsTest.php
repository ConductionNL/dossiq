<?php

/**
 * Tests for ScoringRecords.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use OCA\Dossiq\Service\Scoring\ScoringRecords;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * Who on a case scores its submissions, read from the board tender's roles.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class ScoringRecordsTest extends TestCase {

	private const BOARD_TENDER = 'd3d3ce16-beec-55ad-a111-8b354098add2';

	private const PACKAGE = __DIR__ . '/../../../../lib/Settings/packages/aanbesteding/';

	/**
	 * Records over a store that answers the given rows per schema, filtered on
	 * the equality filters it is asked for.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $bySchema Rows per schema.
	 *
	 * @return ScoringRecords The records.
	 */
	private function records(array $bySchema): ScoringRecords {
		$store = new class ($bySchema) {
			/**
			 * Constructor.
			 *
			 * @param array<string, array<int, array<string, mixed>>> $bySchema Rows per schema.
			 */
			public function __construct(private array $bySchema) {
			}

			/**
			 * The rows matching every filter but the register.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function findAll(array $query): array {
				$filters = $query['filters'];
				$rows    = ($this->bySchema[$filters['schema']] ?? []);
				unset($filters['schema'], $filters['register']);

				return array_values(
					array_filter(
						$rows,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $field => $value) {
								if ((string)($row[$field] ?? '') !== (string)$value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);

		return new ScoringRecords(settings: $settings);
	}//end records()

	/**
	 * The board's Wie: three Beoordelaars and a buyer; only the role type that
	 * scores submissions counts, each person once.
	 *
	 * @return void
	 */
	public function testTheHoldersOfAScoringRoleAreTheEvaluators(): void {
		$types = json_decode((string)file_get_contents(self::PACKAGE . 'case-type.json'), true)['roleTypes'];
		$roles = json_decode((string)file_get_contents(self::PACKAGE . 'examples/62-board-people.json'), true)['rows'];
		// The same evaluator holding the role twice is still one evaluator.
		$roles[] = (['id' => 'dup'] + $roles[1]);

		$records = $this->records(bySchema: ['role' => $roles, 'roleType' => $types]);

		$this->assertSame(['sanne', 'joris', 'anneke'], $records->scoringParticipants(caseId: self::BOARD_TENDER));
		$this->assertSame([], $records->scoringParticipants(caseId: 'another-case'));
	}//end testTheHoldersOfAScoringRoleAreTheEvaluators()

	/**
	 * A case type that declares no scoring role waits for nobody.
	 *
	 * @return void
	 */
	public function testNoScoringRoleTypeMeansNoEvaluators(): void {
		$types = array_map(
			static fn (array $type): array => array_diff_key($type, ['scoresSubmissions' => true]),
			json_decode((string)file_get_contents(self::PACKAGE . 'case-type.json'), true)['roleTypes']
		);
		$roles = json_decode((string)file_get_contents(self::PACKAGE . 'examples/62-board-people.json'), true)['rows'];

		$this->assertSame([], $this->records(bySchema: ['role' => $roles, 'roleType' => $types])->scoringParticipants(caseId: self::BOARD_TENDER));
	}//end testNoScoringRoleTypeMeansNoEvaluators()
}//end class
