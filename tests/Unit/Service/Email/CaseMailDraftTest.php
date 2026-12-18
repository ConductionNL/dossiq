<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CaseMailDraft: a draft written from a case lands in the handler's Mail with
 * the case documents the handler picked, and with nothing from elsewhere.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\Email\CaseMailDraft;
use OCA\Dossiq\Service\Email\MailDraftHandoff;
use OCA\Dossiq\Service\Email\MailGatewayInterface;
use OCA\Dossiq\Tests\Support\FakeMailGateway;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The case-side handoff of a draft to Nextcloud Mail.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
 */
class CaseMailDraftTest extends TestCase {

	/**
	 * The in-memory Mail.
	 *
	 * @var FakeMailGateway
	 */
	private FakeMailGateway $mail;

	/**
	 * The case's folder.
	 *
	 * @var Folder
	 */
	private Folder $folder;

	/**
	 * The service under test.
	 *
	 * @var CaseMailDraft
	 */
	private CaseMailDraft $draft;

	/**
	 * A case folder holding a decision (11) and a map (12).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mail   = new FakeMailGateway();
		$files        = [11 => $this->file('besluit.pdf', 'application/pdf', '%PDF besluit'), 12 => $this->file('kaart.png', 'image/png', 'PNG kaart')];
		$this->folder = $this->createMock(Folder::class);
		$this->folder->method('getById')->willReturnCallback(static fn (int $id): array => (isset($files[$id]) === true ? [$files[$id]] : []));

		$documents = $this->createMock(DocumentProjectionService::class);
		$documents->method('folderOf')->willReturnCallback(fn (string $caseId): ?Folder => ($caseId === 'case-1' ? $this->folder : null));

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route): string => ($route === 'mail.page.index' ? '/index.php/apps/mail/' : ''));

		$this->draft = new CaseMailDraft(gateway: $this->mail, documents: $documents, urls: $urls);
	}//end setUp()

	/**
	 * A stub file.
	 *
	 * @param string $name    The name.
	 * @param string $mime    The type.
	 * @param string $content The bytes.
	 *
	 * @return File
	 */
	private function file(string $name, string $mime, string $content): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getContent')->willReturn($content);

		return $file;
	}//end file()

	/**
	 * A rendered draft for case-1.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function rendered(array $extra = []): array {
		return $extra + ['subject' => 'Uw besluit', 'body' => '<p>Zie bijlagen.</p>', 'unresolved' => [], 'to' => 'burger@example.test', 'caseId' => 'case-1', 'templateId' => 'tpl-1'];
	}//end rendered()

	/**
	 * Scenario "Two documents attached": the draft carries the decision and the map.
	 *
	 * @return void
	 */
	public function testTheDraftCarriesBothPickedDocuments(): void {
		$answer = $this->draft->open(userId: 'handler', draft: self::rendered(), fileIds: [11, '12']);

		$this->assertCount(1, $this->mail->drafts);
		$saved = $this->mail->drafts[0];
		$this->assertSame('handler', $saved['userId']);
		$this->assertSame(['burger@example.test'], $saved['message']['to']);
		$this->assertSame('Uw besluit', $saved['message']['subject']);
		$this->assertSame('Zie bijlagen.', $saved['message']['plain']);
		$this->assertSame(
			[
				['name' => 'besluit.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF besluit'],
				['name' => 'kaart.png', 'mimeType' => 'image/png', 'content' => 'PNG kaart'],
			],
			$saved['message']['attachments']
		);
		$this->assertSame('/index.php/apps/mail/box/31', $answer['draftUrl']);
		$this->assertSame(['besluit.pdf', 'kaart.png'], $answer['attachments']);
	}//end testTheDraftCarriesBothPickedDocuments()

	/**
	 * A file id that is not in the case's folder is refused and no draft is made.
	 *
	 * @return void
	 */
	public function testADocumentOfAnotherCaseIsRefused(): void {
		try {
			$this->draft->open(userId: 'handler', draft: self::rendered(), fileIds: [11, 99]);
			$this->fail('A file outside the case folder was attached.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('99', $e->getMessage());
		}

		$this->assertSame([], $this->mail->drafts);
	}//end testADocumentOfAnotherCaseIsRefused()

	/**
	 * A draft with unresolved template fields is not created (no raw tokens in a draft).
	 *
	 * @return void
	 */
	public function testUnresolvedFieldsMakeNoDraft(): void {
		$answer = $this->draft->open(userId: 'handler', draft: self::rendered(['unresolved' => ['zaakNummer']]), fileIds: [11]);

		$this->assertSame([], $this->mail->drafts);
		$this->assertArrayNotHasKey('draftUrl', $answer);
		$this->assertSame(['zaakNummer'], $answer['unresolved']);
	}//end testUnresolvedFieldsMakeNoDraft()

	/**
	 * Without documents the draft is made without attachments, and without a contact without a recipient.
	 *
	 * @return void
	 */
	public function testABlankDraftWithoutContact(): void {
		$this->draft->open(userId: 'handler', draft: self::rendered(['to' => '', 'subject' => '', 'body' => '']), fileIds: []);

		$this->assertSame([], $this->mail->drafts[0]['message']['to']);
		$this->assertSame([], $this->mail->drafts[0]['message']['attachments']);
	}//end testABlankDraftWithoutContact()

	/**
	 * Mail absent: the unavailable exception the endpoint answers as 404.
	 *
	 * @return void
	 */
	public function testWithoutMailTheDraftIsUnavailable(): void {
		$this->mail->available = false;

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(CaseMailDraft::MAIL_UNAVAILABLE);
		$this->draft->open(userId: 'handler', draft: self::rendered(), fileIds: []);
	}//end testWithoutMailTheDraftIsUnavailable()

	/**
	 * A handler with no Mail account is told to add one.
	 *
	 * @return void
	 */
	public function testWithoutAnAccountTheHandlerIsTold(): void {
		$this->mail->draftState = MailDraftHandoff::STATE_NO_ACCOUNT;

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no mail account');
		$this->draft->open(userId: 'handler', draft: self::rendered(), fileIds: []);
	}//end testWithoutAnAccountTheHandlerIsTold()

	/**
	 * More documents than one draft carries are refused.
	 *
	 * @return void
	 */
	public function testTooManyDocumentsAreRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->draft->open(userId: 'handler', draft: self::rendered(), fileIds: range(1, CaseMailDraft::MAX_DOCUMENTS + 1));
	}//end testTooManyDocumentsAreRefused()

	/**
	 * A picked document on a case whose folder cannot be read is refused before anything is drafted.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseFolderIsRefused(): void {
		try {
			$this->draft->open(userId: 'handler', draft: self::rendered(['caseId' => 'case-2']), fileIds: [11]);
			$this->fail('a case whose documents cannot be read must refuse the draft');
		} catch (RuntimeException $e) {
			$this->assertSame('The documents of this case cannot be read.', $e->getMessage());
		}

		$this->assertSame([], $this->mail->drafts);
	}//end testAnUnreadableCaseFolderIsRefused()

	/**
	 * Without a Mail route or a Drafts folder the link points at Mail's index under index.php.
	 *
	 * @return void
	 */
	public function testWithoutARouteOrDraftsFolderTheLinkIsMailItself(): void {
		$gateway = $this->createMock(MailGatewayInterface::class);
		$gateway->method('saveDraft')->willReturn(['state' => MailDraftHandoff::STATE_DRAFTED, 'accountId' => 7, 'draftsMailboxId' => null]);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('');
		$urls->expects($this->once())->method('linkTo')->with('', 'index.php')->willReturn('/index.php');

		$draft = new CaseMailDraft(gateway: $gateway, documents: $this->createMock(DocumentProjectionService::class), urls: $urls);
		$answer = $draft->open(userId: 'handler', draft: self::rendered(), fileIds: []);

		$this->assertSame('/index.php/apps/mail/', $answer['draftUrl']);
		$this->assertSame(MailDraftHandoff::STATE_DRAFTED, $answer['draftState']);
		$this->assertSame([], $answer['attachments']);
	}//end testWithoutARouteOrDraftsFolderTheLinkIsMailItself()
}//end class
