<?php

/**
 * Unit tests for ZgwDocumentService: a document's bytes, its upload in parts and the legacy tree.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Storing, reading, the upload in parts, the legacy fallback and deleting.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwDocumentService::class)]
final class ZgwDocumentServiceTest extends TestCase {

	/**
	 * The document folder's files, by name: their content, or null for a sub-folder.
	 *
	 * @var array<string, string|null>
	 */
	private array $files = [];

	/**
	 * Names deleted from the document folder (and 'FOLDER' when the folder itself was).
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * A file double over the in-memory folder.
	 *
	 * @param string $name The name.
	 * @param int    $id   Its id.
	 *
	 * @return File
	 */
	private function file(string $name, int $id=10): File {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturnCallback(fn () => $this->files[$name]);
		$file->method('putContent')->willReturnCallback(
			function ($data) use ($name): void {
				$this->files[$name] = $data;
			}
		);
		$file->method('getId')->willReturn($id);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('delete')->willReturnCallback(
			function () use ($name): void {
				$this->deleted[] = $name;
				unset($this->files[$name]);
			}
		);
		return $file;
	}//end file()

	/**
	 * The in-memory document folder.
	 *
	 * @param bool $deleteFails Whether deleting the folder throws.
	 *
	 * @return Folder
	 */
	private function folder(bool $deleteFails=false): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $path): File {
				$this->files[$path] = '';
				return $this->file($path);
			}
		);
		$folder->method('get')->willReturnCallback(
			function (string $path) {
				if (array_key_exists($path, $this->files) === false) {
					throw new NotFoundException($path);
				}
				if ($this->files[$path] === null) {
					return $this->createMock(Folder::class);
				}
				return $this->file($path);
			}
		);
		$folder->method('delete')->willReturnCallback(
			function () use ($deleteFails): void {
				if ($deleteFails === true) {
					throw new RuntimeException('locked');
				}
				$this->deleted[] = 'FOLDER';
			}
		);
		return $folder;
	}//end folder()

	/**
	 * The service with the given document folder answer and legacy user folder.
	 *
	 * @param mixed            $docFolder What getObjectFolder answers (a Folder, anything else, or null for no file service).
	 * @param ?Folder          $userFolder The legacy owner's user folder, or null when it cannot be had.
	 * @param string           $register   The configured register.
	 * @param ?LoggerInterface $logger     The logger.
	 *
	 * @return ZgwDocumentService
	 */
	private function service(mixed $docFolder, ?Folder $userFolder=null, string $register='5', ?LoggerInterface $logger=null): ZgwDocumentService {
		$fileService = null;
		if ($docFolder !== null) {
			$fileService = new class($docFolder) {
				public array $asked = [];
				public function __construct(private mixed $folder) {
				}
				public function getObjectFolder(string $objectEntity, string $registerId): mixed {
					$this->asked[] = [$objectEntity, $registerId];
					return $this->folder;
				}
			};
		}
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFileService')->willReturn($fileService);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($key === 'register' ? $register : ''));
		$root = $this->createMock(IRootFolder::class);
		if ($userFolder === null) {
			$root->method('getUserFolder')->willThrowException(new RuntimeException('no user'));
		} else {
			$root->method('getUserFolder')->with('admin')->willReturn($userFolder);
		}

		return new ZgwDocumentService($root, $settings, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end service()

	/**
	 * Base64 content is decoded into the document folder; its size, content, id and mime type read back.
	 *
	 * @return void
	 */
	public function testBase64IsStoredAndReadBack(): void {
		$service = $this->service($this->folder());

		$this->assertSame(5, $service->storeBase64('doc-1', 'brief.pdf', base64_encode('hallo')));
		$this->assertSame('hallo', $service->getContent('doc-1', 'brief.pdf'));
		$this->assertSame(10, $service->getFileId('doc-1', 'brief.pdf'));
		$this->assertSame('application/pdf', $service->getMimeType('doc-1', 'brief.pdf'));
		$this->assertTrue($service->fileExists('doc-1', 'brief.pdf'));
		$this->assertFalse($service->fileExists('doc-1', 'ander.pdf'));
	}//end testBase64IsStoredAndReadBack()

	/**
	 * Invalid or empty base64 is refused before anything is written.
	 *
	 * @return void
	 */
	public function testInvalidBase64IsRefused(): void {
		foreach (['not base64!', ''] as $content) {
			try {
				$this->service($this->folder())->storeBase64('d', 'f', $content);
				$this->fail('accepted ' . $content);
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Invalid base64 content', $e->getMessage());
			}
		}
		$this->assertSame([], $this->files);
	}//end testInvalidBase64IsRefused()

	/**
	 * Parts are stored as _part_N, listed when present, merged in order into the file and then removed.
	 *
	 * @return void
	 */
	public function testPartsAreMergedInOrderAndRemoved(): void {
		$service = $this->service($this->folder());

		$this->assertSame(3, $service->storeChunk('doc-1', 2, 'def'));
		$this->assertSame([2], $service->getUploadedChunks('doc-1', 3));
		$service->storeChunk('doc-1', 1, 'abc');
		$service->storeChunk('doc-1', 3, 'g');
		$this->assertSame([1, 2, 3], $service->getUploadedChunks('doc-1', 3));

		$this->assertSame(7, $service->mergeChunks('doc-1', 'groot.pdf', 3));

		$this->assertSame(['groot.pdf' => 'abcdefg'], $this->files);
		$this->assertSame(['_part_1', '_part_2', '_part_3'], $this->deleted);
	}//end testPartsAreMergedInOrderAndRemoved()

	/**
	 * A missing part refuses the merge and names it; a part that is a folder too.
	 *
	 * @return void
	 */
	public function testAMergeWithAMissingOrBadPartIsRefused(): void {
		$service = $this->service($this->folder());
		$service->storeChunk('doc-1', 1, 'abc');
		try {
			$service->mergeChunks('doc-1', 'f.pdf', 2);
			$this->fail('merged with a part missing');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Missing chunk 2 of 2 for document doc-1', $e->getMessage());
		}

		$this->files['_part_2'] = null;
		$this->expectExceptionMessage('Chunk 2 is not a file');
		$service->mergeChunks('doc-1', 'f.pdf', 2);
	}//end testAMergeWithAMissingOrBadPartIsRefused()

	/**
	 * Removing parts that are already gone is fine.
	 *
	 * @return void
	 */
	public function testAMergeSkipsPartsAlreadyGone(): void {
		$folder = $this->createMock(Folder::class);
		$part = $this->createMock(File::class);
		$part->method('getContent')->willReturn('x');
		$calls = 0;
		$folder->method('get')->willReturnCallback(
			function () use (&$calls, $part) {
				$calls++;
				if ($calls > 1) {
					throw new NotFoundException('gone');
				}
				return $part;
			}
		);
		$folder->method('newFile')->willReturn($this->createMock(File::class));

		$this->assertSame(1, $this->service($folder)->mergeChunks('d', 'f', 1));
	}//end testAMergeSkipsPartsAlreadyGone()

	/**
	 * A file not in the document folder is read from the legacy tree admin/dossiq/documenten/<uuid>.
	 *
	 * @return void
	 */
	public function testAFileFallsBackToTheLegacyTree(): void {
		$legacyFile = $this->createMock(File::class);
		$legacyFile->method('getContent')->willReturn('oud');
		$legacy = $this->createMock(Folder::class);
		$legacy->method('get')->willReturnCallback(fn (string $p) => ($p === 'oud.pdf' ? $legacyFile : $this->createMock(Folder::class)));
		$user = $this->createMock(Folder::class);
		$user->method('nodeExists')->with('dossiq/documenten/doc-1')->willReturn(true);
		$user->method('get')->with('dossiq/documenten/doc-1')->willReturn($legacy);
		$this->files['oud.pdf'] = null;

		$service = $this->service($this->folder(), $user);

		$this->assertSame('oud', $service->getContent('doc-1', 'oud.pdf'));
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('Expected a file, got a folder');
		$service->getContent('doc-1', 'map');
	}//end testAFileFallsBackToTheLegacyTree()

	/**
	 * Without a legacy folder (absent, not a folder, or the user folder unavailable) the original not-found stands.
	 *
	 * @return void
	 */
	public function testWithoutALegacyFolderTheFileIsNotFound(): void {
		$absent = $this->createMock(Folder::class);
		$absent->method('nodeExists')->willReturn(false);
		$aFile = $this->createMock(Folder::class);
		$aFile->method('nodeExists')->willReturn(true);
		$aFile->method('get')->willReturn($this->createMock(File::class));

		foreach (['absent' => $absent, 'a file' => $aFile, 'no user folder' => null] as $case => $user) {
			$this->assertFalse($this->service($this->folder(), $user)->fileExists('doc-1', 'x.pdf'), $case);
		}
	}//end testWithoutALegacyFolderTheFileIsNotFound()

	/**
	 * Deleting removes the document folder and the legacy folder; a failure in either is logged and the other still goes.
	 *
	 * @return void
	 */
	public function testDeletingRemovesBothLocations(): void {
		$legacyDeleted = false;
		$legacy = $this->createMock(Folder::class);
		$legacy->method('delete')->willReturnCallback(
			function () use (&$legacyDeleted): void {
				$legacyDeleted = true;
			}
		);
		$user = $this->createMock(Folder::class);
		$user->method('nodeExists')->willReturn(true);
		$user->method('get')->willReturn($legacy);

		$this->service($this->folder(), $user)->deleteFiles('doc-1');
		$this->assertSame(['FOLDER'], $this->deleted);
		$this->assertTrue($legacyDeleted);

		$legacyDeleted = false;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Failed to delete the document folder for doc-1', ['exception' => 'locked']);
		$this->service($this->folder(deleteFails: true), $user, logger: $logger)->deleteFiles('doc-1');
		$this->assertTrue($legacyDeleted);

		$broken = $this->createMock(Folder::class);
		$broken->method('delete')->willThrowException(new RuntimeException('busy'));
		$brokenUser = $this->createMock(Folder::class);
		$brokenUser->method('nodeExists')->willReturn(true);
		$brokenUser->method('get')->willReturn($broken);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Failed to delete document files for doc-1', ['exception' => 'busy']);
		$this->service($this->folder(), $brokenUser, logger: $logger)->deleteFiles('doc-1');
	}//end testDeletingRemovesBothLocations()

	/**
	 * Without OpenRegister, without a register, or without a folder from OpenRegister nothing can be written.
	 *
	 * @return void
	 */
	public function testNoFolderNoWrite(): void {
		foreach ([
			'OpenRegister is unavailable, so document d has no folder to be written to' => [null, '5'],
			'The dossier register is not configured'                               => [$this->folder(), ''],
			'OpenRegister returned no folder for document d'                       => ['not a folder', '5'],
		] as $message => [$folder, $register]) {
			try {
				$this->service($folder, null, $register)->storeChunk('d', 1, 'x');
				$this->fail('wrote without a folder: ' . $message);
			} catch (RuntimeException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}//end testNoFolderNoWrite()
}//end class
