<?php

/**
 * ConnectedMailFiling fallback-metadata test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\Email\ConnectedMailFiling;
use OCA\Dossiq\Tests\Support\FakeMailGateway;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A mail without subject, typed attachments or resolvable document types.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Email\ConnectedMailFiling::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailDocumentNames::class)]
class ConnectedMailFilingCoverageTest extends TestCase {

	/**
	 * The file name titles a subjectless mail, an untyped attachment is binary, and unresolved types keep their name.
	 *
	 * @return void
	 */
	public function testFallbacksForAnUndescribedMail(): void {
		$mail = new FakeMailGateway();
		$mail->connected['behandelaar|7|42'] = [
			'subject' => '',
			'from' => '',
			'to' => '',
			'sentAt' => '',
			'messageId' => '',
			'source' => 'raw',
			'attachments' => [['name' => 'scan', 'mimeType' => '', 'content' => 'bytes']],
		];
		$stored = [];
		$documents = $this->createMock(originalClassName: CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			static function (string $caseId, string $fileName, string $content, array $metadata) use (&$stored): array {
				$stored[$fileName] = $metadata;
				return ['id' => 'doc'];
			}
		);
		$types = $this->createMock(originalClassName: DocumentTypeResolver::class);
		$types->method('resolve')->willReturn('');
		$correspondents = $this->createMock(originalClassName: CorrespondentWriter::class);
		$correspondents->method('partyHolding')->willReturn('');

		$filing = new ConnectedMailFiling(mail: $mail, documents: $documents, correspondents: $correspondents, types: $types, logger: new NullLogger());

		$this->assertSame(
			expected: ['filed' => true, 'files' => 2, 'reason' => ''],
			actual: $filing->fileOnCase(caseId: 'case-1', reference: '7/42', userId: 'behandelaar')
		);
		$this->assertSame(expected: ['mail.eml', 'scan'], actual: array_keys($stored));
		$this->assertSame(expected: 'mail.eml', actual: $stored['mail.eml']['title']);
		$this->assertSame(expected: 'E-mail', actual: $stored['mail.eml']['informatieobjecttype']);
		$this->assertSame(expected: 'application/octet-stream', actual: $stored['scan']['format']);
		$this->assertSame(expected: 'Bijlage', actual: $stored['scan']['informatieobjecttype']);
	}//end testFallbacksForAnUndescribedMail()
}//end class
