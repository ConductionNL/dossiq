<?php

/**
 * Run tests: a submitted run is one completed task; a case's runs come back.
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

use OCA\Dossiq\Service\Inspection\InspectionRunService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineInboxQuery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for {@see InspectionRunService}.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\InspectionRunService::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\ChecklistService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ChecklistPayloadReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionRunStart::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class InspectionRunServiceTest extends TestCase {

	/**
	 * The stand-in task layer.
	 *
	 * @var object
	 */
	private object $tasks;

	/**
	 * Build the task layer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->tasks = self::taskLayer();
	}//end setUp()

	/**
	 * A run becomes one task: created active with the frozen template, then completed.
	 *
	 * @return void
	 */
	public function testASubmittedRunIsOneCompletedTask(): void {
		$service = new InspectionRunService($this->settings(templates: ['t-1' => self::template()]), $this->createMock(EngineInboxQuery::class));

		$run = $service->submit(
			caseId: 'case-1',
			templateId: 't-1',
			payload: [
				'items' => [['itemId' => 'q1', 'result' => 'fail', 'photos' => ['77']], ['itemId' => 'q2', 'result' => 'pass']],
				'remarks' => 'scheur in fundering',
				'location' => ['lat' => 52.1, 'lon' => 5.3, 'accuracy' => 8, 'source' => 'gps'],
				'capturedOffline' => true,
				'syncState' => 'queued',
			],
			actor: 'inspecteur-a'
		);

		$created = $this->tasks->created[0];
		$this->assertSame('inspection', $created['data']['kind']);
		$this->assertSame('case-1', $created['data']['objectUuid']);
		$this->assertSame('inspecteur-a', $created['data']['assignee']);
		$this->assertSame('active', $created['data']['state']);
		$this->assertSame('t-1', $created['data']['templateId']);
		$this->assertSame(2, $created['data']['templateVersion']);
		$this->assertSame('Fundering', $created['data']['templateSnapshot']['name']);
		$this->assertSame([7, 11], [$created['data']['registerId'], $created['data']['schemaId']]);
		$this->assertSame(['location', 'capturedOffline'], array_keys($created['data']['metadata']), 'syncState is a device state and is not stored');

		$completed = $this->tasks->completed[0];
		$this->assertSame('partly_conform', $completed['outcome']);
		$this->assertSame('scheur in fundering', $completed['comment']);
		$this->assertSame(expected: [['file' => '77']], actual: $completed['evidence'], message: 'evidence goes to OpenRegister as file references');
		$this->assertSame(expected: 'nee', actual: $completed['responses']['q1']['value'], message: 'responses go to OpenRegister keyed by item');

		$this->assertSame('partly_conform', $run['result']);
		$this->assertSame(1, $run['failedItems']);
		$this->assertSame('fail', $run['items'][0]['result']);
		$this->assertSame('inspecteur-a', $run['inspector']);
		$this->assertSame(expected: [['file' => '77']], actual: $run['photos']);
	}//end testASubmittedRunIsOneCompletedTask()

	/**
	 * A run that breaks the photo gate writes no task.
	 *
	 * @return void
	 */
	public function testARefusedRunWritesNothing(): void {
		$service = new InspectionRunService($this->settings(templates: ['t-1' => self::template()]), $this->createMock(EngineInboxQuery::class));

		try {
			$service->submit(caseId: 'case-1', templateId: 't-1', payload: ['items' => [['itemId' => 'q1', 'result' => 'fail']]], actor: 'inspecteur-a');
			$this->fail('a nee on q1 without a photo must be refused');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('photo', $e->getMessage());
		}

		$this->assertSame([], $this->tasks->created);
	}//end testARefusedRunWritesNothing()

	/**
	 * An older checklist id finds the template folded from it.
	 *
	 * @return void
	 */
	public function testAnOlderChecklistIdFindsItsFoldedTemplate(): void {
		$service = new InspectionRunService(
			$this->settings(templates: [], folded: ['inspectionChecklist/old-1' => self::template()]),
			$this->createMock(EngineInboxQuery::class)
		);

		$service->submit(caseId: 'case-1', templateId: 'old-1', payload: ['items' => [['itemId' => 'q1', 'result' => 'pass']]], actor: 'inspecteur-a');

		$this->assertSame('t-1', $this->tasks->created[0]['data']['templateId']);
	}//end testAnOlderChecklistIdFindsItsFoldedTemplate()

	/**
	 * An unknown template is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateIsRefused(): void {
		$service = new InspectionRunService($this->settings(templates: []), $this->createMock(EngineInboxQuery::class));

		$this->expectExceptionMessage('Unknown checklist template: nope');
		$service->submit(caseId: 'case-1', templateId: 'nope', payload: [], actor: 'inspecteur-a');
	}//end testAnUnknownTemplateIsRefused()

	/**
	 * A case's runs are its inspection tasks, oldest first.
	 *
	 * @return void
	 */
	public function testACasesRunsAreItsInspectionTasks(): void {
		$inbox = $this->createMock(EngineInboxQuery::class);
		$inbox->method('scope')->willReturn('all');
		$inbox->expects($this->once())->method('rows')
			->with($this->callback(static fn (array $c): bool => $c['objectUuid'] === 'case-1' && $c['kind'] === 'inspection' && $c['scope'] === 'all' && $c['uid'] === 'u'))
			->willReturn(
				[
					['uuid' => 'b', 'objectUuid' => 'case-1', 'templateId' => 't-1', 'completedAt' => '2026-10-02T10:00:00+00:00', 'outcome' => 'conform', 'responses' => []],
					['uuid' => 'a', 'objectUuid' => 'case-1', 'templateId' => 't-1', 'completedAt' => '2026-10-01T10:00:00+00:00', 'outcome' => 'non_conform', 'responses' => [['itemId' => 'q1', 'value' => 'nee']], 'metadata' => ['location' => ['lat' => 1]]],
				]
			);
		$service = new InspectionRunService($this->settings(templates: []), $inbox);

		$runs = $service->runsForCase(caseId: 'case-1', actor: 'u');

		$this->assertSame(['a', 'b'], array_column($runs, 'id'));
		$this->assertSame(1, $runs[0]['failedItems']);
		$this->assertSame(['lat' => 1], $runs[0]['location']);
		$this->assertSame([], $service->runsForCase(caseId: 'case-1', actor: ''), 'no identity is no read');
	}//end testACasesRunsAreItsInspectionTasks()

	/**
	 * A case with three completed inspections lists all three with date, inspector, result and failed item count, each with its item results.
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-inspection-history
	 *
	 * @return void
	 */
	public function testThreeCompletedInspectionsAreListedWithDateInspectorResultAndFailedCount(): void {
		$task = static fn (string $uuid, string $day, string $by, string $outcome, array $responses): array => [
			'uuid' => $uuid,
			'objectUuid' => 'case-1',
			'templateId' => 't-1',
			'completedAt' => '2026-10-' . $day . 'T10:00:00+00:00',
			'completedBy' => $by,
			'outcome' => $outcome,
			'responses' => $responses,
		];
		$inbox = $this->createMock(EngineInboxQuery::class);
		$inbox->method('scope')->willReturn('all');
		$inbox->method('rows')->willReturn(
			[
				$task('r3', '03', 'inspector-c', 'conform', [['itemId' => 'q1', 'value' => 'ja']]),
				$task('r1', '01', 'inspector-a', 'non_conform', [['itemId' => 'q1', 'value' => 'nee'], ['itemId' => 'q2', 'value' => 'nee']]),
				$task('r2', '02', 'inspector-b', 'non_conform', [['itemId' => 'q1', 'value' => 'nee'], ['itemId' => 'q2', 'value' => 'ja']]),
			]
		);
		$service = new InspectionRunService($this->settings(templates: []), $inbox);

		$runs = $service->runsForCase(caseId: 'case-1', actor: 'u');

		$this->assertSame(['r1', 'r2', 'r3'], array_column($runs, 'id'), 'all three, oldest first');
		$this->assertSame(['inspector-a', 'inspector-b', 'inspector-c'], array_column($runs, 'inspector'));
		$this->assertSame(['non_conform', 'non_conform', 'conform'], array_column($runs, 'result'));
		$this->assertSame([2, 1, 0], array_column($runs, 'failedItems'));
		$this->assertSame(['2026-10-01T10:00:00+00:00', '2026-10-02T10:00:00+00:00', '2026-10-03T10:00:00+00:00'], array_column($runs, 'inspectionDate'));
		$this->assertCount(2, $runs[0]['items'], 'each run carries its individual checklist item results');
	}//end testThreeCompletedInspectionsAreListedWithDateInspectorResultAndFailedCount()

	/**
	 * One run of a case: by its task uuid, or by the older report it was carried from; nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	public function testOneRunIsFoundByTaskOrByTheReportItWasCarriedFrom(): void {
		$inbox = $this->createMock(EngineInboxQuery::class);
		$inbox->method('scope')->willReturn('all');
		$inbox->method('rows')->willReturn([
			['uuid' => 'task-1', 'objectUuid' => 'case-1', 'state' => 'completed', 'metadata' => ['legacyRef' => 'inspectionReport/rapport-9']],
			['uuid' => 'task-2', 'objectUuid' => 'case-1', 'state' => 'completed'],
		]);
		$service = new InspectionRunService(settingsService: $this->settings(templates: []), inbox: $inbox);

		$this->assertSame(expected: 'task-2', actual: $service->runOfCase(caseId: 'case-1', runId: 'task-2', actor: 'jamal')['id']);
		$this->assertSame(expected: 'task-1', actual: $service->runOfCase(caseId: 'case-1', runId: 'rapport-9', actor: 'jamal')['id']);
		$this->assertNull(actual: $service->runOfCase(caseId: 'case-1', runId: 'inspectionReport', actor: 'jamal'));
		$this->assertNull(actual: $service->runOfCase(caseId: 'case-1', runId: ' ', actor: 'jamal'));
	}//end testOneRunIsFoundByTaskOrByTheReportItWasCarriedFrom()

	/**
	 * Without the object service there is no template to fill, so the run is refused.
	 *
	 * @return void
	 */
	public function testARunWithoutTheObjectServiceIsRefused(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('7');
		$settings->expects($this->never())->method('getOpenRegisterClass');
		$service = new InspectionRunService($settings, $this->createMock(EngineInboxQuery::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');
		$service->submit(caseId: 'case-1', templateId: 't-1', payload: [], actor: 'inspecteur-a');
	}//end testARunWithoutTheObjectServiceIsRefused()

	/**
	 * Without a configured register there is no template to fill, so the run is refused.
	 *
	 * @return void
	 */
	public function testARunWithoutARegisterIsRefused(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$settings->method('getConfigValue')->willReturnMap([['register', '', '']]);
		$service = new InspectionRunService($settings, $this->createMock(EngineInboxQuery::class));

		try {
			$service->submit(caseId: 'case-1', templateId: 't-1', payload: [], actor: 'inspecteur-a');
			$this->fail('a run without a register must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame('OpenRegister is not available', $e->getMessage());
		}

		$this->assertSame([], $this->tasks->created);
	}//end testARunWithoutARegisterIsRefused()

	/**
	 * A valid run without the task layer is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testARunWithoutTheTaskLayerIsRefused(): void {
		$service = new InspectionRunService($this->settings(templates: ['t-1' => self::template()], taskLayer: false), $this->createMock(EngineInboxQuery::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The OpenRegister task layer is not available');
		$service->submit(caseId: 'case-1', templateId: 't-1', payload: ['items' => [['itemId' => 'q1', 'result' => 'pass']]], actor: 'inspecteur-a');
	}//end testARunWithoutTheTaskLayerIsRefused()

	/**
	 * The template is read unscoped: the case's assignee need not be able to read templates.
	 *
	 * Live pass of inspection-checklists-onto-task 4.4: an inspector outside
	 * every group, assigned to the case, was told "Unknown checklist template"
	 * because the lookup ran under their rights.
	 *
	 * @return void
	 */
	public function testTheTemplateIsReadWithoutTheCallersRights(): void {
		$settings = $this->settings(templates: [], folded: ['inspectieChecklist/old-3' => self::template()]);
		$service = new InspectionRunService(settingsService: $settings, inbox: $this->createMock(EngineInboxQuery::class));

		$service->templateFor(templateId: 'old-3');

		$this->assertSame(
			expected: [[false, false], [false, false]],
			actual: $settings->getObjectService()->scopes,
			message: 'the uuid find and the folded-template search both read unscoped'
		);
	}//end testTheTemplateIsReadWithoutTheCallersRights()

	/**
	 * A uuid lookup that throws falls through to the older-checklist lookup.
	 *
	 * @return void
	 */
	public function testAFailingUuidLookupFallsBackToTheFoldedTemplate(): void {
		$service = new InspectionRunService(
			$this->settings(templates: [], folded: ['inspectieChecklist/old-2' => self::template()], findThrows: true),
			$this->createMock(EngineInboxQuery::class)
		);

		$run = $service->submit(caseId: 'case-1', templateId: 'old-2', payload: ['items' => [['itemId' => 'q1', 'result' => 'pass']]], actor: 'inspecteur-a');

		$this->assertSame('t-1', $this->tasks->created[0]['data']['templateId']);
		$this->assertSame(0, $run['failedItems']);
		$this->assertSame('inspecteur-a', $run['inspector']);
	}//end testAFailingUuidLookupFallsBackToTheFoldedTemplate()

	/**
	 * Settings over in-memory templates and the task layer.
	 *
	 * @param array<string, array<string, mixed>> $templates Templates by uuid.
	 * @param array<string, array<string, mixed>> $folded     Templates by legacyRef.
	 * @param bool                                $taskLayer  Whether the task layer is available.
	 * @param bool                                $findThrows Whether a uuid lookup throws.
	 *
	 * @return SettingsService The stub.
	 */
	private function settings(array $templates, array $folded = [], bool $taskLayer = true, bool $findThrows = false): SettingsService {
		$objects = new class($templates, $folded, $findThrows) {
			/**
			 * Hold the templates.
			 *
			 * @param array<string, array<string, mixed>> $templates By uuid.
			 * @param array<string, array<string, mixed>> $folded     By legacyRef.
			 * @param bool                                $findThrows Whether find throws.
			 */
			/**
			 * The rbac and multitenancy flags of every read, in order.
			 *
			 * @var array<int, array{0: bool, 1: bool}>
			 */
			public array $scopes = [];

			public function __construct(private readonly array $templates, private readonly array $folded, private readonly bool $findThrows) {
			}//end __construct()

			/**
			 * One template by uuid.
			 *
			 * @param string     $id       The uuid.
			 * @param int|string $register The register.
			 * @param int|string $schema   The schema.
			 *
			 * @return array<string, mixed>|null The template.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				unset($register, $schema);
				$this->scopes[] = [$_rbac, $_multitenancy];
				if ($this->findThrows === true) {
					throw new RuntimeException('not a template uuid: ' . $id);
				}

				return ($this->templates[$id] ?? null);
			}

			/**
			 * Templates by legacyRef.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 * @param bool                 $_rbac         Whether rights apply.
			 * @param bool                 $_multitenancy Whether the organisation applies.
			 *
			 * @return array<int, array<string, mixed>> The hits.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				unset($register, $schema);
				$this->scopes[] = [$_rbac, $_multitenancy];
				$hit = ($this->folded[$filters['legacyRef'] ?? ''] ?? null);

				return $hit === null ? [] : [$hit];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn($taskLayer === true ? $this->tasks : null);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '7'], ['case_schema', '', '11']]);

		return $settings;
	}//end settings()

	/**
	 * A template with a required yes/no item (photo on nee) and an optional one.
	 *
	 * @return array<string, mixed> The template.
	 */
	private static function template(): array {
		return [
			'@self' => ['id' => 't-1'],
			'name' => 'Fundering',
			'version' => 2,
			'sections' => [
				[
					'items' => [
						['id' => 'q1', 'label' => 'Wapening', 'responseType' => 'yes_no_na', 'required' => true, 'photoRequired' => 'if_no'],
						['id' => 'q2', 'label' => 'Maatvoering', 'responseType' => 'yes_no_na'],
					],
				],
			],
		];
	}//end template()

	/**
	 * A task layer recording create and complete.
	 *
	 * @return object The layer.
	 */
	private static function taskLayer(): object {
		return new class {
			/**
			 * Create calls.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $created = [];

			/**
			 * Complete calls.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $completed = [];

			/**
			 * Record a create.
			 *
			 * @param array<string, mixed> $data  The task fields.
			 * @param string|null          $actor The actor.
			 *
			 * @return object The task.
			 */
			public function create(array $data, ?string $actor): object {
				$this->created[] = ['data' => $data, 'actor' => $actor];

				return self::task(row: ['uuid' => 'task-1'] + $data);
			}

			/**
			 * Record a complete.
			 *
			 * The current OpenRegister completion verb: one TaskAnswer.
			 *
			 * @param string      $uuid   The task.
			 * @param TaskAnswer  $answer The outcome, comment, responses and evidence.
			 * @param string|null $actor  The actor.
			 *
			 * @return object The task.
			 */
			public function completeWithAnswer(string $uuid, TaskAnswer $answer, ?string $actor): object {
				$outcome = $answer->outcome;
				$resultText = $answer->resultText;
				$comment = $answer->comment;
				$responses = $answer->payload->responses;
				$evidence = $answer->payload->evidence;
				$this->completed[] = compact('uuid', 'outcome', 'resultText', 'comment', 'actor', 'responses', 'evidence');
				$row = ['uuid' => $uuid, 'objectUuid' => $this->created[0]['data']['objectUuid'], 'templateId' => $this->created[0]['data']['templateId'], 'state' => 'completed', 'completedBy' => $actor, 'completedAt' => '2026-10-10T12:00:00+00:00', 'outcome' => $outcome, 'comment' => $comment, 'responses' => $responses, 'evidence' => $evidence];

				return self::task(row: $row);
			}

			/**
			 * A task-shaped object.
			 *
			 * @param array<string, mixed> $row The serialised task.
			 *
			 * @return object The task.
			 */
			private static function task(array $row): object {
				return new class($row) {
					/**
					 * Hold the row.
					 *
					 * @param array<string, mixed> $row The row.
					 */
					public function __construct(private readonly array $row) {
					}//end __construct()

					/**
					 * The uuid.
					 *
					 * @return string The uuid.
					 */
					public function getUuid(): string {
						return (string)$this->row['uuid'];
					}

					/**
					 * The row.
					 *
					 * @return array<string, mixed> The row.
					 */
					public function jsonSerialize(): array {
						return $this->row;
					}
				};
			}
		};
	}//end taskLayer()
}//end class
