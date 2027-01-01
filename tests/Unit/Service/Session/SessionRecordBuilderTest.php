<?php

/**
 * Tests for SessionRecordBuilder.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard;
use OCA\Dossiq\Service\Session\SessionDefinition;
use OCA\Dossiq\Service\Session\SessionRecordBuilder;
use OCA\Dossiq\Service\Session\SessionWrite;
use PHPUnit\Framework\TestCase;

/**
 * The records a planned or waived session is saved as.
 */
class SessionRecordBuilderTest extends TestCase {

	/**
	 * A write for a hearing declared with a ten-day inspection floor.
	 *
	 * @param string $scheduled The scheduled moment.
	 *
	 * @return SessionWrite
	 */
	private function write(string $scheduled = '2026-12-30T10:00:00+00:00'): SessionWrite {
		$write                = new SessionWrite();
		$write->definition    = new SessionDefinition(config: ['key' => 'hearing', 'label' => 'Hearing', 'inspectionFloorDays' => 10]);
		$write->caseId        = 'case-1';
		$write->chairpersonId = 'chair-1';
		$write->payload       = ['agenda' => 'Bezwaar', 'invitees' => ['ignored']];
		$write->invitees      = [['name' => 'Eva', 'role' => 'party']];
		$write->now           = new DateTimeImmutable('2026-12-20T09:30:00+00:00');
		$write->scheduled     = new DateTimeImmutable($scheduled);

		return $write;
	}//end write()

	/**
	 * A planned session carries its inspection window, stamped invitees and planned status.
	 *
	 * @return void
	 */
	public function testAPlannedRecordCarriesItsInspectionWindowAndStampedInvitees(): void {
		$record = (new SessionRecordBuilder())->plannedRecord(write: $this->write());

		self::assertSame('case-1', $record['case']);
		self::assertSame('hearing', $record['sessionKey']);
		self::assertSame('Hearing', $record['title']);
		self::assertSame('Bezwaar', $record['agenda']);
		self::assertSame('2026-12-20', $record['inspectionAvailableFrom']);
		self::assertSame('2026-12-20', $record['inspectionDeadline']);
		self::assertSame('planned', $record['status']);
		self::assertFalse($record['hearingWaived']);
		self::assertSame('not_requested', $record['recordingConsent']);
		self::assertSame('2026-12-20T09:30:00+00:00', $record['invitees'][0]['invitedAt']);
		self::assertSame('chair-1', $record['chairperson']);
	}//end testAPlannedRecordCarriesItsInspectionWindowAndStampedInvitees()

	/**
	 * The file never opens after its deadline: availability is capped at the deadline.
	 *
	 * @return void
	 */
	public function testInspectionOpensNoLaterThanItsDeadline(): void {
		$record = (new SessionRecordBuilder())->plannedRecord(write: $this->write(scheduled: '2026-12-25T10:00:00+00:00'));

		self::assertSame('2026-12-15', $record['inspectionDeadline']);
		self::assertSame('2026-12-15', $record['inspectionAvailableFrom']);
	}//end testInspectionOpensNoLaterThanItsDeadline()

	/**
	 * A waived session is held today on paper with the reason, keeping the payload's invitees.
	 *
	 * @return void
	 */
	public function testAWaivedRecordIsHeldTodayWithItsReason(): void {
		$record = (new SessionRecordBuilder())->waivedRecord(write: $this->write(), reason: 'Both parties agree');

		self::assertTrue($record['hearingWaived']);
		self::assertSame('Both parties agree', $record['waiverReason']);
		self::assertSame('afgezien', $record['status']);
		self::assertSame('2026-12-20T09:30:00+00:00', $record['scheduledDate']);
		self::assertSame('2026-12-20', $record['inspectionDeadline']);
		self::assertSame(['ignored'], $record['invitees']);
		self::assertSame('case-1', $record['case']);
	}//end testAWaivedRecordIsHeldTodayWithItsReason()

	/**
	 * A waived hearing record is accepted as the completed hearing: the skip guard lets the case move on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md#scenario-hearing-waiver-is-accepted-as-valid-workflow-completion
	 */
	public function testAWaivedRecordLetsTheCaseSkipTheHearing(): void {
		$record = (new SessionRecordBuilder())->waivedRecord(write: $this->write(), reason: 'Both parties agree');

		$result = (new HoorzittingAfzienGuard())->check($record, 'hoorzitting_overslaan', 'alice');

		self::assertTrue($result->isAllowed());
		self::assertSame('Both parties agree', $record['waiverReason']);
	}//end testAWaivedRecordLetsTheCaseSkipTheHearing()

	/**
	 * The waiver reason is trimmed.
	 *
	 * @return void
	 */
	public function testTheWaiverReasonIsTrimmed(): void {
		self::assertSame('Agreed', (new SessionRecordBuilder())->waiverReason(reason: '  Agreed ', named: ['case-1', 'chair-1']));
	}//end testTheWaiverReasonIsTrimmed()

	/**
	 * An empty reason is refused.
	 *
	 * @return void
	 */
	public function testAnEmptyWaiverReasonIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Say why the session is waived.');

		(new SessionRecordBuilder())->waiverReason(reason: '   ', named: ['case-1', 'chair-1']);
	}//end testAnEmptyWaiverReasonIsRefused()

	/**
	 * A waiver without a named case or recorder is refused.
	 *
	 * @return void
	 */
	public function testAWaiverNeedsTheCaseAndItsRecorder(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Name the case and who records the waiver.');

		(new SessionRecordBuilder())->waiverReason(reason: 'Agreed', named: ['case-1', ' ']);
	}//end testAWaiverNeedsTheCaseAndItsRecorder()
}//end class
