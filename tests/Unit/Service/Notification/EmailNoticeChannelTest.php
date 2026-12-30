<?php

/**
 * Unit tests for EmailNoticeChannel: one requester notice by e-mail, or the reason it did not go.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Service\Notification\EmailNoticeChannel;
use OCA\Dossiq\Service\Term\TermNotice;
use OCA\Dossiq\Service\Term\TermNoticeSender;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Notification\EmailNoticeChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
#[UsesClass(\OCA\Dossiq\Exception\NoticeNotSentException::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNotice::class)]
class EmailNoticeChannelTest extends TestCase {

	/**
	 * The e-mail transport.
	 *
	 * @var TermNoticeSender&MockObject
	 */
	private TermNoticeSender $email;

	/**
	 * Build the fixtures each test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->email = $this->createMock(TermNoticeSender::class);
	}//end setUp()

	/**
	 * A notice as RequesterNoticeSender builds it.
	 *
	 * @param string $recipient The address the caller holds.
	 *
	 * @return array<string, string> The notice.
	 */
	private static function notice(string $recipient = ''): array {
		return [
			'template' => 'ontvangstbevestiging',
			'instanceId' => 'case-1:ontvangstbevestiging',
			'recipient' => $recipient,
			'subject' => 'Ontvangen',
			'body' => 'Wij hebben uw verzoek ontvangen.',
			'dedupeKey' => 'k1',
		];
	}//end notice()

	/**
	 * No address means the channel is not offered.
	 *
	 * @return void
	 */
	public function testNoAddressMeansTheChannelIsNotOffered(): void {
		$this->email->expects(self::never())->method('send');

		$answer = (new EmailNoticeChannel(email: $this->email))->deliver(case: ['id' => 'case-1'], notice: self::notice());

		self::assertNull(actual: $answer);
	}//end testNoAddressMeansTheChannelIsNotOffered()

	/**
	 * The cases address is used when the caller holds none.
	 *
	 * @return void
	 */
	public function testTheCasesAddressIsUsedWhenTheCallerHoldsNone(): void {
		$this->email->expects(self::once())->method('send')
			->with(self::callback(static fn (TermNotice $n): bool => $n->recipient === 'jan@example.nl'))
			->willReturn(['messageId' => 'm-1', 'sentOn' => '2026-11-30T01:00:00+00:00']);

		$answer = (new EmailNoticeChannel(email: $this->email))->deliver(
			case: ['id' => 'case-1', 'verzoekerEmail' => ' Jan@Example.nl '],
			notice: self::notice()
		);

		self::assertSame(
			expected: ['sent' => true, 'messageId' => 'm-1', 'sentAt' => '2026-11-30T01:00:00+00:00', 'duplicate' => false],
			actual: $answer
		);
	}//end testTheCasesAddressIsUsedWhenTheCallerHoldsNone()

	/**
	 * The callers address comes first and a duplicate says so.
	 *
	 * @return void
	 */
	public function testTheCallersAddressComesFirstAndADuplicateSaysSo(): void {
		$this->email->expects(self::once())->method('send')
			->with(self::callback(static fn (TermNotice $n): bool => $n->recipient === 'given@example.nl'))
			->willReturn(['messageId' => 'm-2', 'duplicate' => true]);

		$answer = (new EmailNoticeChannel(email: $this->email))->deliver(
			case: ['id' => 'case-1', 'verzoekerEmail' => 'jan@example.nl'],
			notice: self::notice(recipient: 'given@example.nl')
		);

		self::assertTrue(condition: $answer['duplicate']);
		self::assertNotSame(expected: '', actual: $answer['sentAt'], message: 'A dispatch without sentOn is stamped now.');
	}//end testTheCallersAddressComesFirstAndADuplicateSaysSo()

	/**
	 * A refused send is answered with its reason.
	 *
	 * @return void
	 */
	public function testARefusedSendIsAnsweredWithItsReason(): void {
		$this->email->method('send')->willThrowException(
			new NoticeNotSentException(reasonCode: 'opted-out', reason: 'The requester opted out.')
		);

		$answer = (new EmailNoticeChannel(email: $this->email))->deliver(
			case: ['id' => 'case-1'],
			notice: self::notice(recipient: 'jan@example.nl')
		);

		self::assertSame(expected: ['sent' => false, 'reasonCode' => 'opted-out', 'reason' => 'The requester opted out.'], actual: $answer);
	}//end testARefusedSendIsAnsweredWithItsReason()
}//end class
