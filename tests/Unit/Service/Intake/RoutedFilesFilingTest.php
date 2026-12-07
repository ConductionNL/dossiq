<?php

/**
 * RoutedFilesFiling: each file of a routed channel message becomes an
 * incoming document of the case it opened; a file without bytes is skipped,
 * a path in a name is dropped, and a file that cannot be stored is logged
 * without stopping the others.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/intake-from-a-channel/spec.md#requirement-a-case-can-be-started-from-a-word-or-excel-document-req-crs-25
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\Intake\RoutedFilesFiling;
use OCA\Dossiq\Service\Intake\RoutedMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class RoutedFilesFilingTest extends TestCase {

	/**
	 * A routed message carrying files.
	 *
	 * @param array<int, mixed> $files The files.
	 *
	 * @return RoutedMessage The message.
	 */
	private static function routed(array $files): RoutedMessage {
		return new RoutedMessage(
			message: ['channelId' => 'public-space-report', 'text' => 'Losse stoeptegel'],
			payload: ['caseType' => 'ct-mor'],
			ruleName: 'Meldingen',
			channel: 'public-space-report',
			externalId: 'r-1',
			files: $files
		);
	}

	public function testEveryFileWithBytesIsFiledAsAnIncomingAttachment(): void {
		$uploads = [];
		$documents = $this->createMock(CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			static function (string $caseId, string $fileName, string $content, array $metadata) use (&$uploads): array {
				$uploads[] = [$caseId, $fileName, $content, $metadata];

				return [];
			}
		);
		$types = $this->createMock(DocumentTypeResolver::class);
		$types->method('resolve')->with('Bijlage')->willReturn('https://example.org/catalogi/bijlage');

		$filed = (new RoutedFilesFiling(documents: $documents, types: $types, logger: $this->createMock(LoggerInterface::class)))
			->fileOn(caseId: 'case-7', routed: self::routed([
				['name' => '../../etc/foto.jpg', 'mime' => 'image/jpeg', 'content' => 'jpg'],
				['name' => 'leeg.txt', 'mime' => 'text/plain', 'content' => ''],
				['mime' => '', 'content' => 'raw'],
				'not a file',
			]));

		$this->assertSame(2, $filed);
		$this->assertSame(['case-7', 'foto.jpg', 'jpg'], array_slice($uploads[0], 0, 3));
		$this->assertSame(
			[
				'title' => 'foto.jpg',
				'format' => 'image/jpeg',
				'direction' => 'incoming',
				'keywords' => ['public-space-report'],
				'description' => 'Losse stoeptegel',
				'informatieobjecttype' => 'https://example.org/catalogi/bijlage',
			],
			$uploads[0][3]
		);
		$this->assertSame('bijlage-3', $uploads[1][1]);
		$this->assertSame('application/octet-stream', $uploads[1][3]['format']);
	}

	public function testAFileThatCannotBeStoredIsLoggedAndTheOthersStillGo(): void {
		$calls = 0;
		$documents = $this->createMock(CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			static function () use (&$calls): array {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('OpenRegister is not available');
				}

				return [];
			}
		);
		$types = $this->createMock(DocumentTypeResolver::class);
		$types->method('resolve')->willReturn('');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$filed = (new RoutedFilesFiling(documents: $documents, types: $types, logger: $logger))
			->fileOn(caseId: 'case-7', routed: self::routed([
				['name' => 'a.pdf', 'mime' => 'application/pdf', 'content' => 'a'],
				['name' => 'b.pdf', 'mime' => 'application/pdf', 'content' => 'b'],
			]));

		$this->assertSame(1, $filed);
		$this->assertSame(2, $calls);
	}
}
