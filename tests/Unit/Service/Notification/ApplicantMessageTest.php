<?php

/**
 * A message to the applicant that did not go out is never recorded as sent.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Service\Notification\OwedMessage;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\Notification\ApplicantMessage;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\Dossiq\Service\Notification\ApplicantMessage
 * @uses \OCA\Dossiq\Service\CaseTypeAcknowledgement
 * @uses \OCA\Dossiq\Service\Email\CaseContactDirectory
 * @uses \OCA\Dossiq\Exception\NoticeNotSentException
 */
class ApplicantMessageTest extends TestCase {

	/**
	 * A case type that sends at case-decided.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE_TYPE = ['notificationMoments' => [['moment' => 'case-decided', 'template' => 'niet-ontvankelijk', 'enabled' => true]]];

	/**
	 * The message service over the given notifications and timeline.
	 *
	 * @param TermNotificationService $notifications The transport.
	 * @param CaseTimeline               $timeline      The timeline.
	 *
	 * @return ApplicantMessage The service.
	 */
	private function messages(TermNotificationService $notifications, CaseTimeline $timeline): ApplicantMessage {
		return new ApplicantMessage(
			moments: new CaseTypeAcknowledgement(l10n: new SourceL10n()),
			contacts: new CaseContactDirectory(),
			terms: $this->createMock(TermService::class),
			notifications: $notifications,
			timeline: $timeline,
			logger: new NullLogger(),
		);
	}//end messages()

	/**
	 * REQ-WRN-001: no transport took it, so the answer is not sent and no public line says it was.
	 *
	 * @return void
	 */
	public function testANotSentNoticeIsNotRecordedAsSent(): void {
		$notifications = $this->createMock(TermNotificationService::class);
		$notifications->method('sendTermijnNotification')->willThrowException(
			new NoticeNotSentException(reasonCode: 'mail-failed', reason: 'The mail server did not accept the notice.')
		);
		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->expects(self::never())->method('record');

		$outcome = $this->messages($notifications, $timeline)->send(
			['id' => 'case-1', 'email' => 'aanvrager@example.nl'],
			new OwedMessage(self::CASE_TYPE, 'case-decided', 'niet-ontvankelijk'),
		);

		self::assertFalse($outcome['sent']);
		self::assertSame('send-failed', $outcome['reason']);
		self::assertSame('', $outcome['sentAt']);
	}//end testANotSentNoticeIsNotRecordedAsSent()

	/**
	 * REQ-WRN-002: a resident with only a portal account is reached, and the sender gets the case.
	 *
	 * @return void
	 */
	public function testAPortalOnlyResidentIsHandedToTheSenderWithTheCase(): void {
		$case = ['id' => 'case-1', 'portalSubject' => 'ps-abc'];
		$notifications = $this->createMock(TermNotificationService::class);
		$notifications->expects(self::once())->method('sendTermijnNotification')
			->with(self::callback(fn (array $job): bool => self::equalTo('niet-ontvankelijk')->evaluate($job['type'], '', true)
				&& self::equalTo('')->evaluate($job['termijnInstanceId'], '', true)
				&& self::equalTo('ps-abc')->evaluate($job['recipientUserId'], '', true)
				&& (self::anything())->evaluate(($job['context'] ?? []), '', true)), $case)
			->willReturn(['dispatch' => ['status' => 'sent', 'channel' => 'portal-inbox']]);
		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->expects(self::once())->method('record')->willReturn('entry-1');

		$outcome = $this->messages($notifications, $timeline)->send($case, new OwedMessage(self::CASE_TYPE, 'case-decided', 'niet-ontvankelijk'));

		self::assertTrue($outcome['sent']);
	}//end testAPortalOnlyResidentIsHandedToTheSenderWithTheCase()
	/**
	 * An undeclared moment and a case without address send nothing; a sent message names its case,
	 * merges the context, and lands on the public timeline.
	 *
	 * @return void
	 */
	public function testEveryOutcomeOfASend(): void {
		$notifications = $this->createMock(TermNotificationService::class);
		$notifications->expects(self::once())->method('sendTermijnNotification')
			->with(self::callback(fn (array $job): bool => self::equalTo('niet-ontvankelijk')->evaluate($job['type'], '', true)
				&& self::equalTo('')->evaluate($job['termijnInstanceId'], '', true)
				&& self::equalTo('aanvrager@example.nl')->evaluate($job['recipientUserId'], '', true)
				&& self::equalTo(['case' => 'Z-7', 'extra' => 'x'])->evaluate(($job['context'] ?? []), '', true)), self::anything())
			->willReturn([]);
		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->expects(self::once())->method('record')->with(
			'case-1',
			TimelineKinds::PORTAL_MESSAGE,
			'Bericht aan de aanvrager verzonden',
			self::callback(
				static fn (array $options): bool => ($options['fields']['moment'] ?? null) === 'case-decided'
					&& ($options['fields']['template'] ?? null) === 'niet-ontvankelijk'
					&& ($options['fields']['sentAt'] ?? '') !== ''
					&& ($options['visibility'] ?? null) === CaseTimeline::PUBLIC_ENTRY
			)
		)->willReturn('entry-1');
		$messages = $this->messages($notifications, $timeline);

		self::assertSame('moment-not-declared', $messages->send(['id' => 'case-1'], new OwedMessage(self::CASE_TYPE, 'case-opened', 'x'))['reason']);
		$decided = new OwedMessage(self::CASE_TYPE, 'case-decided', 'niet-ontvankelijk');
		self::assertSame('no-address', $messages->send(['id' => 'case-1'], $decided)['reason']);

		$outcome = $messages->send(
			['id' => 'case-1', 'identifier' => 'Z-7', 'email' => 'aanvrager@example.nl'],
			new OwedMessage(self::CASE_TYPE, 'case-decided', 'niet-ontvankelijk', ['extra' => 'x'])
		);
		self::assertTrue($outcome['sent']);
		self::assertSame(['', 'aanvrager@example.nl', 'niet-ontvankelijk'], [$outcome['reason'], $outcome['recipient'], $outcome['template']]);
		self::assertNotSame('', $outcome['sentAt']);
	}//end testEveryOutcomeOfASend()
}//end class
