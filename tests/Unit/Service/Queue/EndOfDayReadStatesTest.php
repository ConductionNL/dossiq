<?php

/**
 * Dossiq EndOfDayReadStatesTest.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeZone;
use OCA\Dossiq\Service\Queue\EndOfDayReadStates;
use OCA\Dossiq\Service\Queue\ReaderDay;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The reader's read state of the end-of-day candidates.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
 */
#[CoversClass(EndOfDayReadStates::class)]
#[UsesClass(ReaderDay::class)]
class EndOfDayReadStatesTest extends TestCase {

	private const UUID = '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	/**
	 * The reader's day.
	 *
	 * @return ReaderDay
	 */
	private function day(): ReaderDay {
		return new ReaderDay(userId: 'alice', today: '2026-12-22', zone: new DateTimeZone('Europe/Amsterdam'));
	}//end day()

	/**
	 * A read-state mapper that answers one moment, and records what it was asked.
	 *
	 * @param string|null $seen The last-seen moment, or null for no row.
	 *
	 * @return object
	 */
	private function mapper(?string $seen): object {
		return new class($seen) {
			/**
			 * What it was asked for.
			 *
			 * @var array<int, array<string, string>>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param string|null $seen The last-seen moment.
			 */
			public function __construct(private readonly ?string $seen) {
			}

			/**
			 * The read state row.
			 *
			 * @param string $userId     The reader.
			 * @param string $objectUuid The object.
			 *
			 * @return object|null
			 */
			public function findOne(string $userId, string $objectUuid): ?object {
				$this->asked[] = ['userId' => $userId, 'objectUuid' => $objectUuid];
				if ($this->seen === null) {
					return null;
				}

				$seen = $this->seen;
				return new class($seen) {
					/**
					 * Constructor.
					 *
					 * @param string $seen The last-seen moment.
					 */
					public function __construct(private readonly string $seen) {
					}

					/**
					 * The row as data.
					 *
					 * @return array<string, string>
					 */
					public function jsonSerialize(): array {
						return ['lastSeenAt' => $this->seen];
					}
				};
			}
		};
	}//end mapper()

	/**
	 * The service over a settings double that hands out the given classes.
	 *
	 * @param object|null     $mapper The read-state mapper.
	 * @param array|null      $task   What the task engine finds.
	 * @param \Throwable|null $failure What the settings throw, if anything.
	 *
	 * @return EndOfDayReadStates
	 */
	private function service(?object $mapper, ?array $task = null, ?\Throwable $failure = null): EndOfDayReadStates {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		if ($failure !== null) {
			$settings->method('getOpenRegisterClass')->willThrowException($failure);
		} else {
			$settings->method('getOpenRegisterClass')->willReturn($mapper);
		}

		$settings->method('getObjectService')->willReturn(null);
		$tasks = $this->createMock(originalClassName: EngineTaskGateway::class);
		$tasks->method('find')->willReturn($task);

		return new EndOfDayReadStates(settings: $settings, tasks: $tasks, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end service()

	/**
	 * A case named by its uuid is read by that uuid, and counts when seen today.
	 *
	 * @return void
	 */
	public function testCaseByUuidOpenedToday(): void {
		$mapper = $this->mapper(seen: '2026-12-22T09:00:00+00:00');
		$opened = $this->service(mapper: $mapper)->openedToday(item: ['subjectType' => 'case', 'subjectId' => self::UUID], day: $this->day());

		$this->assertTrue(condition: $opened);
		$this->assertSame(expected: [['userId' => 'alice', 'objectUuid' => self::UUID]], actual: $mapper->asked);
	}//end testCaseByUuidOpenedToday()

	/**
	 * A read state from another day, or none at all, does not count.
	 *
	 * @return void
	 */
	public function testNotOpenedToday(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];

		$day = $this->day();

		$this->assertFalse(condition: $this->service(mapper: $this->mapper(seen: '2026-12-20T09:00:00+00:00'))->openedToday(item: $item, day: $day));
		$this->assertFalse(condition: $this->service(mapper: $this->mapper(seen: null))->openedToday(item: $item, day: $day));
		$this->assertFalse(condition: $this->service(mapper: null)->openedToday(item: $item, day: $day));
	}//end testNotOpenedToday()

	/**
	 * A task is read through the task engine's uuid; an unknown task is not opened.
	 *
	 * @return void
	 */
	public function testTaskReadsThroughTheEngineUuid(): void {
		$mapper = $this->mapper(seen: '2026-12-22T09:00:00+00:00');
		$item   = ['subjectType' => 'task', 'subjectId' => 't-1'];

		$this->assertTrue(condition: $this->service(mapper: $mapper, task: ['id' => 'engine-uuid'])->openedToday(item: $item, day: $this->day()));
		$this->assertSame(expected: 'engine-uuid', actual: $mapper->asked[0]['objectUuid']);
		$this->assertFalse(condition: $this->service(mapper: $mapper, task: null)->openedToday(item: $item, day: $this->day()));
	}//end testTaskReadsThroughTheEngineUuid()

	/**
	 * A case without a uuid needs the register's object service; without it nothing was opened.
	 *
	 * @return void
	 */
	public function testCaseWithoutUuidAndNoObjectServiceIsNotOpened(): void {
		$item = ['subjectType' => 'case', 'subjectId' => 'not-a-uuid'];

		$service = $this->service(mapper: $this->mapper(seen: '2026-12-22T09:00:00+00:00'));
		$this->assertFalse(condition: $service->openedToday(item: $item, day: $this->day()));
	}//end testCaseWithoutUuidAndNoObjectServiceIsNotOpened()

	/**
	 * A read state that cannot be answered counts as not opened.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsNotOpened(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];

		$service = $this->service(mapper: null, failure: new RuntimeException('boom'));
		$this->assertFalse(condition: $service->openedToday(item: $item, day: $this->day()));
	}//end testAFailingLookupIsNotOpened()
}//end class
