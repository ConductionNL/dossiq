<?php

/**
 * Tests for ExecutableContentCheck, the executable test the upload route and the folder projection share.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\ExecutableContentCheck;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableContentCheck::class)]
class ExecutableContentCheckTest extends TestCase {
	/**
	 * Names and leading bytes with the expected verdict.
	 *
	 * @return array<string, array{0:string, 1:string, 2:bool}>
	 */
	public static function verdicts(): array {
		return [
			'blocked extension' => ['setup.exe', '%PDF', true],
			'blocked extension in capitals' => ['RUN.BAT', '', true],
			'shell script' => ['deploy.sh', '', true],
			'renamed PE binary' => ['report.pdf', 'MZ' . "\x90\x00", true],
			'renamed ELF binary' => ['photo.jpg', "\x7f" . 'ELF', true],
			'renamed script with a shebang' => ['notes.txt', '#!/b', true],
			'a real PDF' => ['report.pdf', '%PDF', false],
			'no extension, plain text' => ['README', 'Hell', false],
			'empty content' => ['empty.docx', '', false],
		];
	}//end verdicts()

	#[DataProvider('verdicts')]
	public function testTheNameOrTheLeadingBytesDecide(string $name, string $bytes, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new ExecutableContentCheck())->isExecutable(name: $name, leadingBytes: $bytes));
	}//end testTheNameOrTheLeadingBytesDecide()

	/**
	 * A text file starting with "MZ" or "#!" stays; a blocked extension still goes.
	 *
	 * @return void
	 */
	public function testATextFileThatStartsLikeABinaryIsKept(): void {
		$check = new ExecutableContentCheck();

		$this->assertFalse(condition: $check->isExecutable(name: 'notes.txt', leadingBytes: 'MZ-2', mimeType: 'text/plain'));
		$this->assertFalse(condition: $check->isExecutable(name: 'run.txt', leadingBytes: '#!/b', mimeType: 'TEXT/plain'));
		$this->assertTrue(
			condition: $check->isExecutable(name: 'report.pdf', leadingBytes: 'MZ' . "\x90\x00", mimeType: 'application/pdf')
		);
		$this->assertTrue(
			condition: $check->isExecutable(name: 'deploy.sh', leadingBytes: 'echo', mimeType: 'text/x-shellscript')
		);
	}//end testATextFileThatStartsLikeABinaryIsKept()

	/**
	 * A stored text file is judged by its extension alone.
	 *
	 * @return void
	 */
	public function testAStoredTextFileIsJudgedByItsExtensionAlone(): void {
		$check = new ExecutableContentCheck();

		$this->assertFalse(condition: $check->isExecutableFile(file: $this->file(name: 'notes.txt', content: 'MZ-2024 meeting', mimeType: 'text/plain')));
		$this->assertTrue(condition: $check->isExecutableFile(file: $this->file(name: 'report.pdf', content: 'MZ' . "\x90\x00", mimeType: 'application/pdf')));
	}//end testAStoredTextFileIsJudgedByItsExtensionAlone()

	public function testAnUploadIsReadFromItsTempPath(): void {
		$path = tempnam(sys_get_temp_dir(), 'dossiq-exe');
		file_put_contents($path, 'MZ rest of a PE header');
		try {
			$check = new ExecutableContentCheck();
			$this->assertTrue(condition: $check->isExecutableUpload(name: 'invoice.pdf', path: $path));
			file_put_contents($path, '%PDF-1.7');
			$this->assertFalse(condition: $check->isExecutableUpload(name: 'invoice.pdf', path: $path));
			$this->assertFalse(condition: $check->isExecutableUpload(name: 'invoice.pdf', path: $path . '-missing'));
		} finally {
			unlink($path);
		}
	}//end testAnUploadIsReadFromItsTempPath()

	public function testAStoredFileIsReadThroughItsNode(): void {
		$check = new ExecutableContentCheck();

		$this->assertTrue(condition: $check->isExecutableFile(file: $this->file(name: 'contract.pdf', content: "\x7fELF\x02\x01")));
		$this->assertFalse(condition: $check->isExecutableFile(file: $this->file(name: 'contract.pdf', content: '%PDF-1.7')));
		$this->assertTrue(condition: $check->isExecutableFile(file: $this->file(name: 'setup.exe', content: '%PDF-1.7')));
	}//end testAStoredFileIsReadThroughItsNode()

	public function testAnUnreadableNodeIsJudgedByItsNameAlone(): void {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn('contract.pdf');
		$node->method('fopen')->willThrowException(new NotPermittedException('no read'));

		$this->assertFalse(condition: (new ExecutableContentCheck())->isExecutableFile(file: $node));
	}//end testAnUnreadableNodeIsJudgedByItsNameAlone()

	/**
	 * A file node with this name and content.
	 *
	 * @param string $name The file name.
	 * @param string $content The content.
	 * @param string $mimeType The stored mime type.
	 *
	 * @return File The node.
	 */
	private function file(string $name, string $content, string $mimeType = 'application/octet-stream'): File {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn($name);
		$node->method('getMimeType')->willReturn($mimeType);
		$node->method('fopen')->willReturnCallback(
			static function () use ($content) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, $content);
				rewind($stream);
				return $stream;
			}
		);

		return $node;
	}//end file()
}//end class
