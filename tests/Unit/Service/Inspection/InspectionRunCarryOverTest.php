<?php

/**
 * Carry-over tests: the three older run shapes as task fields.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\InspectionRunCarryOver;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for {@see InspectionRunCarryOver}.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\InspectionRunCarryOver::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\OfflineChecklistResult::class)]
#[UsesClass(\OCA\Dossiq\Service\ChecklistService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ChecklistPayloadReader::class)]
final class InspectionRunCarryOverTest extends TestCase {

	/**
	 * Stack A: a completed task, answers in the template's words, location as an address.
	 *
	 * @return void
	 */
	public function testAStackAReportBecomesACompletedTask(): void {
		$carry = new InspectionRunCarryOver();
		$report = [
			'@self' => ['id' => 'r-1'],
			'case' => 'case-1',
			'checklist' => 'a-1',
			'inspector' => 'inspecteur-a',
			'inspectionDate' => '2026-09-01T10:00:00+02:00',
			'location' => 'Dorpsstraat 1',
			'result' => 'partly_conform',
			'items' => [['itemId' => 'Wapening', 'result' => 'fail', 'photos' => ['5']], ['itemId' => 'Maat', 'result' => 'pass']],
			'photos' => ['6'],
			'remarks' => 'scheur',
		];
		$template = ['@self' => ['id' => 't-1'], 'name' => 'Fundering', 'version' => 1, 'sections' => []];

		$this->assertSame('inspectieChecklist/a-1', $carry->templateRef(schema: 'inspectionReport', object: $report));
		$data = $carry->taskData(schema: 'inspectionReport', object: $report, template: $template);

		$this->assertSame('inspection', $data['kind']);
		$this->assertSame('case-1', $data['objectUuid']);
		$this->assertSame('completed', $data['state']);
		$this->assertSame('partly_conform', $data['outcome']);
		$this->assertSame('inspecteur-a', $data['assignee']);
		$this->assertSame('t-1', $data['templateId']);
		$this->assertSame('nee', $data['responses'][0]['value']);
		$this->assertSame(['5', '6'], $data['evidence']);
		$this->assertSame('scheur', $data['comment']);
		$this->assertSame('inspectionReport/r-1', $data['metadata']['legacyRef']);
		$this->assertSame('2026-09-01T10:00:00+02:00', $data['metadata']['legacyCompletedAt']);
		$this->assertSame(['address' => 'Dorpsstraat 1', 'source' => 'manual'], $data['metadata']['location']);
	}//end testAStackAReportBecomesACompletedTask()

	/**
	 * An offline leaf result: its answers move onto the shared keys, its
	 * planned inspection is kept, and its latest answer dates its completion.
	 *
	 * @return void
	 */
	public function testAnOfflineLeafResultIsReadInTheSharedShape(): void {
		$carry = new InspectionRunCarryOver();
		$result = [
			'@self' => ['id' => 'cr-1'],
			'case' => 'case-9',
			'inspector' => 'inspecteur-b',
			'inspectionRef' => 'fi-1',
			'checklistTemplateRef' => 'c-1',
			'items' => [
				['questionId' => 'q1', 'answer' => 'yes', 'answeredAt' => '2026-11-01T09:00:00Z'],
				[
					'questionId' => 'q2',
					'answer' => 'no',
					'evidenceRefs' => ['41'],
					'notes' => 'lekkage',
					'answeredAt' => '2026-11-01T09:05:00Z',
					'gpsAtAnswer' => ['source' => 'sensorless'],
				],
				'not an item',
			],
		];

		$this->assertSame(expected: 'inspectionChecklist/c-1', actual: $carry->templateRef(schema: 'checklistResult', object: $result));
		$data = $carry->taskData(schema: 'checklistResult', object: $result, template: null);

		$this->assertSame(expected: 'case-9', actual: $data['objectUuid']);
		$this->assertSame(expected: 'completed', actual: $data['state']);
		$this->assertSame(expected: 'c-1', actual: $data['templateId'], message: 'without a folded template the reference it held');
		$this->assertSame(
			expected: [
				['itemId' => 'q1', 'value' => 'ja'],
				['itemId' => 'q2', 'value' => 'nee', 'comment' => 'lekkage', 'photos' => ['41'], 'gpsAtAnswer' => ['source' => 'sensorless']],
			],
			actual: $data['responses']
		);
		$this->assertSame(expected: ['41'], actual: $data['evidence']);
		$this->assertSame(expected: 'fi-1', actual: $data['metadata']['inspection']);
		$this->assertSame(expected: '2026-11-01T09:05:00Z', actual: $data['metadata']['legacyCompletedAt']);
		$this->assertSame(expected: 'checklistResult/cr-1', actual: $data['metadata']['legacyRef']);
	}//end testAnOfflineLeafResultIsReadInTheSharedShape()

	/**
	 * Stack B: its own snapshot wins; a draft run arrives active; an external inspector stays external.
	 *
	 * @return void
	 */
	public function testAStackBDraftRunArrivesActiveAndExternal(): void {
		$carry = new InspectionRunCarryOver();
		$run = [
			'id' => 'b-1',
			'case' => 'case-2',
			'template' => 't-9',
			'templateVersion' => 4,
			'templateSnapshot' => ['name' => 'Brand', 'version' => 4, 'sections' => []],
			'assignedInspectorRef' => 'party-7',
			'status' => 'in_execution',
			'responses' => [['itemId' => 'q1', 'value' => 'ja']],
			'location' => ['lat' => 52.1, 'lon' => 5.3],
			'inspection' => 'insp-1',
		];

		$data = $carry->taskData(schema: 'inspectionChecklistRun', object: $run, template: null);

		$this->assertSame('active', $data['state']);
		$this->assertArrayNotHasKey('outcome', $data);
		$this->assertSame(['party-7', 'external'], [$data['assignee'], $data['performerType']]);
		$this->assertSame('t-9', $data['templateId']);
		$this->assertSame(4, $data['templateVersion']);
		$this->assertSame('Brand', $data['templateSnapshot']['name']);
		$this->assertSame(['lat' => 52.1, 'lon' => 5.3], $data['metadata']['location']);
		$this->assertSame('insp-1', $data['metadata']['inspection']);
	}//end testAStackBDraftRunArrivesActiveAndExternal()

	/**
	 * Stack C: a missing outcome is decided by the rule; its checklist resolves through the fold.
	 *
	 * @return void
	 */
	public function testAStackCResultWithoutAnOutcomeGetsTheRulesVerdict(): void {
		$carry = new InspectionRunCarryOver();
		$result = ['id' => 'c-1', 'case' => 'case-3', 'checklist' => 'old-1', 'completedBy' => 'u2', 'completedAt' => '2026-09-03T09:00:00Z', 'answers' => [['itemRef' => 'i-1', 'value' => 'non_conform']]];
		$template = ['@self' => ['id' => 't-3'], 'name' => 'C', 'version' => 1, 'sections' => [['items' => [['id' => 'i-1', 'responseType' => 'yes_no_na']]]]];

		$this->assertSame('inspectionChecklist/old-1', $carry->templateRef(schema: 'inspectionResult', object: $result));
		$data = $carry->taskData(schema: 'inspectionResult', object: $result, template: $template);

		$this->assertSame('non_conform', $data['outcome']);
		$this->assertSame('u2', $data['assignee']);
		$this->assertSame('t-3', $data['templateId']);
		$this->assertSame('2026-09-03T09:00:00Z', $data['metadata']['legacyCompletedAt']);
	}//end testAStackCResultWithoutAnOutcomeGetsTheRulesVerdict()

	/**
	 * A renamed source schema still answers the reference its runs were carried under.
	 *
	 * @return void
	 */
	public function testARenamedSchemaAnswersItsEarlierReference(): void {
		$carry = new InspectionRunCarryOver();

		$this->assertSame('inspectieRapport/r-1', $carry->earlierLegacyRef(schema: 'inspectionReport', object: ['@self' => ['id' => 'r-1']]));
		$this->assertSame('', $carry->earlierLegacyRef(schema: 'inspectionChecklistRun', object: ['@self' => ['id' => 'b-1']]));
	}//end testARenamedSchemaAnswersItsEarlierReference()
}//end class
