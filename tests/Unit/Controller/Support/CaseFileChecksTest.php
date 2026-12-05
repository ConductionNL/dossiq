<?php

/**
 * Unit tests for CaseFileChecks.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Kernel\Contracts\DocumentWriteGateInterface;
use OCA\Dossiq\Kernel\Contracts\FileDocumentLookupInterface;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests that a case file is found only in the case's folder and refused when it may not be edited.
 */
final class CaseFileChecksTest extends TestCase {

	private const CASE_ID = 'd0d1386f-8bc6-4759-b5c6-33f552faf2bd';

	/**
	 * The checks over a store that answers the file id with the given node.
	 *
	 * @param mixed                            $node      What the store answers, or a Throwable it throws.
	 * @param ContainerInterface|null          $container The container; the default holds a guard that reads everything.
	 * @param DocumentWriteGateInterface|null  $writeGate The write gate.
	 * @param string                           $document  The document record that names the file.
	 *
	 * @return CaseFileChecks
	 */
	private function checks(
		mixed $node,
		?ContainerInterface $container = null,
		?DocumentWriteGateInterface $writeGate = null,
		string $document = '',
	): CaseFileChecks {
		$folder = $this->createMock(originalClassName: Folder::class);
		if ($node instanceof \Throwable) {
			$folder->method('getFirstNodeById')->willThrowException($node);
		} else {
			$folder->method('getFirstNodeById')->willReturn($node);
		}

		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->with(CaseFileChecks::STORE_USER)->willReturn($folder);

		$documents = $this->createMock(originalClassName: FileDocumentLookupInterface::class);
		$documents->method('recordIdOfFile')->willReturn($document);

		if ($container === null) {
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->willReturn(new class {
				/**
				 * Every file is readable.
				 *
				 * @param int $fileId The file id.
				 *
				 * @return bool
				 */
				public function mayRead(int $fileId): bool {
					return true;
				}
			});
		}

		return new CaseFileChecks(
			rootFolder: $root,
			writeGate: ($writeGate ?? $this->createMock(originalClassName: DocumentWriteGateInterface::class)),
			documents: $documents,
			container: $container,
		);
	}//end checks()

	/**
	 * A file at the given path.
	 *
	 * @param string $path The path.
	 *
	 * @return File
	 */
	private function file(string $path): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getPath')->willReturn($path);
		return $file;
	}//end file()

	/**
	 * A file in the case's own folder is the case's file.
	 *
	 * @return void
	 */
	public function testAFileInTheCaseFolderIsFound(): void {
		$file = $this->file(path: '/openregister/files/Register/' . self::CASE_ID . '/a.md');

		self::assertSame(expected: $file, actual: $this->checks(node: $file)->caseFile(caseId: self::CASE_ID, fileId: 42));
	}//end testAFileInTheCaseFolderIsFound()

	/**
	 * No id, a store that fails and a folder are none of the case's files.
	 *
	 * @return void
	 */
	public function testNoIdAFailingStoreAndAFolderFindNothing(): void {
		$file = $this->file(path: '/openregister/files/Register/' . self::CASE_ID . '/a.md');

		self::assertNull(actual: $this->checks(node: $file)->caseFile(caseId: self::CASE_ID, fileId: 0));
		self::assertNull(actual: $this->checks(node: new RuntimeException('down'))->caseFile(caseId: self::CASE_ID, fileId: 42));
		self::assertNull(actual: $this->checks(node: $this->createMock(originalClassName: Folder::class))->caseFile(caseId: self::CASE_ID, fileId: 42));
	}//end testNoIdAFailingStoreAndAFolderFindNothing()

	/**
	 * Without OpenRegister's restriction guard the file is refused as unavailable.
	 *
	 * @return void
	 */
	public function testWithoutTheRestrictionGuardTheFileIsRefused(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no openregister'));

		$refusal = $this->checks(node: null, container: $container)->fileRefusal(user: $this->createMock(originalClassName: IUser::class), fileId: 42);

		self::assertNotNull(actual: $refusal);
		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $refusal->getStatus());
	}//end testWithoutTheRestrictionGuardTheFileIsRefused()

	/**
	 * A readable file of a document asks the write gate, and its answer stands.
	 *
	 * @return void
	 */
	public function testAFileOfADocumentAsksTheWriteGate(): void {
		$writeGate = $this->createMock(originalClassName: DocumentWriteGateInterface::class);
		$writeGate->expects(self::once())->method('refusedWrite')
			->with(self::anything(), 'doc-1')
			->willReturn(null);

		$checks = $this->checks(node: null, writeGate: $writeGate, document: 'doc-1');

		self::assertNull(actual: $checks->fileRefusal(user: $this->createMock(originalClassName: IUser::class), fileId: 42));
	}//end testAFileOfADocumentAsksTheWriteGate()
}//end class
