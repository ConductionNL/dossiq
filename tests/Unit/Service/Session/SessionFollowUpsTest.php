<?php

/**
 * What follows a session plan: the meeting, the history entry and the log of a refusal.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-planned-session-opens-as-a-meeting-in-the-decision-app-req-css-6
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Service\Session\CaseSessionMarks;
use OCA\Dossiq\Service\Session\SessionDefinition;
use OCA\Dossiq\Service\Session\SessionFollowUps;
use OCA\Dossiq\Service\Session\SessionMeeting;
use OCA\Dossiq\Service\Session\SessionWrite;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Session\SessionFollowUps::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionWrite::class)]
class SessionFollowUpsTest extends TestCase {

	/**
	 * Without the decision app no meeting is opened, and without a timeline nothing is recorded.
	 *
	 * @return void
	 */
	public function testWithoutItsPartsNothingFollows(): void {
		$followUps = new SessionFollowUps();

		self::assertSame(expected: '', actual: $followUps->openMeeting(session: ['id' => 's-1'], location: ['dossiq', 'hearingSession']));
		$followUps->recordPlanned(write: $this->write(label: 'Hearing'), session: ['id' => 's-1']);
		$followUps->saveRefused(caseId: 'case-1', error: new RuntimeException('refused'));
		$this->addToAssertionCount(count: 1);
	}//end testWithoutItsPartsNothingFollows()

	/**
	 * A session without a label is recorded under its key, with the stored id from `@self`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function testASessionWithoutALabelIsRecordedUnderItsKey(): void {
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->expects($this->once())->method('record')->with(
			'case-1',
			TimelineKindsInterface::SESSION,
			'hearing planned for 2026-10-20 10:00',
			[
				'act'           => 'planned',
				'sessionId'     => 's-9',
				'sessionKey'    => 'hearing',
				'scheduledDate' => '2026-10-20T10:00:00+00:00',
			],
		)->willReturn('entry-1');

		(new SessionFollowUps(timeline: $timeline))->recordPlanned(write: $this->write(label: ''), session: ['@self' => ['id' => 's-9']]);
	}//end testASessionWithoutALabelIsRecordedUnderItsKey()

	/**
	 * Planning marks the case with when the session takes place, and recording minutes marks it too,
	 * so the case's checklist ticks both steps; this holds without a timeline as well.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function testPlanningAndMinutesMarkTheCase(): void {
		$marks = $this->createMock(originalClassName: CaseSessionMarks::class);
		$marks->expects($this->once())->method('planned')->with(
			'case-1',
			$this->callback(static fn (DateTimeImmutable $when): bool => $when->format(DATE_ATOM) === '2026-10-20T10:00:00+00:00')
		)->willReturn(true);
		$marks->expects($this->once())->method('minutesRecorded')->with('case-1')->willReturn(true);

		$followUps = new SessionFollowUps(marks: $marks);
		$followUps->recordPlanned(write: $this->write(label: 'Hearing'), session: ['id' => 's-1']);
		$followUps->recordMinutes(session: ['id' => 's-1', 'case' => 'case-1']);
	}//end testPlanningAndMinutesMarkTheCase()

	/**
	 * A planned session opens as a meeting, and the meeting's id is answered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-planned-session-opens-as-a-meeting-in-the-decision-app-req-css-6
	 */
	public function testAPlannedSessionOpensAsAMeeting(): void {
		$meetings = $this->createMock(originalClassName: SessionMeeting::class);
		$meetings->expects($this->once())->method('open')
			->with(['id' => 's-1'], ['dossiq', 'hearingSession'])
			->willReturn('meeting-7');

		self::assertSame(expected: 'meeting-7', actual: (new SessionFollowUps(meetings: $meetings))->openMeeting(session: ['id' => 's-1'], location: ['dossiq', 'hearingSession']));
	}//end testAPlannedSessionOpensAsAMeeting()

	/**
	 * Minutes on a session whose case is an embedded object mark that case by its id, or else its uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function testMinutesOnAnEmbeddedCaseMarkItsId(): void {
		$marks = $this->createMock(originalClassName: CaseSessionMarks::class);
		$marks->expects($this->exactly(2))->method('minutesRecorded')
			->willReturnCallback(function (string $caseId): bool {
				static $expected = ['case-2', 'case-3'];
				$this->assertSame(array_shift($expected), $caseId);
				return true;
			});

		$followUps = new SessionFollowUps(marks: $marks);
		$followUps->recordMinutes(session: ['case' => ['id' => 'case-2']]);
		$followUps->recordMinutes(session: ['case' => ['uuid' => 'case-3']]);
	}//end testMinutesOnAnEmbeddedCaseMarkItsId()

	/**
	 * A refused session is logged with the case and the register's own words.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	public function testARefusedSessionIsLoggedWithItsCause(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->anything(),
			['caseId' => 'case-1', 'exception' => 'chairperson is not a uuid'],
		);

		(new SessionFollowUps(logger: $logger))->saveRefused(caseId: 'case-1', error: new RuntimeException('chairperson is not a uuid'));
	}//end testARefusedSessionIsLoggedWithItsCause()

	/**
	 * A planned hearing on case-1 at 2026-10-20 10:00 UTC.
	 *
	 * @param string $label The declared label.
	 *
	 * @return SessionWrite The write.
	 */
	private function write(string $label): SessionWrite {
		$write             = new SessionWrite();
		$write->caseId     = 'case-1';
		$write->definition = new SessionDefinition(config: ['key' => 'hearing', 'label' => $label]);
		$write->scheduled  = new DateTimeImmutable('2026-10-20T10:00:00+00:00');

		return $write;
	}//end write()
}//end class
