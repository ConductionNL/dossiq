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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectAddress;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\Email\InboundMessageDocument;
use OCA\Dossiq\Service\Email\MailDocumentNames;
use PHPUnit\Framework\TestCase;

/**
 * The message's raw source becomes an incoming E-mail document on its case.
 *
 * @spec openspec/specs/case-email-integration/spec.md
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
		$documents = $this->createMock(originalClassName: CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			function (string $caseId, string $fileName, string $content, array $metadata): array {
				$this->uploads[] = ['caseId' => $caseId, 'fileName' => $fileName, 'content' => $content, 'metadata' => $metadata];
				return ['id' => 'info-' . count($this->uploads)];
			}
		);

		$types = $this->createMock(originalClassName: DocumentTypeResolver::class);
		$types->method('resolve')->willReturnCallback(
			static function (string $name) use ($type): string {
				if ($name === InboundMessageDocument::MESSAGE_TYPE) {
					return $type;
				}

				return '';
			}
		);

		$addresses = $this->createMock(originalClassName: InformatieobjectAddress::class);
		$addresses->method('forId')->willReturnCallback(
			static fn (string $id): string => 'https://nc.example/index.php/apps/openregister/api/objects/dossiq/io/' . $id
		);

		return new InboundMessageDocument(documents: $documents, types: $types, names: new MailDocumentNames(), addresses: $addresses);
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

		self::assertSame(expected: 'https://nc.example/index.php/apps/openregister/api/objects/dossiq/io/info-1', actual: $id);
		self::assertCount(expectedCount: 1, haystack: $this->uploads);
		$upload = $this->uploads[0];
		self::assertSame(expected: 'case-1', actual: $upload['caseId']);
		self::assertSame(expected: 'Aanvulling bouwtekening.eml', actual: $upload['fileName']);
		self::assertSame(expected: "Subject: Aanvulling\r\n\r\nZie bijlage.", actual: $upload['content']);
		self::assertSame(expected: 'Aanvulling: bouwtekening', actual: $upload['metadata']['title']);
		self::assertSame(expected: 'message/rfc822', actual: $upload['metadata']['format']);
		self::assertSame(expected: 'incoming', actual: $upload['metadata']['direction']);
		self::assertSame(expected: 'type-email', actual: $upload['metadata']['informatieobjecttype']);
		self::assertSame(expected: 'party-jan', actual: $upload['metadata']['sender']);
		self::assertSame(expected: '2026-12-01', actual: $upload['metadata']['creatiedatum']);
	}//end testTheSourceIsFiledAsAnIncomingEmail()

	/**
	 * A reply that names its case in the subject is filed under that subject, the case tag kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-email-integration/spec.md#scenario-a-reply-naming-its-case-lands-in-the-dossier
	 */
	public function testAReplyNamingItsCaseIsFiledUnderItsSubject(): void {
		$this->document()->file(
			caseId: 'case-142',
			metadata: [
				'source' => "Subject: Re: [ZAAK-2026-000142] Aanvulling\r\n\r\nHierbij.",
				'subject' => 'Re: [ZAAK-2026-000142] Aanvulling',
				'from' => 'jan@example.org',
				'sentAt' => 'Tue, 01 Dec 2026 10:15:00 +0100',
			],
			sender: '',
		);

		self::assertCount(expectedCount: 1, haystack: $this->uploads);
		self::assertSame(expected: 'case-142', actual: $this->uploads[0]['caseId']);
		self::assertSame(expected: 'Re [ZAAK-2026-000142] Aanvulling.eml', actual: $this->uploads[0]['fileName']);
		self::assertSame(expected: 'incoming', actual: $this->uploads[0]['metadata']['direction']);
		self::assertSame(expected: 'type-email', actual: $this->uploads[0]['metadata']['informatieobjecttype']);
	}//end testAReplyNamingItsCaseIsFiledUnderItsSubject()

	/**
	 * A message without its source, or without a case, files nothing.
	 *
	 * @return void
	 */
	public function testNothingToFileFilesNothing(): void {
		$document = $this->document();

		self::assertSame(expected: '', actual: $document->file(caseId: 'case-1', metadata: ['subject' => 'Leeg'], sender: ''));
		self::assertSame(expected: '', actual: $document->file(caseId: '', metadata: ['source' => 'x'], sender: ''));
		self::assertSame(expected: [], actual: $this->uploads);
	}//end testNothingToFileFilesNothing()

	/**
	 * A catalogue without an E-mail type keeps the name; an unknown sender is left out.
	 *
	 * @return void
	 */
	public function testWithoutACatalogueRowTheTypeIsTheName(): void {
		$this->document(type: '')->file(caseId: 'case-1', metadata: ['source' => 'x', 'subject' => ''], sender: '');

		$metadata = $this->uploads[0]['metadata'];
		self::assertSame(expected: 'E-mail', actual: $metadata['informatieobjecttype']);
		self::assertArrayNotHasKey(key: 'sender', array: $metadata);
		self::assertSame(expected: 'mail.eml', actual: $this->uploads[0]['fileName']);
		self::assertSame(expected: 'mail.eml', actual: $metadata['title']);
	}//end testWithoutACatalogueRowTheTypeIsTheName()
}//end class
