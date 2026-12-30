<?php

/**
 * ScoringRecords edge-case unit tests
 *
 * The reads a scoring sheet makes: scorable submissions, an evaluator's and
 * every evaluation, the active formula, award criteria and supplier names,
 * each with the rows the store answers but the record does not match, the
 * query the store is asked, a row read from an entity, and a missing store.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use OCA\Dossiq\Service\Scoring\ScoringRecords;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of ScoringRecords.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Scoring\ScoringRecords::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\ReadsRegisterRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Scoring\ScoringValue::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class ScoringRecordsEdgesTest extends TestCase {

	/**
	 * A store that answers the given rows per schema, whatever the other filters, and records every query.
	 *
	 * @param array<string, array<int, mixed>> $bySchema Rows per schema.
	 *
	 * @return object The store.
	 */
	private function store(array $bySchema): object {
		return new class ($bySchema) {
			/**
			 * The queries asked, in order.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<int, mixed>> $bySchema Rows per schema.
			 */
			public function __construct(private array $bySchema) {
			}

			/**
			 * The rows of the schema in the query.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function findAll(array $query): array {
				$this->queries[] = $query;

				return ($this->bySchema[$query['filters']['schema']] ?? []);
			}
		};
	}//end store()

	/**
	 * Records over the store.
	 *
	 * @param object|null $store The store, or null for no OpenRegister.
	 *
	 * @return ScoringRecords The records.
	 */
	private function records(?object $store): ScoringRecords {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);

		return new ScoringRecords(settings: $settings);
	}//end records()

	/**
	 * Only bids in a scorable state are scored, and the store is asked for the case's bids in the app's register.
	 *
	 * @return void
	 */
	public function testOnlyScorableSubmissionsAreReturned(): void {
		$store = $this->store(
			[
				'bid' => [
					['id' => 'b-1', 'state' => 'admissible'],
					['id' => 'b-2', 'state' => 'withdrawn'],
					['id' => 'b-3', 'state' => 'evaluated'],
					['id' => 'b-4'],
					['id' => 'b-5', 'state' => 'proposed-award'],
				],
			]
		);

		$found = $this->records(store: $store)->scorableSubmissions(caseId: 'case-1');

		$this->assertSame(['b-1', 'b-3', 'b-5'], array_column($found, 'id'));
		$this->assertSame(
			[['filters' => ['register' => 'dossiq', 'schema' => 'bid', 'case' => 'case-1'], 'limit' => 200]],
			$store->queries
		);
	}//end testOnlyScorableSubmissionsAreReturned()

	/**
	 * A row without an id takes the uuid the store gives it; an entity row is read through its object.
	 *
	 * @return void
	 */
	public function testARowWithoutAnIdTakesItsUuid(): void {
		$entity = new class {
			/**
			 * The uuid.
			 *
			 * @return string The uuid.
			 */
			public function getUuid(): string {
				return 'b-entity';
			}

			/**
			 * The object data.
			 *
			 * @return array<string, mixed> The data.
			 */
			public function getObject(): array {
				return ['state' => 'admissible'];
			}
		};
		$store = $this->store(['bid' => [$entity, ['@self' => ['id' => 'b-self'], 'state' => 'evaluated'], ['id' => 'b-own', 'uuid' => 'ignored']]]);

		$this->assertSame(
			[
				['state' => 'admissible', 'id' => 'b-entity'],
				['@self' => ['id' => 'b-self'], 'state' => 'evaluated', 'id' => 'b-self'],
				['id' => 'b-own', 'uuid' => 'ignored'],
			],
			$this->records(store: $store)->submissionsOf(caseId: 'case-1')
		);
	}//end testARowWithoutAnIdTakesItsUuid()

	/**
	 * Without OpenRegister every read is empty.
	 *
	 * @return void
	 */
	public function testNoStoreReadsNothing(): void {
		$records = $this->records(store: null);

		$this->assertSame([], $records->submissionsOf(caseId: 'case-1'));
		$this->assertSame([], $records->evaluationsBy(userId: 'sanne', submissions: [['id' => 'b-1']]));
		$this->assertNull($records->formulaRecord(key: 'linear'));
		$this->assertSame([], $records->criteriaOf(caseId: 'case-1'));
		$this->assertSame([], $records->evaluationsOf(caseId: 'case-1', submissions: [['id' => 'b-1']]));
		$this->assertSame([], $records->supplierNames(ids: ['s-1']));
	}//end testNoStoreReadsNothing()

	/**
	 * The caller's evaluations are keyed by bid; a row for another bid or another evaluator is ignored.
	 *
	 * @return void
	 */
	public function testEvaluationsByKeepOnlyTheCallersOwnPerBid(): void {
		$store = $this->store(
			[
				'evaluation' => [
					['id' => 'e-1', 'bid' => 'b-1', 'evaluator' => 'sanne', 'score' => 7],
					['id' => 'e-2', 'bid' => 'b-1', 'evaluator' => 'joris'],
					['id' => 'e-3', 'bid' => 'b-9', 'evaluator' => 'sanne'],
				],
			]
		);

		$found = $this->records(store: $store)->evaluationsBy(userId: 'sanne', submissions: [['id' => 'b-1'], ['id' => 'b-2']]);

		$this->assertSame(['b-1' => ['id' => 'e-1', 'bid' => 'b-1', 'evaluator' => 'sanne', 'score' => 7]], $found);
		$this->assertSame(
			[
				['filters' => ['register' => 'dossiq', 'schema' => 'evaluation', 'bid' => 'b-1', 'evaluator' => 'sanne'], 'limit' => 200],
				['filters' => ['register' => 'dossiq', 'schema' => 'evaluation', 'bid' => 'b-2', 'evaluator' => 'sanne'], 'limit' => 200],
			],
			$store->queries
		);
	}//end testEvaluationsByKeepOnlyTheCallersOwnPerBid()

	/**
	 * The formula is the first record with the key that is not switched off; none when no such record.
	 *
	 * @return void
	 */
	public function testTheFormulaIsTheFirstActiveRecordWithTheKey(): void {
		$store = $this->store(
			[
				'scoringFormula' => [
					['id' => 'f-1', 'key' => 'other'],
					['id' => 'f-2', 'key' => 'linear', 'active' => false],
					['id' => 'f-3', 'key' => 'linear'],
					['id' => 'f-4', 'key' => 'linear', 'active' => true],
				],
			]
		);
		$records = $this->records(store: $store);

		$this->assertSame(['id' => 'f-3', 'key' => 'linear'], $records->formulaRecord(key: 'linear'));
		$this->assertNull($records->formulaRecord(key: 'missing'));
		$this->assertSame(['register' => 'dossiq', 'schema' => 'scoringFormula', 'key' => 'linear'], $store->queries[0]['filters']);
	}//end testTheFormulaIsTheFirstActiveRecordWithTheKey()

	/**
	 * A criterion of another tender or without a key is left out, the rest keep their order.
	 *
	 * @return void
	 */
	public function testCriteriaAreTheTendersKeyedCriteria(): void {
		$store = $this->store(
			[
				'awardCriterion' => [
					['id' => 'c-1', 'tender' => 'case-1', 'key' => 'price'],
					['id' => 'c-2', 'tender' => 'case-2', 'key' => 'quality'],
					['id' => 'c-3', 'tender' => 'case-1', 'key' => '  '],
					['id' => 'c-4', 'tender' => 'case-1'],
					['id' => 'c-5', 'tender' => 'case-1', 'key' => 'quality'],
				],
			]
		);

		$this->assertSame(['c-1', 'c-5'], array_column($this->records(store: $store)->criteriaOf(caseId: 'case-1'), 'id'));
		$this->assertSame(['register' => 'dossiq', 'schema' => 'awardCriterion', 'tender' => 'case-1'], $store->queries[0]['filters']);
	}//end testCriteriaAreTheTendersKeyedCriteria()

	/**
	 * Every evaluation of the submissions is read per tender (the case and any tender a bid names), each once.
	 *
	 * @return void
	 */
	public function testEvaluationsOfReadEveryTenderAndCountEachOnce(): void {
		$store = $this->store(
			[
				'evaluation' => [
					['id' => 'e-1', 'bid' => 'b-1'],
					['id' => 'e-2', 'bid' => 'b-2'],
					['id' => 'e-3', 'bid' => 'b-9'],
					['id' => 'e-4'],
				],
			]
		);

		$found = $this->records(store: $store)->evaluationsOf(
			caseId: 'case-1',
			submissions: [['id' => 'b-1', 'tender' => 'case-1'], ['id' => 'b-2', 'tender' => ' case-old '], ['id' => 'b-3', 'tender' => '']]
		);

		// Both tenders answer the same rows; each evaluation is still returned once.
		$this->assertSame([['id' => 'e-1', 'bid' => 'b-1'], ['id' => 'e-2', 'bid' => 'b-2']], $found);
		$this->assertSame(
			[
				['filters' => ['register' => 'dossiq', 'schema' => 'evaluation', 'tender' => 'case-1'], 'limit' => 200],
				['filters' => ['register' => 'dossiq', 'schema' => 'evaluation', 'tender' => 'case-old'], 'limit' => 200],
			],
			$store->queries
		);
	}//end testEvaluationsOfReadEveryTenderAndCountEachOnce()

	/**
	 * A supplier is named by its legal name, else its name; a nameless or mismatched supplier is left out,
	 * and each distinct non-empty id is read once.
	 *
	 * @return void
	 */
	public function testSupplierNamesPreferTheLegalName(): void {
		$store = $this->store(
			[
				'supplier' => [
					['id' => 's-1', 'legalName' => 'Bouw B.V.', 'name' => 'Bouw'],
					['id' => 's-2', 'name' => ' Schilder '],
					['id' => 's-3', 'name' => ''],
					['id' => 's-other', 'name' => 'Elders'],
				],
			]
		);

		$names = $this->records(store: $store)->supplierNames(ids: ['s-1', 's-2', '', 's-1', 's-3']);

		$this->assertSame(['s-1' => 'Bouw B.V.', 's-2' => 'Schilder'], $names);
		$this->assertSame(['s-1', 's-2', 's-3'], array_map(static fn (array $q): string => $q['filters']['id'], $store->queries));
	}//end testSupplierNamesPreferTheLegalName()

	/**
	 * A role type is read once per distinct type, only matching type ids count, and a role named by `name`
	 * (no participant) counts too.
	 *
	 * @return void
	 */
	public function testScoringParticipantsReadEachRoleTypeOnce(): void {
		$store = $this->store(
			[
				'role' => [
					['id' => 'r-1', 'case' => 'case-1', 'roleType' => 'rt-eval', 'participant' => 'sanne'],
					['id' => 'r-2', 'case' => 'case-1', 'roleType' => 'rt-eval', 'name' => 'joris'],
					['id' => 'r-3', 'case' => 'case-1', 'roleType' => 'rt-buyer', 'participant' => 'piet'],
					['id' => 'r-4', 'case' => 'case-2', 'roleType' => 'rt-eval', 'participant' => 'elders'],
					['id' => 'r-5', 'case' => 'case-1', 'roleType' => 'rt-eval', 'participant' => ' '],
				],
				'roleType' => [
					['id' => 'rt-eval', 'scoresSubmissions' => true],
					['id' => 'rt-buyer', 'scoresSubmissions' => 'yes'],
				],
			]
		);

		$this->assertSame(['sanne', 'joris'], $this->records(store: $store)->scoringParticipants(caseId: 'case-1'));
		$this->assertSame(
			['role', 'roleType', 'roleType'],
			array_map(static fn (array $q): string => $q['filters']['schema'], $store->queries)
		);
		$this->assertSame(['rt-eval', 'rt-buyer'], [$store->queries[1]['filters']['id'], $store->queries[2]['filters']['id']]);
	}//end testScoringParticipantsReadEachRoleTypeOnce()
}//end class
