<?php

/**
 * Tests for InboundMessageDocument: the accepted message as a document on its case.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\Email\InboundMessageDocument;
use PHPUnit\Framework\TestCase;

/**
 * The message's raw source becomes an incoming E-mail document on its case.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class InboundMessageDocumentTest extends TestCase {

	/** @var array<int, array<string, mixed>> Every upload the writer received. */
	private array $uploads = [];

	/**
	 * The service under test, with a recording writer and a catalogue that answers $type.
	 *
	 * @param string $type What the catalogue resolves `E-mail` to.
	 *
	 * @return InboundMessageDocument The service.
	 */
	private function document(string $type = 'type-email'): InboundMessageDocument {
		$documents = $this->createMock(CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			function (string $caseId, string $fileName, string $content, array $metadata): array {
				$this->uploads[] = ['caseId' => $caseId, 'fileName' => $fileName, 'content' => $content, 'metadata' => $metadata];
				return ['id' => 'info-' . count($this->uploads)];
			}
		);

		$types = $this->createMock(DocumentTypeResolver::class);
		$types->method('resolve')->willReturnCallback(
			static fn (string $name): string => ($name === InboundMessageDocument::MESSAGE_TYPE) ? $type : ''
		);

		return new InboundMessageDocument(documents: $documents, types: $types);
	}//end document()

	/**
	 * The source is filed under the subject as an incoming `.eml` of the E-mail type.
	 *
	 * @return void
	 */
	public function testTheSourceIsFiledAsAnIncomingEmail(): void {
		$id = $this->document()->file(
			caseId: 'case-1',
			metadata: [
				'source' => "Subject: Aanvulling\r\n\r\nZie bijlage.",
				'subject' => 'Aanvulling: bouwtekening',
				'from' => 'Jan <jan@example.org>',
				'sentAt' => 'Tue, 01 Dec 2026 10:15:00 +0100',
			],
			sender: 'party-jan',
		);

		self::assertSame('info-1', $id);
		self::assertCount(1, $this->uploads);
		$upload = $this->uploads[0];
		self::assertSame('case-1', $upload['caseId']);
		self::assertSame('Aanvulling bouwtekening.eml', $upload['fileName']);
		self::assertSame("Subject: Aanvulling\r\n\r\nZie bijlage.", $upload['content']);
		self::assertSame('Aanvulling: bouwtekening', $upload['metadata']['title']);
		self::assertSame('message/rfc822', $upload['metadata']['format']);
		self::assertSame('incoming', $upload['metadata']['direction']);
		self::assertSame('type-email', $upload['metadata']['informatieobjecttype']);
		self::assertSame('party-jan', $upload['metadata']['sender']);
		self::assertSame('2026-12-01', $upload['metadata']['creatiedatum']);
	}//end testTheSourceIsFiledAsAnIncomingEmail()

	/**
	 * A message without its source, or without a case, files nothing.
	 *
	 * @return void
	 */
	public function testNothingToFileFilesNothing(): void {
		$document = $this->document();

		self::assertSame('', $document->file(caseId: 'case-1', metadata: ['subject' => 'Leeg'], sender: ''));
		self::assertSame('', $document->file(caseId: '', metadata: ['source' => 'x'], sender: ''));
		self::assertSame([], $this->uploads);
	}//end testNothingToFileFilesNothing()

	/**
	 * A catalogue without an E-mail type keeps the name; an unknown sender is left out.
	 *
	 * @return void
	 */
	public function testWithoutACatalogueRowTheTypeIsTheName(): void {
		$this->document(type: '')->file(caseId: 'case-1', metadata: ['source' => 'x', 'subject' => ''], sender: '');

		$metadata = $this->uploads[0]['metadata'];
		self::assertSame('E-mail', $metadata['informatieobjecttype']);
		self::assertArrayNotHasKey('sender', $metadata);
		self::assertSame('mail.eml', $this->uploads[0]['fileName']);
		self::assertSame('mail.eml', $metadata['title']);
	}//end testWithoutACatalogueRowTheTypeIsTheName()

	/**
	 * A subject is cleaned of what a file name cannot hold and kept short.
	 *
	 * @return void
	 */
	public function testTheFileNameIsSafe(): void {
		self::assertSame('Re a b c.eml', InboundMessageDocument::fileName(subject: "Re: a/b\\c"));
		self::assertSame('mail.eml', InboundMessageDocument::fileName(subject: ' ... '));
		self::assertSame(124, mb_strlen(InboundMessageDocument::fileName(subject: str_repeat('x', 300))));
	}//end testTheFileNameIsSafe()
}//end class
