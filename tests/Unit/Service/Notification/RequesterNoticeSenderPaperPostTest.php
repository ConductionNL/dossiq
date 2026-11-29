<?php

/**
 * A requester who asked for post is tried on paper first, and falls through when paper refuses.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\PaperPostChannel;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\Termijn\TermNoticeSender;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Notification\RequesterNoticeSender
 * @uses \OCA\Dossiq\Service\Notification\CaseNoticeLog
 * @uses \OCA\Dossiq\Service\Notification\PortalInboxChannel
 * @uses \OCA\Dossiq\Service\Notification\NoticeDelivery
 * @uses \OCA\Dossiq\Service\Email\CaseContactDirectory
 */
final class RequesterNoticeSenderPaperPostTest extends TestCase {

	/**
	 * A case whose requester asked for post and has an e-mail address too.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE = ['id' => 'case-1', 'communicationChannel' => 'post', 'verzoekerEmail' => 'a@example.org'];

	/**
	 * A sender with the given paper channel and an e-mail transport that sends.
	 *
	 * @param PaperPostChannel&MockObject $paper The paper channel.
	 * @param int                         $mails How many e-mails are expected.
	 *
	 * @return RequesterNoticeSender
	 */
	private function sender(PaperPostChannel&MockObject $paper, int $mails): RequesterNoticeSender {
		$email = $this->createMock(TermNoticeSender::class);
		$email->expects(self::exactly($mails))->method('send')->willReturn(['messageId' => 'mail-1', 'sentOn' => '2026-11-29T18:00:00+00:00']);

		return new RequesterNoticeSender(email: $email, paperPost: $paper);
	}//end sender()

	/**
	 * Paper is tried first and, when it takes the notice, nothing else is.
	 *
	 * @return void
	 */
	public function testPaperGoesFirstForAPostRequester(): void {
		$paper = $this->createMock(PaperPostChannel::class);
		$paper->expects(self::once())->method('deliver')
			->willReturn(['sent' => true, 'messageId' => 'print-task:task-1', 'sentAt' => '2026-11-29T18:00:00+00:00']);

		$result = $this->sender(paper: $paper, mails: 0)->send(self::CASE, 'ontvangstbevestiging', ['subject' => 'S', 'body' => 'B'], 'acknowledgement');

		self::assertSame('sent', $result['status']);
		self::assertSame('post', $result['channel']);
		self::assertSame('print-task:task-1', $result['messageId']);
		self::assertSame([], $result['channelsTried']);
	}//end testPaperGoesFirstForAPostRequester()

	/**
	 * A paper refusal is recorded and the notice goes out through the next channel.
	 *
	 * @return void
	 */
	public function testAPaperRefusalFallsThrough(): void {
		$paper = $this->createMock(PaperPostChannel::class);
		$paper->method('deliver')->willReturn(['sent' => false, 'reasonCode' => 'paper-post-no-letter', 'reason' => 'Filinq is not installed, so no letter for post can be made.']);

		$result = $this->sender(paper: $paper, mails: 1)->send(self::CASE, 'ontvangstbevestiging', ['subject' => 'S', 'body' => 'B'], 'acknowledgement');

		self::assertSame('sent', $result['status']);
		self::assertSame('email', $result['channel']);
		self::assertSame('post', $result['channelsTried'][0]['channel']);
		self::assertSame('paper-post-no-letter', $result['channelsTried'][0]['reasonCode']);
	}//end testAPaperRefusalFallsThrough()

	/**
	 * A caller that limits the channels to e-mail is not routed onto paper.
	 *
	 * @return void
	 */
	public function testALimitedSendSkipsPaper(): void {
		$paper = $this->createMock(PaperPostChannel::class);
		$paper->expects(self::never())->method('deliver');

		$result = $this->sender(paper: $paper, mails: 1)->send(
			self::CASE,
			'ontvangstbevestiging',
			['subject' => 'S', 'body' => 'B'],
			'acknowledgement',
			['channels' => [RequesterNoticeSender::CHANNEL_EMAIL]]
		);

		self::assertSame('email', $result['channel']);
	}//end testALimitedSendSkipsPaper()
}//end class
