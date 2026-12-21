<?php

/**
 * Tests for ConnectedMailFiling and ConnectedMessageReader.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\Email\ConnectedMailFiling;
use OCA\Dossiq\Service\Email\ConnectedMessageReader;
use OCA\Dossiq\Service\Email\ThreadingLookup;
use OCA\Dossiq\Tests\Support\FakeMailGateway;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A mail connected to a case from Nextcloud Mail is filed on it.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class ConnectedMailFilingTest extends TestCase {

	/** @var string A message with a folded, encoded subject. */
	private const SOURCE = "Message-ID: <abc@gemeente.nl>\r\nFrom: Jan de Vries <jan@example.nl>\r\nTo: zaken@gemeente.nl\r\nSubject: =?UTF-8?Q?Aanvulling_op_vergunning?=\r\nDate: Wed, 02 Dec 2026 10:00:00 +0100\r\n\r\nZie bijlage.\r\n";

	/** @var FakeMailGateway The mail account. */
	private FakeMailGateway $mail;

	/** @var array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> Documents written: case, name, bytes, metadata. */
	private array $stored = [];

	/** @var ConnectedMailFiling The filing under test. */
	private ConnectedMailFiling $filing;

	/**
	 * Build the filing over a fake account, a recording archival and file store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mail = new FakeMailGateway();
		$this->mail->connected['behandelaar|7|42'] = array_merge(
			ConnectedMessageReader::headers(source: self::SOURCE),
			[
				'source' => self::SOURCE,
				'attachments' => [
					['name' => 'tekening.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF-1.4'],
					['name' => '../../etc/passwd', 'mimeType' => 'text/plain', 'content' => 'x'],
				],
			]
		);

		$this->filing = $this->filingOver(failOn: '');
	}//end setUp()

	/**
	 * A filing whose document writer records each upload, failing on one file name.
	 *
	 * @param string $failOn The file name whose upload throws, '' for none.
	 *
	 * @return ConnectedMailFiling
	 */
	private function filingOver(string $failOn): ConnectedMailFiling {
		$documents = $this->createMock(CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			function (string $caseId, string $fileName, string $content, array $metadata) use ($failOn): array {
				if ($fileName === $failOn) {
					throw new RuntimeException('disk full');
				}

				$this->stored[] = [$caseId, $fileName, $content, $metadata];
				return ['id' => 'doc-' . count($this->stored)];
			}
		);

		$correspondents = $this->createMock(CorrespondentWriter::class);
		$correspondents->method('partyHolding')->willReturnCallback(
			static fn (string $caseId, string $address): string => ($address === 'jan@example.nl' ? 'party-jan' : '')
		);

		$types = $this->createMock(DocumentTypeResolver::class);
		$types->method('resolve')->willReturnCallback(static fn (string $name): string => ($name === 'E-mail' ? 'type-email' : $name));

		return new ConnectedMailFiling(
			mail: $this->mail,
			documents: $documents,
			correspondents: $correspondents,
			types: $types,
			logger: new NullLogger()
		);
	}//end filingOver()

	/**
	 * The message and its attachments become incoming documents of the case.
	 *
	 * @return void
	 */
	public function testAConnectedMailIsFiledWithItsAttachments(): void {
		$outcome = $this->filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'behandelaar');

		self::assertSame(['filed' => true, 'files' => 3, 'reason' => ''], $outcome);
		self::assertSame(
			[['case-1', 'Aanvulling op vergunning.eml'], ['case-1', 'tekening.pdf'], ['case-1', 'etc passwd']],
			array_map(static fn (array $row): array => [$row[0], $row[1]], $this->stored)
		);
		self::assertSame(self::SOURCE, $this->stored[0][2]);
		self::assertSame('%PDF-1.4', $this->stored[1][2]);

		$message = $this->stored[0][3];
		self::assertSame('Aanvulling op vergunning', $message['title']);
		self::assertSame('message/rfc822', $message['format']);
		self::assertSame('type-email', $message['informatieobjecttype']);
		self::assertSame('incoming', $message['direction']);
		self::assertSame('party-jan', $message['sender']);
		self::assertSame('2026-12-02', $message['creatiedatum']);

		$attachment = $this->stored[1][3];
		self::assertSame('Bijlage', $attachment['informatieobjecttype']);
		self::assertSame('application/pdf', $attachment['format']);
		self::assertSame('incoming', $attachment['direction']);
		self::assertSame('Aanvulling op vergunning', $attachment['description']);
	}//end testAConnectedMailIsFiledWithItsAttachments()

	/**
	 * Mail in somebody else's account files nothing.
	 *
	 * @return void
	 */
	public function testAMailThePersonMayNotReadFilesNothing(): void {
		$outcome = $this->filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'iemand-anders');

		self::assertSame(
			['filed' => false, 'files' => 0, 'reason' => 'the message is not readable as the person who connected it'],
			$outcome
		);
		self::assertSame([], $this->stored);
	}//end testAMailThePersonMayNotReadFilesNothing()

	/**
	 * Mail failing to read the message files nothing and does not throw.
	 *
	 * @return void
	 */
	public function testAMailThatCannotBeReadFilesNothing(): void {
		$mail = $this->createMock(\OCA\Dossiq\Service\Email\MailGatewayInterface::class);
		$mail->method('connectedMessage')->willThrowException(new RuntimeException('IMAP down'));
		$this->mail = new FakeMailGateway();
		$filing = new ConnectedMailFiling(
			mail: $mail,
			documents: $this->createMock(CaseDocumentsService::class),
			correspondents: $this->createMock(CorrespondentWriter::class),
			types: $this->createMock(DocumentTypeResolver::class),
			logger: new NullLogger()
		);

		self::assertSame(
			['filed' => false, 'files' => 0, 'reason' => 'Mail could not read the message'],
			$filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'behandelaar')
		);
	}//end testAMailThatCannotBeReadFilesNothing()

	/**
	 * A mail Mail cannot read is logged with the case and the reference.
	 *
	 * @return void
	 */
	public function testAnUnreadableMailIsLoggedWithItsCaseAndReference(): void {
		$mail = $this->createMock(\OCA\Dossiq\Service\Email\MailGatewayInterface::class);
		$mail->method('connectedMessage')->willThrowException(new RuntimeException('IMAP down'));
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			['case' => 'case-1', 'mail' => '7/42', 'error' => 'IMAP down']
		);
		$filing = new ConnectedMailFiling(
			mail: $mail,
			documents: $this->createMock(CaseDocumentsService::class),
			correspondents: $this->createMock(CorrespondentWriter::class),
			types: $this->createMock(DocumentTypeResolver::class),
			logger: $logger
		);

		$filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'behandelaar');
	}//end testAnUnreadableMailIsLoggedWithItsCaseAndReference()

	/**
	 * A linked id that is not `<account>/<message>` is not a mail reference.
	 *
	 * @return void
	 */
	public function testAnythingButAMailReferenceIsIgnored(): void {
		self::assertSame([7, 42], ConnectedMailFiling::parseReference(reference: '7/42'));
		self::assertNull(ConnectedMailFiling::parseReference(reference: 'abc'));
		self::assertNull(ConnectedMailFiling::parseReference(reference: '7/42/1'));
		self::assertFalse($this->filing->fileOnCase(caseId: 'case-1', reference: 'nope', userId: 'behandelaar')['filed']);
		self::assertSame([], $this->stored);
	}//end testAnythingButAMailReferenceIsIgnored()

	/**
	 * One file that cannot be stored does not stop the others.
	 *
	 * @return void
	 */
	public function testOneFailedFileDoesNotStopTheRest(): void {
		$filing = $this->filingOver(failOn: 'tekening.pdf');

		self::assertSame(2, $filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'behandelaar')['files']);
		self::assertSame(['Aanvulling op vergunning.eml', 'etc passwd'], array_column($this->stored, 1));
	}//end testOneFailedFileDoesNotStopTheRest()

	/**
	 * The reader refuses an account that is not the person's, and a folder of another account.
	 *
	 * @return void
	 */
	public function testTheReaderReadsOnlyThePersonsOwnMail(): void {
		$reader  = new ConnectedMessageReader();
		$factory = static fn (): ?object => null;

		$account = new class {
			/** @return string The owner. */
			public function getUserId(): string {
				return 'behandelaar';
			}
		};
		$manager = new FakeMailManager(mailboxAccount: 7);

		self::assertNull($reader->read(new ThreadingLookup(account: $account, manager: $manager), $factory, ['iemand-anders', 7, 42]));
		self::assertNull((new ConnectedMessageReader())->read(new ThreadingLookup(account: $account, manager: new FakeMailManager(mailboxAccount: 8)), $factory, ['behandelaar', 7, 42]));

		$read = $reader->read(new ThreadingLookup(account: $account, manager: $manager), $factory, ['behandelaar', 7, 42]);
		self::assertNotNull($read);
		self::assertSame('Aanvulling op vergunning', $read['subject']);
		self::assertSame(self::SOURCE, $read['source']);
		self::assertSame([['name' => 'tekening.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF-1.4']], $read['attachments']);
		self::assertSame(['behandelaar', 42], $manager->askedMessage);

		// A message whose source Mail cannot give reads as an empty mail, not a failure.
		$manager->noSource = true;
		$empty = $reader->read(new ThreadingLookup(account: $account, manager: $manager), $factory, ['behandelaar', 7, 42]);
		self::assertNotNull($empty);
		self::assertSame('', $empty['source']);
		self::assertSame('', $empty['subject']);
	}//end testTheReaderReadsOnlyThePersonsOwnMail()

	/**
	 * File names lose path separators and control characters, and are never empty.
	 *
	 * @return void
	 */
	public function testFileNamesAreSafe(): void {
		self::assertSame('a b.eml', ConnectedMailFiling::fileName(name: "a/\x01b", fallback: 'mail', extension: 'eml'));
		self::assertSame('mail.eml', ConnectedMailFiling::fileName(name: ' .. ', fallback: 'mail', extension: 'eml'));
		self::assertSame('jan@example.nl', ConnectedMailFiling::address(header: 'Jan <jan@example.nl>'));
		self::assertSame('jan@example.nl', ConnectedMailFiling::address(header: 'jan@example.nl'));
	}//end testFileNamesAreSafe()
}//end class

/**
 * A Mail manager answering one message in one folder, recording what it was asked.
 */
class FakeMailManager {

	/** @var array<int, mixed> The user and message id getMessage() was asked for. */
	public array $askedMessage = [];

	/** @var bool Whether getSource() answers no source at all, as an expunged message does. */
	public bool $noSource = false;

	/**
	 * Constructor.
	 *
	 * @param integer $mailboxAccount The account the message's folder belongs to.
	 */
	public function __construct(private readonly int $mailboxAccount) {
	}//end __construct()

	/**
	 * Mail's getMessage(): a message of this user only.
	 *
	 * @param string  $uid The user.
	 * @param integer $id  The message id.
	 *
	 * @return object The message.
	 */
	public function getMessage(string $uid, int $id): object {
		$this->askedMessage = [$uid, $id];
		if ($uid !== 'behandelaar') {
			throw new RuntimeException('does not exist');
		}

		return new class {
			/** @return integer */
			public function getMailboxId(): int {
				return 3;
			}

			/** @return integer */
			public function getUid(): int {
				return 501;
			}
		};
	}//end getMessage()

	/**
	 * Mail's getMailbox().
	 *
	 * @param string  $uid The user.
	 * @param integer $id  The folder id.
	 *
	 * @return object The folder.
	 */
	public function getMailbox(string $uid, int $id): object {
		$account = $this->mailboxAccount;
		return new class($account) {
			/** @param integer $account The account. */
			public function __construct(private readonly int $account) {
			}

			/** @return integer */
			public function getAccountId(): int {
				return $this->account;
			}

			/** @return string */
			public function getName(): string {
				return 'INBOX';
			}
		};
	}//end getMailbox()

	/**
	 * Mail 4's getSource().
	 *
	 * @param object  $account The account.
	 * @param string  $mailbox The folder.
	 * @param integer $uid     The uid.
	 *
	 * @return string|null The source.
	 */
	public function getSource(object $account, string $mailbox, int $uid): ?string {
		if ($this->noSource === true) {
			return null;
		}

		return ($mailbox === 'INBOX' && $uid === 501) ? "Message-ID: <abc@gemeente.nl>\r\nFrom: Jan de Vries <jan@example.nl>\r\nTo: zaken@gemeente.nl\r\nSubject: =?UTF-8?Q?Aanvulling_op_vergunning?=\r\nDate: Wed, 02 Dec 2026 10:00:00 +0100\r\n\r\nZie bijlage.\r\n" : '';
	}//end getSource()

	/**
	 * Mail's getMailAttachments().
	 *
	 * @param object $account The account.
	 * @param object $mailbox The folder.
	 * @param object $message The message.
	 *
	 * @return array<int, object> The attachments.
	 */
	public function getMailAttachments(object $account, object $mailbox, object $message): array {
		return [
			new class {
				/** @return string */
				public function getName(): string {
					return 'tekening.pdf';
				}

				/** @return string */
				public function getType(): string {
					return 'application/pdf';
				}

				/** @return string */
				public function getContent(): string {
					return '%PDF-1.4';
				}
			},
			new class {
				/** @return string */
				public function getContent(): string {
					return '';
				}
			},
		];
	}//end getMailAttachments()
}//end class
