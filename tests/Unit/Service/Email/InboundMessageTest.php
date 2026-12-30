<?php

/**
 * An inbound message: built from a row, enriched from its source, its sender and the messages it answers.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\InboundMessage;
use OCA\Dossiq\Service\Email\InboundMessageRow;
use OCA\Dossiq\Service\Email\MailAddress;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Email\InboundMessage::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessageRow::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailAddress::class)]
class InboundMessageTest extends TestCase {

	public function testFromRowReadsTheRowAndLowerCasesHeaderNames(): void {
		$message = (new InboundMessageRow())->message(
			row: [
				'uid' => '17',
				'mailMessageId' => 'abc@mail',
				'subject' => 'Bezwaar',
				'from' => 'Jan <JAN@Example.com>',
				'headers' => ['X-Spam-Flag' => 'NO', 'Auto-Submitted' => 3],
			],
			accountId: 4,
			mailbox: 'INBOX',
		);

		self::assertSame(4, $message->accountId);
		self::assertSame('INBOX', $message->mailbox);
		self::assertSame(17, $message->uid);
		self::assertSame('abc@mail', $message->messageId);
		self::assertSame(['x-spam-flag' => 'NO', 'auto-submitted' => '3'], $message->headers);
		self::assertSame('NO', $message->header(name: 'X-SPAM-FLAG'));
		self::assertSame('', $message->header(name: 'list-id'));
	}//end testFromRowReadsTheRowAndLowerCasesHeaderNames()

	public function testTheRowsOwnAccountAndMailboxWinAndMessageIdIsPreferred(): void {
		$message = (new InboundMessageRow())->message(
			row: ['accountId' => 9, 'mailbox' => 'Archief', 'messageId' => 'own@id', 'mailMessageId' => 'other@id', 'headers' => 'not a list'],
			accountId: 4,
			mailbox: 'INBOX',
		);

		self::assertSame(9, $message->accountId);
		self::assertSame('Archief', $message->mailbox);
		self::assertSame('own@id', $message->messageId);
		self::assertSame([], $message->headers);
	}//end testTheRowsOwnAccountAndMailboxWinAndMessageIdIsPreferred()

	public function testHasHeaderSeparatesPresentAndEmptyFromAbsent(): void {
		$message = new InboundMessage(accountId: 1, mailbox: 'INBOX', uid: 1, fields: ['headers' => ['auto-submitted' => '']]);

		self::assertTrue($message->hasHeader(name: 'Auto-Submitted'));
		self::assertFalse($message->hasHeader(name: 'List-Id'));
	}//end testHasHeaderSeparatesPresentAndEmptyFromAbsent()

	public function testTheSenderAddressIsTheBracketedPartLowerCased(): void {
		self::assertSame('jan@example.com', (new InboundMessage(accountId: 1, mailbox: 'I', uid: 1, fields: ['from' => '"Jan, de Vries" <Jan@Example.COM>']))->senderAddress());
		self::assertSame(expected: 'jan@example.com', actual: (new MailAddress())->bare(value: '  JAN@example.com '));
	}//end testTheSenderAddressIsTheBracketedPartLowerCased()

	public function testReferencedIdsComeFromInReplyToAndReferencesDeduplicated(): void {
		$message = new InboundMessage(
			accountId: 1,
			mailbox: 'I',
			uid: 1,
			fields: [
				'headers' => [
			'in-reply-to' => '<b@x>',
			'references' => "<a@x>\n <b@x> <c@x>",
		],
			],
		);

		self::assertSame(['b@x', 'a@x', 'c@x'], $message->referencedMessageIds());
	}//end testReferencedIdsComeFromInReplyToAndReferencesDeduplicated()

	public function testBareReferencedIdsStillCountAndNoneMeansEmpty(): void {
		$bare = new InboundMessage(accountId: 1, mailbox: 'I', uid: 1, fields: ['headers' => ['references' => 'a@x  b@x a@x']]);
		self::assertSame(['a@x', 'b@x'], $bare->referencedMessageIds());

		self::assertSame([], (new InboundMessage(accountId: 1, mailbox: 'I', uid: 1))->referencedMessageIds());
	}//end testBareReferencedIdsStillCountAndNoneMeansEmpty()

	public function testWithSourceParsesFoldedRepeatedHeadersButKeepsKnownOnes(): void {
		$source = "Subject: Hallo\r\nX-Mailer: Mass\r\n  Mail 3\r\nReceived: one\r\nReceived: two\r\nX-Spam-Flag: YES\r\n: no name\r\nbroken line\r\n\r\nX-Body: not a header\r\n";
		$message = new InboundMessage(accountId: 1, mailbox: 'I', uid: 5, fields: ['subject' => 'Hallo', 'headers' => ['x-spam-flag' => 'NO']]);

		$enriched = $message->withSource(source: $source);

		self::assertSame($source, $enriched->source);
		self::assertSame(5, $enriched->uid);
		self::assertSame('Mass Mail 3', $enriched->header(name: 'x-mailer'));
		self::assertSame("one\ntwo", $enriched->header(name: 'received'));
		// The header already known on the message wins over the parsed source.
		self::assertSame('NO', $enriched->header(name: 'x-spam-flag'));
		self::assertFalse($enriched->hasHeader(name: 'x-body'));
		self::assertFalse($enriched->hasHeader(name: ''));
		// The original message is not changed by enriching it.
		self::assertSame(['x-spam-flag' => 'NO'], $message->headers);
	}//end testWithSourceParsesFoldedRepeatedHeadersButKeepsKnownOnes()

	/**
	 * Mail 5's message rows carry no sender or recipient: the source's From and To name them.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 *
	 * @return void
	 */
	public function testWithSourceNamesSenderAndRecipientARowLeftEmpty(): void {
		$source  = "From: Ahmed Bakker <Ahmed.Bakker@Example.org>\r\nTo: Cases Zuiddrecht <zaken@zuiddrecht.example>\r\nSubject: Hi\r\n\r\nBody\r\n";
		$message = new InboundMessage(accountId: 2, mailbox: 'INBOX', uid: 1, fields: ['subject' => 'Hi']);

		$enriched = $message->withSource(source: $source);

		self::assertSame(expected: 'ahmed.bakker@example.org', actual: $enriched->senderAddress());
		self::assertSame(expected: 'zaken@zuiddrecht.example', actual: (new MailAddress())->bare(value: $enriched->to));
	}//end testWithSourceNamesSenderAndRecipientARowLeftEmpty()

	/**
	 * A sender and recipient the row already carries are kept over the source's.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 *
	 * @return void
	 */
	public function testWithSourceKeepsTheRowsOwnSenderAndRecipient(): void {
		$message = new InboundMessage(accountId: 2, mailbox: 'INBOX', uid: 1, fields: ['from' => 'row@x.example', 'to' => 'box@x.example']);

		$enriched = $message->withSource(source: "From: other@y.example\r\nTo: else@y.example\r\n\r\n");

		self::assertSame(expected: 'row@x.example', actual: $enriched->from);
		self::assertSame(expected: 'box@x.example', actual: $enriched->to);
	}//end testWithSourceKeepsTheRowsOwnSenderAndRecipient()

	public function testToArrayCarriesTheMessageIdUnderBothNames(): void {
		$message = new InboundMessage(accountId: 2, mailbox: 'INBOX', uid: 3, fields: ['messageId' => 'm@id', 'subject' => 's', 'from' => 'f', 'to' => 't', 'sentAt' => '2026-01-01']);

		self::assertSame(
			['accountId' => 2, 'mailbox' => 'INBOX', 'uid' => 3, 'messageId' => 'm@id', 'mailMessageId' => 'm@id', 'subject' => 's', 'from' => 'f', 'to' => 't', 'sentAt' => '2026-01-01'],
			$message->toArray()
		);
	}//end testToArrayCarriesTheMessageIdUnderBothNames()
}//end class
