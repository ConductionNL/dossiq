<?php

/**
 * The "Close out your day" lists, worked out on the server: opened today is
 * the register's read state, recorded today is the reader's own notes of
 * today, and the rest feeds "First thing tomorrow" (end-of-day-manifest).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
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
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Dossiq\Service\Queue\EndOfDayRowMeta;
use OCA\Dossiq\Service\Queue\EndOfDayService;
use OCA\Dossiq\Service\Queue\PersonalQueueService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for {@see EndOfDayService}.
 */
class EndOfDayServiceTest extends TestCase {

	/**
	 * The ids the fake ObjectService was asked to find, in order.
	 *
	 * @var list<string>
	 */
	private array $finds = [];

	/**
	 * The service over a queue, read states and notes.
	 *
	 * @param list<array<string, mixed>>        $items       The queue items.
	 * @param array<string, string>             $lastSeen    Last seen moment per case id, or per task engine uuid ('engine-<id>').
	 * @param array<string, list<array<string, mixed>>> $notes Notes per subject id.
	 * @param list<array<string, mixed>>        $unavailable Sources that could not be read.
	 *
	 * @return EndOfDayService The service.
	 */
	private function service(array $items, array $lastSeen, array $notes, array $unavailable=[], array $entryKinds=[]): EndOfDayService {
		$queue = $this->createMock(PersonalQueueService::class);
		$queue->method('forPerson')->willReturn(['items' => $items, 'unavailable' => $unavailable]);

		$this->finds = [];
		$objectService = new class($this->finds) {
			/**
			 * @param list<string> $finds The ids asked for, in order.
			 */
			public function __construct(private array &$finds) {
			}

			/**
			 * @param string $id       The uuid.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object The object, its own `updated` always today.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): object {
				$this->finds[] = $id;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'task') {
					throw new RuntimeException('not an object');
				}

				return new class($id) {
					/**
					 * @param string $uuid The uuid.
					 */
					public function __construct(public string $uuid) {
					}

					/**
					 * @return array<string, mixed> The case, numbered after its uuid.
					 */
					public function jsonSerialize(): array {
						return ['uuid' => $this->uuid, 'identifier' => 'N-' . $this->uuid, 'title' => 'Case ' . $this->uuid];
					}
				};
			}
		};
		$readState = new class($lastSeen) {
			/**
			 * @param array<string, string> $lastSeen Last seen per uuid.
			 */
			public function __construct(private array $lastSeen) {
			}

			/**
			 * @param object      $object The object.
			 * @param string|null $userId The reader.
			 *
			 * @return object|null The state.
			 */
			public function readStateFor(object $object, ?string $userId=null): ?object {
				$seen = ($this->lastSeen[$object->uuid] ?? null);
				if ($seen === null) {
					return null;
				}

				return new class($seen) {
					/**
					 * @param string $seen The moment.
					 */
					public function __construct(private string $seen) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return ['lastSeenAt' => $this->seen];
					}
				};
			}
		};
		$noteService = new class($notes) {
			/**
			 * @param array<string, list<array<string, mixed>>> $notes Notes per uuid.
			 */
			public function __construct(private array $notes) {
			}

			/**
			 * @param string $objectUuid The uuid.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function getNotesForObject(string $objectUuid): array {
				return ($this->notes[$objectUuid] ?? []);
			}
		};

		// The read states by uuid, as OpenRegister's ObjectReadStateMapper answers them.
		$readStates = new class($lastSeen) {
			/**
			 * @param array<string, string> $lastSeen Last seen per uuid.
			 */
			public function __construct(private array $lastSeen) {
			}

			/**
			 * @param string $userId     The reader.
			 * @param string $objectUuid The uuid.
			 *
			 * @return object|null The state.
			 */
			public function findOne(string $userId, string $objectUuid): ?object {
				$seen = ($this->lastSeen[$objectUuid] ?? null);
				if ($seen === null) {
					return null;
				}

				return new class($seen) {
					/**
					 * @param string $seen The moment.
					 */
					public function __construct(private string $seen) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return ['lastSeenAt' => $this->seen];
					}
				};
			}
		};
		// The timeline's record per note id, as OpenRegister's TimelineWriteService answers it:
		// a typed note's record has no kind, a written entry's names its kind.
		$timeline = new class($entryKinds) {
			/**
			 * @param array<int, string|null> $kinds The record's kind per note id; absent means no record, 'unreadable' throws.
			 */
			public function __construct(private array $kinds) {
			}

			/**
			 * @param int $commentId The note id.
			 *
			 * @return object|null The record.
			 */
			public function entryForNote(int $commentId): ?object {
				if (array_key_exists($commentId, $this->kinds) === false) {
					return null;
				}

				if ($this->kinds[$commentId] === 'unreadable') {
					throw new \RuntimeException('timeline down');
				}

				return new class($this->kinds[$commentId]) {
					/**
					 * @param string|null $kind The kind.
					 */
					public function __construct(private ?string $kind) {
					}

					/**
					 * @return string|null
					 */
					public function getKind(): ?string {
						return $this->kind;
					}
				};
			}
		};
		// The task engine knows a task by its id and answers its uuid.
		$tasks = $this->createMock(EngineTaskGateway::class);
		$tasks->method('find')->willReturnCallback(
			static fn (string $taskId): array => ['id' => 'engine-' . $taskId, 'title' => 'Task ' . $taskId]
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static fn (string $class): object => match (true) {
				str_ends_with($class, 'ReadStateService') => $readState,
				str_ends_with($class, 'ObjectReadStateMapper') => $readStates,
				str_ends_with($class, 'TimelineWriteService') => $timeline,
				default => $noteService,
			}
		);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => $default
		);
		// Nextcloud's IL10N::t() fills `%s` / `%1$s` with vsprintf and leaves
		// `{name}` as written, so the fake does the same.
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf($text, array_values($parameters))
		);

		$rowMeta = new EndOfDayRowMeta(settings: $settings, tasks: $tasks, l10n: $l10n, logger: new NullLogger());

		return new EndOfDayService(queue: $queue, settings: $settings, l10n: $l10n, logger: new NullLogger(), tasks: $tasks, rowMeta: $rowMeta);
	}//end service()

	/**
	 * A queue item.
	 *
	 * @param string      $type  case or task.
	 * @param string      $id    The subject id.
	 * @param string|null $dueAt The term.
	 *
	 * @return array<string, mixed>
	 */
	private function item(string $type, string $id, ?string $dueAt=null): array {
		$route = 'CaseDetail';
		if ($type === 'task') {
			$route = 'TaskDetail';
		}

		return [
			'id' => $type . 's:' . $type . ':' . $id,
			'subjectType' => $type,
			'subjectId' => $id,
			'title' => 'Item ' . $id,
			'dueAt' => $dueAt,
			'route' => ['name' => $route, 'params' => ['id' => $id]],
		];
	}//end item()

	/**
	 * Wednesday 20 October 2026, 17:00 in Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-20 17:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * Opened today without a note is open; with the reader's note of today it
	 * is recorded, with the note and its time; a colleague's note does not count.
	 *
	 * @return void
	 */
	public function testSortsTheDayIntoOpenAndRecorded(): void {
		$day = $this->service(
			items: [$this->item('case', 'c1'), $this->item('case', 'c2'), $this->item('case', 'c3'), ['id' => 'm', 'subjectType' => 'mention', 'subjectId' => 'x']],
			lastSeen: ['c1' => '2026-10-20T08:15:00+00:00', 'c2' => '2026-10-20T09:00:00+00:00', 'c3' => '2026-10-20T10:00:00+00:00'],
			notes: [
				'c2' => [['actorId' => 'pieter', 'message' => 'Gebeld met de indiener', 'createdAt' => '2026-10-20T13:40:00+00:00']],
				'c3' => [['actorId' => 'anouk', 'message' => 'Van een collega', 'createdAt' => '2026-10-20T11:00:00+00:00']],
			]
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(['cases:case:c1', 'cases:case:c3'], array_column($day['open'], 'id'));
		$this->assertSame(['cases:case:c2'], array_column($day['recorded'], 'id'));
		$this->assertSame('Gebeld met de indiener', $day['recorded'][0]['note']);
		$this->assertSame('15:40', $day['recorded'][0]['recordedTime']);
		$this->assertSame(3, $day['opened']);
		$this->assertSame('/apps/openregister/api/objects/dossiq/case/c1/notes', $day['open'][0]['notesUrl']);
		$this->assertSame(['CaseDetail', 'c1'], [$day['open'][0]['routeName'], $day['open'][0]['routeId']]);
		$this->assertSame(expected: 'N-c1', actual: $day['open'][0]['meta']);
		$this->assertSame(expected: 'N-c2 · 15:40', actual: $day['recorded'][0]['recordedMeta']);
	}//end testSortsTheDayIntoOpenAndRecorded()

	/**
	 * A row's title opens the item's own route, also when that route names
	 * another id than the subject; the notes stay on the subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	public function testARowOpensTheRouteOfItsItem(): void {
		$item = $this->item(type: 'case', id: 'c1');
		$item['route'] = ['name' => 'CaseDetail', 'params' => ['id' => 'shown-case']];
		$day = $this->service(items: [$item], lastSeen: ['c1' => '2026-10-20T08:15:00+00:00'], notes: [])->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(expected: 'shown-case', actual: $day['open'][0]['routeId']);
		$this->assertSame(expected: '/apps/openregister/api/objects/dossiq/case/c1/notes', actual: $day['open'][0]['notesUrl']);
	}//end testARowOpensTheRouteOfItsItem()

	/**
	 * "Opened today" is the reader's read state, not the object's own update:
	 * an object changed today that the reader last saw yesterday is not listed.
	 *
	 * @return void
	 */
	public function testOpenedTodayIsTheReadStateNotTheObjectsUpdate(): void {
		$day = $this->service(
			items: [$this->item('case', 'c1')],
			lastSeen: ['c1' => '2026-10-19T15:00:00+00:00'],
			notes: []
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame([], $day['open']);
		$this->assertSame(0, $day['opened']);
	}//end testOpenedTodayIsTheReadStateNotTheObjectsUpdate()

	/**
	 * A task lives in the task engine, not in the register: its read state is
	 * the one of its engine uuid, so a task the reader opened today is listed
	 * and one opened yesterday is not.
	 *
	 * @return void
	 */
	public function testATaskOpenedTodayIsReadThroughTheTaskEngine(): void {
		$day = $this->service(
			items: [$this->item('task', 't1'), $this->item('task', 't2')],
			lastSeen: ['engine-t1' => '2026-10-20T09:30:00+00:00', 'engine-t2' => '2026-10-19T09:30:00+00:00'],
			notes: []
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(['tasks:task:t1'], array_column($day['open'], 'id'));
		$this->assertSame('/apps/openregister/api/flow-tasks/t1/notes', $day['open'][0]['notesUrl']);
		$this->assertSame('0 cases, 1 tasks', $day['figures'][0]['note']);
	}//end testATaskOpenedTodayIsReadThroughTheTaskEngine()

	/**
	 * A case named by its uuid is answered from the reader's read-state row by
	 * that uuid, without reading the case itself: one opened yesterday is never
	 * found, one opened today only for the line under its row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	public function testACaseNamedByItsUuidIsReadWithoutReadingTheCase(): void {
		$today = '08b3720b-0f7a-4145-b11b-eb28977e740a';
		$yesterday = 'eb49024c-60f8-464f-9760-3c436ac0518c';
		$day = $this->service(
			items: [$this->item(type: 'case', id: $today), $this->item(type: 'case', id: $yesterday)],
			lastSeen: [$today => '2026-10-20T09:30:00+00:00', $yesterday => '2026-10-19T09:30:00+00:00'],
			notes: []
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(expected: ['cases:case:' . $today], actual: array_column(array: $day['open'], column_key: 'id'));
		$this->assertSame(expected: 'N-' . $today, actual: $day['open'][0]['meta']);
		$this->assertSame(expected: [$today], actual: $this->finds);
	}//end testACaseNamedByItsUuidIsReadWithoutReadingTheCase()

	/**
	 * A timeline entry the app wrote under the reader's name (the term that
	 * started when they created the case) is not a note they recorded: the
	 * case stays open. The reader's typed note of today, whose record has no
	 * kind, still records the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	public function testAWrittenTimelineEntryIsNotARecordedNote(): void {
		$day = $this->service(
			items: [$this->item('case', 'c1'), $this->item('case', 'c2')],
			lastSeen: ['c1' => '2026-10-20T08:15:00+00:00', 'c2' => '2026-10-20T09:00:00+00:00'],
			notes: [
				'c1' => [['id' => 11, 'actorId' => 'pieter', 'message' => 'Termijn gestart bij zaak-aanmaak', 'createdAt' => '2026-10-20T08:14:00+00:00']],
				'c2' => [
					['id' => 21, 'actorId' => 'pieter', 'message' => 'Fasetermijn gestart', 'createdAt' => '2026-10-20T14:00:00+00:00'],
					['id' => 22, 'actorId' => 'pieter', 'message' => 'Gebeld met de indiener', 'createdAt' => '2026-10-20T13:40:00+00:00'],
				],
			],
			entryKinds: [11 => 'termijngebeurtenis', 21 => 'termijngebeurtenis', 22 => null]
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(['cases:case:c1'], array_column($day['open'], 'id'));
		$this->assertSame(['cases:case:c2'], array_column($day['recorded'], 'id'));
		$this->assertSame('Gebeld met de indiener', $day['recorded'][0]['note']);
	}//end testAWrittenTimelineEntryIsNotARecordedNote()

	/**
	 * A note recorded today is listed again on the next read, so the list
	 * survives a reload; a task's note goes to the task's own endpoint.
	 *
	 * @return void
	 */
	public function testRecordedTodaySurvivesAReloadAndATaskRecordsOnTheTask(): void {
		$service = $this->service(
			items: [$this->item('task', 't1')],
			lastSeen: [],
			notes: ['t1' => [['actorId' => 'pieter', 'message' => 'Advies gelezen', 'createdAt' => '2026-10-20T07:30:00+00:00']]]
		);

		$first = $service->dayFor(userId: 'pieter', now: $this->now());
		$again = $service->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame($first['recorded'], $again['recorded']);
		$this->assertSame('/apps/openregister/api/flow-tasks/t1/notes', $first['recorded'][0]['notesUrl']);
		$this->assertSame('Task', $first['recorded'][0]['kindLabel']);
	}//end testRecordedTodaySurvivesAReloadAndATaskRecordsOnTheTask()

	/**
	 * First thing tomorrow: what the reader did not open today whose term ends
	 * by tomorrow, soonest first, two at most.
	 *
	 * @return void
	 */
	public function testFirstThingTomorrowIsWhatIsDueAndNotOpened(): void {
		$day = $this->service(
			items: [
				$this->item('case', 'late', '2026-10-17'),
				$this->item('case', 'tomorrow', '2026-10-21'),
				$this->item('case', 'today', '2026-10-20'),
				$this->item('case', 'later', '2026-10-30'),
				$this->item('case', 'opened', '2026-10-19'),
			],
			lastSeen: ['opened' => '2026-10-20T08:00:00+00:00'],
			notes: []
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame(['cases:case:late', 'cases:case:today'], array_column($day['tomorrow'], 'id'));
	}//end testFirstThingTomorrowIsWhatIsDueAndNotOpened()

	/**
	 * The figures and the sentence for a queue source that could not be read.
	 *
	 * @return void
	 */
	public function testFiguresAndWhatCouldNotBeRead(): void {
		$day = $this->service(
			items: [$this->item('case', 'c1'), $this->item('task', 't1')],
			lastSeen: ['c1' => '2026-10-20T08:00:00+00:00'],
			notes: ['t1' => [['actorId' => 'pieter', 'message' => 'x', 'createdAt' => '2026-10-20T08:00:00+00:00']]],
			unavailable: [['source' => 'tasks', 'label' => 'Tasks']]
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame([2, 1], array_column($day['figures'], 'value'));
		$this->assertSame('1 cases, 1 tasks', $day['figures'][0]['note']);
		$this->assertSame('of the 2', $day['figures'][1]['note']);
		$this->assertSame('Tasks could not be read, so this list is incomplete.', $day['unavailableText']);
	}//end testFiguresAndWhatCouldNotBeRead()
	/**
	 * A note whose timeline record cannot be read counts as the reader's own
	 * note: an unreadable timeline never hides a recorded case.
	 *
	 * @return void
	 */
	public function testAnUnreadableTimelineRecordCountsAsANote(): void {
		$day = $this->service(
			items: [$this->item('case', 'c1')],
			lastSeen: ['c1' => '2026-10-20T08:15:00+00:00'],
			notes: [
				'c1' => [['id' => 31, 'actorId' => 'pieter', 'message' => 'Gebeld met de indiener', 'createdAt' => '2026-10-20T13:40:00+00:00']],
			],
			entryKinds: [31 => 'unreadable']
		)->dayFor(userId: 'pieter', now: $this->now());

		$this->assertSame([], array_column($day['open'], 'id'));
		$this->assertSame(['cases:case:c1'], array_column($day['recorded'], 'id'));
		$this->assertSame('Gebeld met de indiener', $day['recorded'][0]['note']);
	}//end testAnUnreadableTimelineRecordCountsAsANote()
}//end class
