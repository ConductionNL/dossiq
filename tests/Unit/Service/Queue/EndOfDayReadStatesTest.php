<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether the reader opened a queue item today, by the register's read state.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeZone;
use OCA\Dossiq\Service\Queue\EndOfDayReadStates;
use OCA\Dossiq\Service\Queue\ReaderDay;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\Dossiq\Service\Queue\EndOfDayReadStates
 * @uses \OCA\Dossiq\Service\Queue\ReaderDay
 */
class EndOfDayReadStatesTest extends TestCase {

	private const UUID = '0b6f4c1e-1111-4222-8333-444455556666';

	/**
	 * Build the subject over a read-state mapper that answers a last-seen moment.
	 *
	 * @param string|null $seen The last seen moment, or null for no read state.
	 * @param object|null $tasks The task gateway double, or null for a gateway that finds nothing.
	 *
	 * @return EndOfDayReadStates The subject.
	 */
	private function subject(?string $seen, ?object $tasks = null): EndOfDayReadStates {
		$state = $seen === null ? null : new class($seen) {
			public function __construct(
				private readonly string $seen,
			) {
			}

			public function jsonSerialize(): array {
				return ['lastSeenAt' => $this->seen];
			}
		};
		$mapper = new class($state) {
			public function __construct(
				private readonly ?object $state,
			) {
			}

			public function findOne(string $userId, string $objectUuid): ?object {
				return $this->state;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($mapper);
		$gateway = $this->createMock(EngineTaskGateway::class);
		$gateway->method('find')->willReturn($tasks === null ? null : ['id' => self::UUID]);

		return new EndOfDayReadStates($settings, $gateway, new NullLogger());
	}//end subject()

	/**
	 * The reader's day.
	 *
	 * @return ReaderDay The day.
	 */
	private function day(): ReaderDay {
		return new ReaderDay('alice', '2026-12-22', new DateTimeZone('Europe/Amsterdam'));
	}//end day()

	/**
	 * A case read today counts as opened.
	 *
	 * @return void
	 */
	public function testCaseOpenedToday(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];
		$this->assertTrue($this->subject('2026-12-22T09:00:00+01:00')->openedToday($item, $this->day()));
	}//end testCaseOpenedToday()

	/**
	 * A case read yesterday does not count.
	 *
	 * @return void
	 */
	public function testCaseOpenedYesterdayDoesNotCount(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];
		$this->assertFalse($this->subject('2026-12-21T09:00:00+01:00')->openedToday($item, $this->day()));
	}//end testCaseOpenedYesterdayDoesNotCount()

	/**
	 * No read state means not opened.
	 *
	 * @return void
	 */
	public function testNoReadStateIsNotOpened(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];
		$this->assertFalse($this->subject(null)->openedToday($item, $this->day()));
	}//end testNoReadStateIsNotOpened()

	/**
	 * A task is looked up through the engine; an unknown task is not opened.
	 *
	 * @return void
	 */
	public function testTaskReadStateGoesThroughTheEngine(): void {
		$item = ['subjectType' => 'task', 'subjectId' => 'task-1'];
		$this->assertTrue($this->subject('2026-12-22T10:00:00+01:00', new \stdClass())->openedToday($item, $this->day()));
		$this->assertFalse($this->subject('2026-12-22T10:00:00+01:00')->openedToday($item, $this->day()));
	}//end testTaskReadStateGoesThroughTheEngine()

	/**
	 * A case named otherwise than by uuid, with no object service, is not opened.
	 *
	 * @return void
	 */
	public function testCaseWithoutObjectServiceIsNotOpened(): void {
		$item = ['subjectType' => 'case', 'subjectId' => 'not-a-uuid'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$subject = new EndOfDayReadStates($settings, $this->createMock(EngineTaskGateway::class), new NullLogger());
		$this->assertFalse($subject->openedToday($item, $this->day()));
	}//end testCaseWithoutObjectServiceIsNotOpened()

	/**
	 * A register that throws is swallowed: not opened.
	 *
	 * @return void
	 */
	public function testRegisterErrorMeansNotOpened(): void {
		$item = ['subjectType' => 'case', 'subjectId' => self::UUID];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willThrowException(new \RuntimeException('down'));
		$subject = new EndOfDayReadStates($settings, $this->createMock(EngineTaskGateway::class), new NullLogger());
		$this->assertFalse($subject->openedToday($item, $this->day()));
	}//end testRegisterErrorMeansNotOpened()
}//end class
