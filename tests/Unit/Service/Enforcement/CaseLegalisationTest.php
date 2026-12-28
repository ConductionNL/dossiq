<?php

/**
 * Whether a violation is legalised, derived from the cases linked to it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Enforcement;

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Service\Enforcement\CaseLegalisation;
use OCA\Dossiq\Service\Enforcement\ViolationFacts;
use OCA\Dossiq\Service\Inspection\InspectionRunService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An in-memory object store keyed by schema then id.
 */
class LegalisationObjects {

	/**
	 * Stored rows.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Find one object by id.
	 *
	 * @param string                 $id      The object id.
	 * @param ObjectFindOptions|null $options Register and schema.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	public function find(string $id, ?ObjectFindOptions $options = null): ?array {
		return ($this->store[(string)($options?->schema ?? '')][$id] ?? null);
	}//end find()
}//end class

#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\People\CoordinatorRequirement::class)]
#[CoversClass(\OCA\Dossiq\Service\Enforcement\CaseLegalisation::class)]
#[CoversClass(\OCA\Dossiq\Service\Enforcement\ViolationFacts::class)]
class CaseLegalisationTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var LegalisationObjects
	 */
	private LegalisationObjects $objects;

	/**
	 * Relations per case id.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $links = [];

	/**
	 * The settings bridge.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * The class under test.
	 *
	 * @var CaseLegalisation
	 */
	private CaseLegalisation $legalisation;

	/**
	 * Wire the store, the config keys and the relations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new LegalisationObjects();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getObjectService')->willReturn($this->objects);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
				'result_schema' => 'result',
				'result_type_schema' => 'resultType',
				'lhs_recommendation_schema' => 'lhsRecommendation',
				'inspectie_rapport_schema' => 'inspectieRapport',
				default => '',
			}
		);

		$relations = $this->createMock(CaseRelationServiceInterface::class);
		$relations->method('listRelations')->willReturnCallback(fn (string $caseId): array => $this->links[$caseId] ?? []);

		$this->legalisation = new CaseLegalisation(settingsService: $this->settings, relations: $relations);

		$this->objects->store['caseType']['ct-permit'] = ['id' => 'ct-permit', 'legalisesViolations' => true];
		$this->objects->store['caseType']['ct-other'] = ['id' => 'ct-other'];
		$this->objects->store['resultType']['rt-granted'] = ['id' => 'rt-granted', 'grantsRequest' => true];
		$this->objects->store['resultType']['rt-refused'] = ['id' => 'rt-refused'];
	}//end setUp()

	/**
	 * Store a case and link it to the enforcement case.
	 *
	 * @param string      $id       The case id.
	 * @param string      $caseType The case type id.
	 * @param string|null $result   The result type, or null while open.
	 *
	 * @return void
	 */
	private function linkCase(string $id, string $caseType, ?string $result = null): void {
		$case = ['id' => $id, 'identifier' => '2026-'.$id, 'title' => 'Case '.$id, 'caseType' => $caseType];
		if ($result !== null) {
			$this->objects->store['result']['res-'.$id] = ['id' => 'res-'.$id, 'resultType' => $result];
			$case['result'] = 'res-'.$id;
		}

		$this->objects->store['case'][$id] = $case;
		$this->links['enf'][] = ['caseId' => $id, 'aardRelatie' => 'onderwerp'];
	}//end linkCase()

	/**
	 * Scenario "No application filed".
	 *
	 * @return void
	 */
	public function testNoLinkedApplicationIsNone(): void {
		$this->linkCase(id: '0001', caseType: 'ct-other');

		$this->assertSame(['state' => 'none', 'case' => null], $this->legalisation->forCase(caseId: 'enf'));
		$this->assertSame(['state' => 'none', 'case' => null], $this->legalisation->forCase(caseId: ''));
	}//end testNoLinkedApplicationIsNone()

	/**
	 * Scenario "A permit application is pending": open application, named by its number.
	 *
	 * @return void
	 */
	public function testAnOpenApplicationIsPending(): void {
		$this->linkCase(id: '0042', caseType: 'ct-permit');

		$this->assertSame(
			['state' => 'pending', 'case' => ['id' => '0042', 'identifier' => '2026-0042', 'title' => 'Case 0042']],
			$this->legalisation->forCase(caseId: 'enf')
		);
	}//end testAnOpenApplicationIsPending()

	/**
	 * Scenario "The permit was granted"; another result is refused.
	 *
	 * @return void
	 */
	public function testTheResultTypeDecidesGrantedOrRefused(): void {
		$this->linkCase(id: '0007', caseType: 'ct-permit', result: 'rt-refused');
		$this->assertSame('refused', $this->legalisation->forCase(caseId: 'enf')['state']);

		$this->linkCase(id: '0008', caseType: 'ct-permit', result: 'rt-granted');
		$found = $this->legalisation->forCase(caseId: 'enf');
		$this->assertSame('legalised', $found['state']);
		$this->assertSame('0008', $found['case']['id']);
	}//end testTheResultTypeDecidesGrantedOrRefused()

	/**
	 * Pending outranks refused, whatever the link order.
	 *
	 * @return void
	 */
	public function testPendingOutranksRefused(): void {
		$this->linkCase(id: '0009', caseType: 'ct-permit');
		$this->linkCase(id: '0010', caseType: 'ct-permit', result: 'rt-refused');

		$this->assertSame('pending', $this->legalisation->forCase(caseId: 'enf')['state']);
	}//end testPendingOutranksRefused()

	/**
	 * An expanded reference reads as its id; an unreadable linked case is skipped.
	 *
	 * @return void
	 */
	public function testExpandedReferencesAndUnreadableCases(): void {
		$this->assertSame('ct-1', $this->legalisation->referenceId(value: ['id' => 'ct-1']));
		$this->assertSame('ct-2', $this->legalisation->referenceId(value: ['@self' => ['id' => 'ct-2']]));
		$this->assertSame('', $this->legalisation->referenceId(value: 42));

		$this->links['enf'][] = ['caseId' => 'gone', 'aardRelatie' => 'vervolg'];
		$this->links['enf'][] = ['caseId' => 'enf', 'aardRelatie' => 'vervolg'];
		$this->assertSame('none', $this->legalisation->forCase(caseId: 'enf')['state']);
	}//end testExpandedReferencesAndUnreadableCases()

	/**
	 * The card's answer: the inspection's fields with the legalisation beside them.
	 *
	 * @return void
	 */
	public function testViolationFactsJoinTheInspectionAndTheLegalisation(): void {
		$this->linkCase(id: '0042', caseType: 'ct-permit');
		$this->objects->store['lhsRecommendation']['adv-1'] = ['id' => 'adv-1', 'case' => 'enf', 'inspection' => 'insp-1'];
		$this->objects->store['lhsRecommendation']['adv-2'] = ['id' => 'adv-2'];
		$this->objects->store['inspectieRapport']['insp-1'] = ['id' => 'insp-1', 'remarks' => 'Shed built', 'location' => 'Molenweg 4'];

		$facts = new ViolationFacts(settingsService: $this->settings, legalisation: $this->legalisation);

		$this->assertSame('enf', $facts->caseOf(recommendationId: 'adv-1'));
		$this->assertNull($facts->caseOf(recommendationId: 'adv-2'));
		$this->assertNull($facts->caseOf(recommendationId: 'unknown'));

		$answer = $facts->forRecommendation(recommendationId: 'adv-1');
		$this->assertSame('Shed built', $answer['remarks']);
		$this->assertSame('Molenweg 4', $answer['location']);
		$this->assertSame('pending', $answer['legalisation']);
		$this->assertSame('2026-0042', $answer['legalisationCase']['identifier']);

		$this->assertSame(['legalisation' => 'none', 'legalisationCase' => null], $facts->forRecommendation(recommendationId: 'adv-2'));
	}//end testViolationFactsJoinTheInspectionAndTheLegalisation()

	/**
	 * The inspection is the run the advice names: by task uuid or by the report it was carried from;
	 * a report never carried is still read from its schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	public function testViolationFactsReadTheInspectionRun(): void {
		$this->objects->store['lhsRecommendation']['adv-1'] = ['id' => 'adv-1', 'case' => 'enf', 'inspection' => 'rapport-9'];
		$this->objects->store['lhsRecommendation']['adv-2'] = ['id' => 'adv-2', 'case' => 'enf', 'inspection' => 'insp-old'];
		$this->objects->store['inspectieRapport']['insp-old'] = ['id' => 'insp-old', 'remarks' => 'Never carried'];
		$run  = $this->shedRun(id: 'task-1');
		$runs = $this->createMock(originalClassName: InspectionRunService::class);
		$runs->method('runOfCase')->willReturnMap([['enf', 'rapport-9', 'jamal', $run]]);

		$facts = new ViolationFacts(settingsService: $this->settings, legalisation: $this->legalisation, runs: $runs);

		$answer = $facts->forRecommendation(recommendationId: 'adv-1', actor: 'jamal');
		$this->assertSame(
			expected: ['task-1', 'Shed built', 'Molenweg 4', '2026-11-12', 'jamal', 'non_conform'],
			actual: [$answer['id'], $answer['remarks'], $answer['location'], $answer['inspectionDate'], $answer['inspector'], $answer['result']]
		);
		$this->assertSame(expected: 'Never carried', actual: $facts->forRecommendation(recommendationId: 'adv-2', actor: 'jamal')['remarks']);
		$this->assertArrayNotHasKey(key: 'remarks', array: $facts->forRecommendation(recommendationId: 'adv-1'));
	}//end testViolationFactsReadTheInspectionRun()

	/**
	 * An advice that names no inspection shows the latest inspection run of its case, which is how the
	 * seeded Molenweg 4 advice finds its inspection task.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	public function testAnAdviceWithoutAnInspectionShowsTheLatestRunOfItsCase(): void {
		$this->objects->store['lhsRecommendation']['adv-1'] = ['id' => 'adv-1', 'case' => 'enf'];
		$this->objects->store['lhsRecommendation']['adv-2'] = ['id' => 'adv-2', 'case' => 'quiet'];
		$older  = ['id' => 'task-1', 'remarks' => 'Older', 'inspector' => 'jamal'];
		$latest = $this->shedRun(id: 'task-2');
		$runs   = $this->createMock(originalClassName: InspectionRunService::class);
		$runs->method('runsForCase')->willReturnMap([['enf', 'jamal', [$older, $latest]], ['quiet', 'jamal', []]]);

		$facts = new ViolationFacts(settingsService: $this->settings, legalisation: $this->legalisation, runs: $runs);

		$answer = $facts->forRecommendation(recommendationId: 'adv-1', actor: 'jamal');
		$this->assertSame(
			expected: ['task-2', 'Shed built', 'Molenweg 4', 'non_conform'],
			actual: [$answer['id'], $answer['remarks'], $answer['location'], $answer['result']]
		);
		$this->assertArrayNotHasKey(key: 'remarks', array: $facts->forRecommendation(recommendationId: 'adv-2', actor: 'jamal'));
		$this->assertArrayNotHasKey(key: 'remarks', array: $facts->forRecommendation(recommendationId: 'adv-1'));
	}//end testAnAdviceWithoutAnInspectionShowsTheLatestRunOfItsCase()

	/**
	 * An inspection run of the Molenweg 4 shed, as the run service answers it.
	 *
	 * @param string $id The run's task uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function shedRun(string $id): array {
		return [
			'id'             => $id,
			'remarks'        => 'Shed built',
			'location'       => ['address' => 'Molenweg 4', 'source' => 'manual'],
			'inspectionDate' => '2026-11-12',
			'inspector'      => 'jamal',
			'result'         => 'non_conform',
		];
	}//end shedRun()
}//end class
