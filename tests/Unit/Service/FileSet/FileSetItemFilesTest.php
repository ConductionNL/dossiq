<?php

/**
 * Both files of a file set item are read through the document loader, with a name and a type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\FileSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-delivered-set/spec.md#requirement-the-delivered-rendition-is-compared-with-its-original-req-wds-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\FileSet;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Service\FileSet\FileSetItemFiles;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-WDS-004: what the compare dialog reads.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\FileSet\FileSetItemFiles::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class FileSetItemFilesTest extends TestCase {

	/**
	 * A set with one redacted item and one item whose original is gone.
	 *
	 * @var array<string, mixed>
	 */
	private array $set = [
		'case'  => 'case-1',
		'items' => [
			['deliveredRef' => 'doc-red', 'originalRef' => 'doc-orig', 'fileName' => 'besluit-gelakt.pdf', 'classification' => 'deels_openbaar'],
			['deliveredRef' => 'doc-gone', 'originalRef' => 'doc-gone', 'fileName' => 'nota.odt', 'classification' => 'openbaar'],
		],
	];

	/**
	 * The service over an in-memory register with two documents.
	 *
	 * @return FileSetItemFiles
	 */
	private function files(): FileSetItemFiles {
		$store = new InMemoryRegister();
		$store->seed(schema: 'document', uuid: 'doc-orig', row: ['fileName' => 'besluit.docx', 'content' => base64_encode('origineel')]);
		$store->seed(schema: 'document', uuid: 'doc-bare', row: ['content' => '!!! not base64 !!!']);
		$store->seed(schema: 'document', uuid: 'doc-red', row: ['title' => 'besluit-gelakt.pdf', 'format' => 'application/pdf', 'content' => base64_encode('gelakt')]);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'document_schema' => 'document'][$key] ?? $default)
		);

		return new FileSetItemFiles(
			documents: new DisclosureCaseDocuments(
				settingsService: $settings,
				rootFolder: $this->createMock(IRootFolder::class),
				logger: new NullLogger()
			),
		);
	}//end files()

	/**
	 * Both sides are named and typed; a missing format comes from the extension.
	 *
	 * @return void
	 */
	public function testDescribeNamesAndTypesBothFiles(): void {
		$sides = $this->files()->describe(set: $this->set, index: 0);

		$this->assertSame(
			[
				'original'  => ['fileName' => 'besluit.docx', 'mimeType' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'readable' => true],
				'delivered' => ['fileName' => 'besluit-gelakt.pdf', 'mimeType' => 'application/pdf', 'readable' => true],
			],
			$sides
		);
	}//end testDescribeNamesAndTypesBothFiles()

	/**
	 * Each side answers its own bytes.
	 *
	 * @return void
	 */
	public function testReadAnswersTheBytesOfEachSide(): void {
		$files = $this->files();

		$this->assertSame('origineel', $files->read(set: $this->set, index: 0, side: 'original')['bytes']);
		$this->assertSame('gelakt', $files->read(set: $this->set, index: 0, side: 'delivered')['bytes']);
	}//end testReadAnswersTheBytesOfEachSide()

	/**
	 * A document that cannot be read is unreadable, never an empty file.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsNotAnEmptyFile(): void {
		$files = $this->files();

		$this->assertNull($files->read(set: $this->set, index: 1, side: 'delivered'));
		$sides = $files->describe(set: $this->set, index: 1);
		$this->assertFalse($sides['delivered']['readable']);
		$this->assertSame('nota.odt', $sides['delivered']['fileName']);
		$this->assertSame('application/vnd.oasis.opendocument.text', $sides['delivered']['mimeType']);
	}//end testAnUnreadableDocumentIsNotAnEmptyFile()

	/**
	 * An unknown item or side answers nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownItemOrSideAnswersNothing(): void {
		$files = $this->files();

		$this->assertNull($files->describe(set: $this->set, index: 7));
		$this->assertNull($files->describe(set: $this->set, index: -1));
		$this->assertNull($files->describe(set: ['items' => 'not a list'], index: 0));
		$this->assertNull($files->read(set: $this->set, index: 0, side: 'bijlage'));
	}//end testAnUnknownItemOrSideAnswersNothing()

	/**
	 * An original whose document carries no name is named after its side, not after the item's delivered file name.
	 *
	 * @return void
	 */
	public function testAnUnnamedOriginalIsNamedAfterItsSide(): void {
		$set = ['items' => [['originalRef' => 'doc-bare', 'deliveredRef' => 'doc-red', 'fileName' => 'besluit-gelakt.pdf']]];

		$sides = $this->files()->describe(set: $set, index: 0);

		$this->assertSame('original', $sides['original']['fileName']);
		$this->assertSame('besluit-gelakt.pdf', $sides['delivered']['fileName']);
	}//end testAnUnnamedOriginalIsNamedAfterItsSide()

	/**
	 * Content that is not base64 is unreadable, never an empty file.
	 *
	 * @return void
	 */
	public function testContentThatIsNotBase64IsUnreadable(): void {
		$set = ['items' => [['originalRef' => 'doc-bare', 'deliveredRef' => 'doc-red']]];
		$files = $this->files();

		$this->assertFalse($files->describe(set: $set, index: 0)['original']['readable']);
		$this->assertNull($files->read(set: $set, index: 0, side: 'original'));
	}//end testContentThatIsNotBase64IsUnreadable()

	/**
	 * A negative position or an entry that is no item answers nothing, even when the list holds that key.
	 *
	 * @return void
	 */
	public function testANegativePositionOrANonItemAnswersNothing(): void {
		$files = $this->files();

		$this->assertNull($files->describe(set: ['items' => [-1 => ['originalRef' => 'doc-orig']]], index: -1));
		$this->assertNull($files->describe(set: ['items' => ['not an item']], index: 0));
	}//end testANegativePositionOrANonItemAnswersNothing()
}//end class
