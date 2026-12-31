<?php

/**
 * A submission received after its case's closing date is refused, naming the date
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\SubmissionClosingDateMarker::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Support\CaseFieldValue::class)]
class SubmissionClosingDateMarkerTest extends TestCase {

	/**
	 * The tender case the bids are submitted to.
	 */
	private const TENDER = 'b84067ac-35ec-55b5-bf17-975206ce32f2';

	/**
	 * Reads the case a submission names.
	 *
	 * @var CaseObjectReaderInterface&MockObject
	 */
	private CaseObjectReaderInterface&MockObject $cases;

	/**
	 * Today, as the administrator's calendar has it.
	 *
	 * @var string
	 */
	private string $today = '2026-11-15';

	/**
	 * Set up the case reader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cases = $this->createMock(CaseObjectReaderInterface::class);
	}//end setUp()

	/**
	 * The marker, with the bid schema configured and dates read as calendar days.
	 *
	 * @return SubmissionClosingDateMarker
	 */
	private function guard(): SubmissionClosingDateMarker {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'bid_schema' ? 'bid-schema-id' : '')
		);

		$dates = $this->createMock(CaseDateNormaliserInterface::class);
		$dates->method('toCalendarDateOrNull')->willReturnCallback(
			static fn (mixed $value): ?string => (is_string($value) === true && $value !== '' ? substr($value, 0, 10) : null)
		);
		$dates->method('todayAsCalendarDate')->willReturnCallback(fn (): string => $this->today);

		return new SubmissionClosingDateMarker(
			settingsService: $settings,
			cases: $this->cases,
			dates: $dates,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end guard()

	/**
	 * A bid on the tender, as it will be created.
	 *
	 * @param array<string, mixed> $fields   The bid's fields.
	 * @param string               $schemaId The schema it is saved in.
	 *
	 * @return ObjectEntity
	 */
	private function bid(array $fields, string $schemaId = 'bid-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(array_merge(['tender' => self::TENDER, 'supplier' => 'supplier-1', 'state' => 'received'], $fields));
		$entity->setSchema($schemaId);

		return $entity;
	}//end bid()

	/**
	 * The tender case closes on this day.
	 *
	 * @param array<string, mixed>|null $case The case the reader returns.
	 *
	 * @return void
	 */
	private function tenderIs(?array $case): void {
		$this->cases->method('fetchCaseById')->with(self::TENDER)->willReturn($case);
	}//end tenderIs()

	/**
	 * Create the bid and return the event.
	 *
	 * @param ObjectEntity $bid The bid.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function create(ObjectEntity $bid): ObjectCreatingEvent {
		$event = new ObjectCreatingEvent($bid);
		$this->guard()->handle($event);

		return $event;
	}//end create()

	/**
	 * What the marker wrote on the bid.
	 *
	 * @param ObjectCreatingEvent $event The create.
	 *
	 * @return array{0: mixed, 1: mixed}
	 */
	private function marked(ObjectCreatingEvent $event): array {
		$bid = $event->getObject()->getObject();

		return [($bid['timeliness'] ?? null), ($bid['closedOn'] ?? null)];
	}//end marked()

	/**
	 * A bid received the day after the closing date is kept, marked late with the closing day.
	 *
	 * @return void
	 */
	public function testALateBidIsKeptMarkedLateWithTheClosingDay(): void {
		$this->tenderIs(['id' => self::TENDER, 'sluiting' => '2026-11-14']);

		$event = $this->create($this->bid(['submittedAt' => '2026-11-15T09:00:00+01:00']));

		$this->assertFalse($event->isPropagationStopped(), 'a late bid is never refused');
		$this->assertSame([], $event->getErrors());
		$this->assertSame([SubmissionClosingDateMarker::LATE, '2026-11-14'], $this->marked($event));
		$this->assertSame('received', $event->getObject()->getObject()['state'], 'it stays received, out of the evaluation');
	}//end testALateBidIsKeptMarkedLateWithTheClosingDay()

	/**
	 * A bid received on the closing day itself is on time.
	 *
	 * @return void
	 */
	public function testABidOnTheClosingDayIsOnTime(): void {
		$this->tenderIs(['id' => self::TENDER, 'sluiting' => '2026-11-15']);

		$event = $this->create($this->bid(['submittedAt' => '2026-11-15T23:30:00+01:00']));

		$this->assertSame([SubmissionClosingDateMarker::ON_TIME, '2026-11-15'], $this->marked($event));
	}//end testABidOnTheClosingDayIsOnTime()

	/**
	 * A bid without a moment of receipt is received today, and today is after the closing day.
	 *
	 * @return void
	 */
	public function testABidWithoutAMomentIsReceivedToday(): void {
		$this->today = '2026-11-20';
		$this->tenderIs(['id' => self::TENDER, 'sluiting' => '2026-11-14']);

		$this->assertSame(SubmissionClosingDateMarker::LATE, $this->marked($this->create($this->bid([])))[0]);
	}//end testABidWithoutAMomentIsReceivedToday()

	/**
	 * The closing day is read from the case's answered properties as well.
	 *
	 * @return void
	 */
	public function testTheClosingDayIsReadFromTheCasesProperties(): void {
		$this->tenderIs(['id' => self::TENDER, 'properties' => [['name' => 'other', 'value' => 'x'], ['name' => 'sluiting', 'value' => '2026-11-01']]]);

		$this->assertSame([SubmissionClosingDateMarker::LATE, '2026-11-01'], $this->marked($this->create($this->bid(['submittedAt' => '2026-11-02']))));
	}//end testTheClosingDayIsReadFromTheCasesProperties()

	/**
	 * A tender without a closing date, or a case that cannot be found, marks nothing.
	 *
	 * @return void
	 */
	public function testNoClosingDateMarksNothing(): void {
		$this->cases->method('fetchCaseById')->willReturnOnConsecutiveCalls(['id' => self::TENDER, 'title' => 'Open'], null);

		$this->assertSame([null, null], $this->marked($this->create($this->bid(['submittedAt' => '2030-01-01']))));
		$this->assertSame([null, null], $this->marked($this->create($this->bid(['submittedAt' => '2030-01-01']))));
	}//end testNoClosingDateMarksNothing()

	/**
	 * A record of another schema is not a submission and is never looked up.
	 *
	 * @return void
	 */
	public function testARecordOfAnotherSchemaIsLeftAlone(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');

		$this->assertSame([null, null], $this->marked($this->create($this->bid(['submittedAt' => '2030-01-01'], 'evaluation-schema-id'))));
	}//end testARecordOfAnotherSchemaIsLeftAlone()

	/**
	 * A bid that names no tender is not checked.
	 *
	 * @return void
	 */
	public function testABidWithoutATenderIsNotChecked(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');

		$this->assertSame([null, null], $this->marked($this->create($this->bid(['tender' => null, 'submittedAt' => '2030-01-01']))));
	}//end testABidWithoutATenderIsNotChecked()

	/**
	 * An update of a bid, and any other event, is left alone.
	 *
	 * @return void
	 */
	public function testOnlyACreateIsMarked(): void {
		$this->cases->expects($this->never())->method('fetchCaseById');

		$update = $this->createMock(ObjectUpdatingEvent::class);
		$update->expects($this->never())->method('setErrors');
		$this->guard()->handle($update);
		$this->guard()->handle(new Event());
	}//end testOnlyACreateIsMarked()
}//end class
