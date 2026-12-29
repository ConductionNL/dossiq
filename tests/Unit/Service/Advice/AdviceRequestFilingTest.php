<?php

/**
 * Advice Request Filing Test
 *
 * Pins what filing a new advice request writes on its own: the request saved
 * under the configured schema, the decidesk Decision raised for the saved id
 * with its reference stored back, and a decidesk that does not answer failing
 * the filing closed with no reference stored.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Kernel\Contracts\AdviceTimerInterface;
use OCA\Dossiq\Service\Advice\AdviceRequestFiling;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for AdviceRequestFiling.
 */
#[CoversClass(AdviceRequestFiling::class)]
final class AdviceRequestFilingTest extends TestCase {
	/**
	 * Every save the object store received: [object, schema, uuid].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string, 2: ?string}>
	 */
	private array $saves = [];

	/**
	 * An object store that records each save and answers the first with $answer.
	 *
	 * @param array<string, mixed> $answer What the first save answers.
	 *
	 * @return object
	 */
	private function store(array $answer): object {
		$saves = &$this->saves;
		return new class($answer, $saves) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $answer What the first save answers.
			 * @param array<int, mixed>    $saves  The recorded saves, by reference.
			 */
			public function __construct(private array $answer, private array &$saves) {
			}//end __construct()

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				$this->saves[] = [$object, $options->target->schema, $options->uuid];
				return $this->answer;
			}//end saveObject()
		};
	}//end store()

	/**
	 * A filing over this delegation, with the schema configured as `advies-v2`.
	 *
	 * @param AdviceDelegationService $delegation The decidesk delegation.
	 *
	 * @return AdviceRequestFiling
	 */
	private function filing(AdviceDelegationService $delegation): AdviceRequestFiling {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap([['advies_aanvraag_schema', '', 'advies-v2']]);

		return new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger());
	}//end filing()

	/**
	 * The request is saved under the configured schema, decided on its own id, and the reference stored on it.
	 *
	 * @return void
	 */
	public function testTheSavedRequestCarriesItsDecisionReference(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->expects($this->once())->method('raiseAdviceDecision')
			->with('adviesAanvraag', 'advice-1', $this->anything())
			->willReturn('decision-7');

		$saved = $this->filing(delegation: $delegation)->file(
			advice: [
				'objectService' => $this->store(answer: ['id' => 'advice-1', 'status' => 'requested']),
				'register' => 'reg',
				'data' => ['question' => 'Is de kap nodig?'],
				'payload' => ['case' => 'case-1', 'advisor' => 'alice', 'status' => 'requested'],
			]
		);

		self::assertSame(expected: ['id' => 'advice-1', 'status' => 'requested'], actual: $saved);
		self::assertCount(expectedCount: 2, haystack: $this->saves);
		self::assertSame(expected: 'advies-v2', actual: $this->saves[0][1]);
		self::assertNull(actual: $this->saves[0][2]);
		self::assertSame(expected: 'decision-7', actual: $this->saves[1][0]['decisionRef']);
		self::assertSame(expected: 'advice-1', actual: $this->saves[1][2]);
	}//end testTheSavedRequestCarriesItsDecisionReference()

	/**
	 * Only the reference is patched on, so a request the timer expired on its first save stays expired.
	 *
	 * The store expires the request on save, as the advice timer listener
	 * does for a deadline already past; writing the first save's copy back
	 * whole would put `requested` over it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	public function testThePatchedReferenceLeavesAnExpiredRequestExpired(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-9');

		$store = new class {
			/**
			 * The stored row.
			 *
			 * @var array<string, mixed>
			 */
			public array $row = [];

			/**
			 * The patches applied.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $patches = [];

			/**
			 * Save the request; the timer expires it at once.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				$this->row = array_merge($object, ['id' => 'advice-3', 'status' => 'expired']);
				return array_merge($object, ['id' => 'advice-3']);
			}//end saveObject()

			/**
			 * Merge a patch onto the stored row.
			 *
			 * @param object $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(object $patch): array {
				$this->patches[] = ['id' => $patch->objectId, 'data' => $patch->data];
				$this->row = array_merge($this->row, $patch->data);
				return $this->row;
			}//end patchObject()
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap([['advies_aanvraag_schema', '', 'advies-v2']]);
		$tasks = $this->createMock(AdviceTaskStore::class);
		$tasks->expects($this->once())->method('fileAdviceRequest')
			->with($this->callback(static fn (array $request): bool => $request['status'] === 'expired'), 'advice-3')
			->willReturn('task-3');
		$filing = new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger(), taskStore: $tasks);

		$saved = $filing->file(
			advice: [
				'objectService' => $store,
				'register' => 'reg',
				'data' => [],
				'payload' => ['case' => 'case-1', 'advisor' => 'alice', 'status' => 'requested', 'deadline' => '2026-12-01'],
			]
		);

		// The answer and the task beside it carry the status the row holds.
		self::assertSame(expected: 'expired', actual: $saved['status']);
		self::assertSame(expected: [['id' => 'advice-3', 'data' => ['decisionRef' => 'decision-9']]], actual: $store->patches);
		self::assertSame(expected: 'expired', actual: $store->row['status']);
		self::assertSame(expected: 'decision-9', actual: $store->row['decisionRef']);
	}//end testThePatchedReferenceLeavesAnExpiredRequestExpired()

	/**
	 * A store that answers the saved entity, as OpenRegister does, still yields the record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#the-same-date-through-every-write-path-stores-one-value
	 */
	public function testAnEntityAnswerIsReadAsTheRecord(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->expects($this->once())->method('raiseAdviceDecision')
			->with('adviesAanvraag', 'advice-2', $this->anything())
			->willReturn('decision-8');

		$entity = new class implements \JsonSerializable {
			/**
			 * The stored object as OpenRegister serialises it.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'advice-2', 'deadline' => '2028-01-31', '@self' => ['id' => 'advice-2']];
			}//end jsonSerialize()
		};
		$saves = [];
		$store = new class ($entity, $saves) {
			/**
			 * Constructor.
			 *
			 * @param object            $entity The entity the first save answers.
			 * @param array<int, mixed> $saves  The recorded saves, by reference.
			 */
			public function __construct(private object $entity, private array &$saves) {
			}//end __construct()

			/**
			 * Record a save and answer the entity.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The save options.
			 *
			 * @return object
			 */
			public function saveObject(array $object, object $options): object {
				$this->saves[] = $object;
				return $this->entity;
			}//end saveObject()
		};

		$saved = $this->filing(delegation: $delegation)->file(
			advice: [
				'objectService' => $store,
				'register' => 'reg',
				'data' => [],
				'payload' => ['case' => 'case-1', 'advisor' => 'alice', 'deadline' => '2028-01-31'],
			]
		);

		self::assertSame(expected: '2028-01-31', actual: $saved['deadline']);
		self::assertSame(expected: 'decision-8', actual: $saves[1]['decisionRef']);
		self::assertArrayNotHasKey(key: '@self', array: $saves[1]);
	}//end testAnEntityAnswerIsReadAsTheRecord()

	/**
	 * A decidesk that does not answer fails the filing closed, and no reference is stored.
	 *
	 * @return void
	 */
	public function testAnUnansweredDecisionFailsClosed(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willThrowException(new RuntimeException('decidesk down'));

		try {
			$this->filing(delegation: $delegation)->file(
				advice: [
					'objectService' => $this->store(answer: ['id' => 'advice-1']),
					'register' => 'reg',
					'data' => [],
					'payload' => ['case' => 'case-1', 'advisor' => 'alice'],
				]
			);
			self::fail(message: 'The filing did not fail closed.');
		} catch (RuntimeException $e) {
			self::assertSame(expected: 'Decision service unavailable: decidesk down', actual: $e->getMessage());
		}

		self::assertCount(expectedCount: 1, haystack: $this->saves);
	}//end testAnUnansweredDecisionFailsClosed()
	/**
	 * Under the task store the case's advice requests are the tasks that stand for a request row; a consultation's task is not one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function testTheCasesAdviceRequestsComeFromTheTaskStore(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($store)->method('onCase')->with('case-1')->willReturn(
			[
				['id' => 'row-1', 'task' => 'task-1', 'status' => 'requested'],
				['id' => 'task-2', 'task' => 'task-2', 'status' => 'requested'],
			]
		);
		$filing = new AdviceRequestFiling(
			delegation: $this->createMock(AdviceDelegationService::class),
			settingsService: $this->createMock(SettingsService::class),
			logger: new NullLogger(),
			taskStore: $store
		);

		$this->assertSame(expected: [['id' => 'row-1', 'task' => 'task-1', 'status' => 'requested']], actual: $filing->requestsOnCase(caseId: 'case-1'));
	}//end testTheCasesAdviceRequestsComeFromTheTaskStore()

	/**
	 * The task store's requests come newest first, as the case card lists them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function testTheCasesAdviceRequestsComeNewestFirst(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($store)->method('onCase')->willReturn(
			[
				['id' => 'row-1', 'task' => 'task-1', 'requestedAt' => '2026-11-01T09:00:00+00:00'],
				['id' => 'row-2', 'task' => 'task-2', 'requestedAt' => '2026-11-20T09:00:00+00:00'],
				['id' => 'row-3', 'task' => 'task-3', 'requestedAt' => '2026-11-10T09:00:00+00:00'],
			]
		);
		$filing = new AdviceRequestFiling(
			delegation: $this->createMock(AdviceDelegationService::class),
			settingsService: $this->createMock(SettingsService::class),
			logger: new NullLogger(),
			taskStore: $store
		);

		$this->assertSame(expected: ['row-2', 'row-3', 'row-1'], actual: array_column($filing->requestsOnCase(caseId: 'case-1'), 'id'));
	}//end testTheCasesAdviceRequestsComeNewestFirst()

	/**
	 * Without a task store, or when it answers not asked (schema store, engine away), the answer is null so the rows are read.
	 *
	 * @return void
	 */
	public function testNoTaskStoreAnswerMeansTheRowsAreRead(): void {
		$filing = $this->filing(delegation: $this->createMock(AdviceDelegationService::class));
		$this->assertNull(actual: $filing->requestsOnCase(caseId: 'case-1'));

		$store = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($store)->method('onCase')->willReturn(null);
		$filing = new AdviceRequestFiling(
			delegation: $this->createMock(AdviceDelegationService::class),
			settingsService: $this->createMock(SettingsService::class),
			logger: new NullLogger(),
			taskStore: $store
		);
		$this->assertNull(actual: $filing->requestsOnCase(caseId: 'case-1'));
	}//end testNoTaskStoreAnswerMeansTheRowsAreRead()
	/**
	 * A save that answers no id raises the decision on the case, under the default schema, and stores no reference.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnIdDecidesOnTheCaseUnderTheDefaultSchema(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->expects($this->once())->method('raiseAdviceDecision')
			->with('adviesAanvraag', 'case-1', $this->anything())
			->willReturn('decision-1');
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturn('');
		$filing = new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger());

		$saved = $filing->file(
			advice: [
				'objectService' => $this->store(answer: []),
				'register' => 'reg',
				'data' => [],
				'payload' => ['case' => 'case-1', 'advisor' => 'alice'],
			]
		);

		self::assertSame(expected: [], actual: $saved);
		self::assertCount(expectedCount: 1, haystack: $this->saves, message: 'no reference is written without an id');
		self::assertSame(expected: 'adviesAanvraag', actual: $this->saves[0][1]);
	}//end testASaveWithoutAnIdDecidesOnTheCaseUnderTheDefaultSchema()

	/**
	 * A refused decision on a save without an id fails closed without deleting anything.
	 *
	 * @return void
	 */
	public function testARefusedDecisionWithoutAnIdWithdrawsNothing(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willThrowException(new RuntimeException('decidesk down'));
		$store = new class {
			/**
			 * Deletes asked.
			 *
			 * @var integer
			 */
			public int $deletes = 0;

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				return [];
			}//end saveObject()

			/**
			 * @param object $deletion The deletion.
			 *
			 * @return bool
			 */
			public function deleteObject(object $deletion): bool {
				$this->deletes++;
				return true;
			}//end deleteObject()
		};

		try {
			$this->filing(delegation: $delegation)->file(
				advice: ['objectService' => $store, 'register' => 'reg', 'data' => [], 'payload' => ['case' => 'case-1', 'advisor' => 'alice']]
			);
			self::fail(message: 'The filing did not fail closed.');
		} catch (RuntimeException $e) {
			self::assertSame(expected: 'Decision service unavailable: decidesk down', actual: $e->getMessage());
		}

		self::assertSame(expected: 0, actual: $store->deletes);
	}//end testARefusedDecisionWithoutAnIdWithdrawsNothing()

	/**
	 * A patch answer without a status leaves the saved record's own status in place.
	 *
	 * @return void
	 */
	public function testAPatchWithoutAStatusKeepsTheSavedStatus(): void {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-2');
		$store = new class {
			/**
			 * @param array<string, mixed> $object  The object.
			 * @param object               $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				return ['id' => 'advice-2', 'status' => 'requested'];
			}//end saveObject()

			/**
			 * @param object $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(object $patch): array {
				return ['id' => 'advice-2', 'decisionRef' => 'decision-2'];
			}//end patchObject()
		};
		$tasks = $this->createMock(AdviceTaskStore::class);
		$tasks->expects($this->once())->method('fileAdviceRequest')
			->with(['case' => 'case-1', 'advisor' => 'alice'], 'advice-2');
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturn('advies-v2');
		$filing = new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger(), taskStore: $tasks);

		$saved = $filing->file(
			advice: ['objectService' => $store, 'register' => 'reg', 'data' => [], 'payload' => ['case' => 'case-1', 'advisor' => 'alice']]
		);

		self::assertSame(expected: ['id' => 'advice-2', 'status' => 'requested'], actual: $saved);
	}//end testAPatchWithoutAStatusKeepsTheSavedStatus()

	/**
	 * Under the task store a request is filed as its task alone: no row is saved, the decision names the new id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testUnderTheTaskStoreOnlyTheTaskIsWritten(): void {
		$raisedOn   = null;
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->expects($this->once())->method('raiseAdviceDecision')->willReturnCallback(
			static function (string $subjectSchema, string $subjectId) use (&$raisedOn): string {
				$raisedOn = $subjectId;
				return 'decision-1';
			}
		);
		$payload = ['case' => 'case-1', 'advisor' => 'alice', 'status' => 'requested'];
		$tasks   = $this->createMock(AdviceTaskStore::class);
		$tasks->method('writesTasks')->willReturn(true);
		$tasks->expects($this->once())->method('fileAdviceRequest')
			->with($payload, $this->callback(static fn (string $id): bool => $id !== ''))
			->willReturn('task-1');
		$settings = $this->createMock(SettingsService::class);
		$filing   = new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger(), taskStore: $tasks);

		$saved = $filing->file(
			advice: ['objectService' => $this->store(answer: ['id' => 'row']), 'register' => 'reg', 'data' => [], 'payload' => $payload]
		);

		self::assertSame(expected: [], actual: $this->saves);
		self::assertSame(expected: 'task-1', actual: $saved['task']);
		self::assertSame(expected: $raisedOn, actual: $saved['id']);
		self::assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $saved['id']);
		self::assertSame(expected: 'case-1', actual: $saved['case']);
	}//end testUnderTheTaskStoreOnlyTheTaskIsWritten()

	/**
	 * A decidesk that does not answer leaves no task behind; an engine that refuses the task fails the request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testUnderTheTaskStoreARefusalStoresNothing(): void {
		$payload  = ['case' => 'case-1', 'advisor' => 'alice'];
		$settings = $this->createMock(SettingsService::class);
		$advice   = ['objectService' => $this->store(answer: []), 'register' => 'reg', 'data' => [], 'payload' => $payload];

		$silent = $this->createMock(AdviceDelegationService::class);
		$silent->method('raiseAdviceDecision')->willThrowException(new RuntimeException('down'));
		$tasks = $this->createMock(AdviceTaskStore::class);
		$tasks->method('writesTasks')->willReturn(true);
		$tasks->expects($this->never())->method('fileAdviceRequest');
		try {
			(new AdviceRequestFiling(delegation: $silent, settingsService: $settings, logger: new NullLogger(), taskStore: $tasks))->file(advice: $advice);
			self::fail('The filing should have failed closed.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString(needle: 'Decision service unavailable', haystack: $e->getMessage());
		}

		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-1');
		$refusing = $this->createMock(AdviceTaskStore::class);
		$refusing->method('writesTasks')->willReturn(true);
		$refusing->method('fileAdviceRequest')->willReturn('');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not be saved as a task');
		try {
			(new AdviceRequestFiling(delegation: $delegation, settingsService: $settings, logger: new NullLogger(), taskStore: $refusing))->file(advice: $advice);
		} finally {
			self::assertSame(expected: [], actual: $this->saves);
		}
	}//end testUnderTheTaskStoreARefusalStoresNothing()

	/**
	 * Builds a filing under the task store whose task answers $row, with $timer.
	 *
	 * @param AdviceTimerInterface $timer The timer.
	 * @param AdviceTaskStore      $tasks The mocked task store.
	 *
	 * @return array<string, mixed> The saved request.
	 */
	private function fileWithTimer(AdviceTimerInterface $timer, AdviceTaskStore $tasks): array {
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-1');
		$tasks->method('writesTasks')->willReturn(true);
		$tasks->method('fileAdviceRequest')->willReturn('task-1');
		$filing = new AdviceRequestFiling(
			delegation: $delegation,
			settingsService: $this->createMock(SettingsService::class),
			logger: new NullLogger(),
			taskStore: $tasks,
			timer: $timer
		);

		return $filing->file(
			advice: ['objectService' => $this->store(answer: []), 'register' => 'reg', 'data' => [], 'payload' => ['case' => 'case-1', 'deadline' => '2027-01-10']]
		);
	}//end fileWithTimer()

	/**
	 * The timer is armed from the task's due date and no row is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testTheTimerReadsTheTasksDueDate(): void {
		$tasks = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($tasks)->method('find')->willReturn(['id' => 'x', 'status' => 'requested', 'deadline' => '2027-01-12']);
		$tasks->expects($this->never())->method('followAdviceRequest');
		$timer = $this->createMock(AdviceTimerInterface::class);
		$timer->expects($this->once())->method('sync')
			->with($this->callback(static fn (array $advice): bool => $advice['deadline'] === '2027-01-12'))
			->willReturn(AdviceTimerInterface::ARMED);

		$this->fileWithTimer(timer: $timer, tasks: $tasks);

		self::assertSame(expected: [], actual: $this->saves);
	}//end testTheTimerReadsTheTasksDueDate()

	/**
	 * A request filed past its deadline ends through the timer path with outcome expired.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAnOverdueRequestExpiresItsTask(): void {
		$row   = ['id' => 'x', 'status' => 'requested', 'deadline' => '2020-01-01'];
		$tasks = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($tasks)->method('find')->willReturn($row);
		$tasks->expects($this->once())->method('followAdviceRequest')
			->with($this->callback(static fn (string $id): bool => $id !== ''), ['status' => 'expired'], $row)
			->willReturn(true);
		$timer = $this->createMock(AdviceTimerInterface::class);
		$timer->method('sync')->willReturn(AdviceTimerInterface::OVERDUE);

		$this->fileWithTimer(timer: $timer, tasks: $tasks);
	}//end testAnOverdueRequestExpiresItsTask()

	/**
	 * A timer that fails never fails the filing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testATimerThatFailsKeepsTheRequest(): void {
		$tasks = $this->createMock(AdviceTaskStore::class);
		$this->lookupOf($tasks)->method('find')->willReturn(['id' => 'x', 'status' => 'requested', 'deadline' => '2027-01-12']);
		$timer = $this->createMock(AdviceTimerInterface::class);
		$timer->method('sync')->willThrowException(new RuntimeException('engine down'));

		$saved = $this->fileWithTimer(timer: $timer, tasks: $tasks);

		self::assertSame(expected: 'task-1', actual: $saved['task']);
	}//end testATimerThatFailsKeepsTheRequest()

	/**
	 * A task-reads double wired as the store's lookup.
	 *
	 * @param \PHPUnit\Framework\MockObject\MockObject $store The store double.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The lookup double.
	 */
	private function lookupOf(\PHPUnit\Framework\MockObject\MockObject $store): \PHPUnit\Framework\MockObject\MockObject {
		$lookup = $this->createMock(\OCA\Dossiq\Service\Advice\AdviceTaskLookup::class);
		$store->method('lookup')->willReturn($lookup);

		return $lookup;
	}//end lookupOf()
}//end class
