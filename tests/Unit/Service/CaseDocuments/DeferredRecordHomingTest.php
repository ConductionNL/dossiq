<?php

/**
 * Tests for DeferredRecordHoming.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentProjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCA\Dossiq\Service\CaseDocuments\DeferredRecordHoming;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A file written into a record's own folder is homed into the case of the record's earliest join when the process ends.
 */
class DeferredRecordHomingTest extends TestCase {
	private const RECORD_FILE = '/openregister/files/Open Registers/Dossiq Register/rec-1/Bevestiging.docx';

	/** @var DocumentJoinHomingInterface&MockObject The homing double. */
	private DocumentJoinHomingInterface&MockObject $homing;

	/** @var DocumentRecordStoreInterface&MockObject The store double. */
	private DocumentRecordStoreInterface&MockObject $store;

	/** @var DocumentProjectionServiceInterface&MockObject Runs the flush as the system. */
	private DocumentProjectionServiceInterface&MockObject $projection;

	/** @var LoggerInterface&MockObject Where a failed flush lands. */
	private LoggerInterface&MockObject $logger;

	/** @var DeferredRecordHoming The service under test. */
	private DeferredRecordHoming $deferred;

	/**
	 * Doubles whose system run counts and runs the operation.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->homing = $this->createMock(originalClassName: DocumentJoinHomingInterface::class);
		$this->store = $this->createMock(originalClassName: DocumentRecordStoreInterface::class);
		$this->projection = $this->createMock(originalClassName: DocumentProjectionServiceInterface::class);
		$this->projection->method('asSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->deferred = new DeferredRecordHoming(homing: $this->homing, store: $this->store, projection: $this->projection, logger: $this->logger);
	}//end setUp()

	/**
	 * A file double at a path.
	 *
	 * @param string $path The node path.
	 *
	 * @return File&MockObject
	 */
	private function file(string $path): File&MockObject {
		$node = $this->createMock(originalClassName: File::class);
		$node->method('getPath')->willReturn($path);
		return $node;
	}//end file()

	/**
	 * The record's file goes to the case of its earliest join, once, however often the folder was written.
	 *
	 * @return void
	 */
	public function testARecordFolderFileIsHomedIntoTheEarliestJoinsCase(): void {
		$this->store->expects($this->once())->method('joinsFor')->with('rec-1')->willReturn([
			['case' => 'case-late', 'registrationDate' => '2026-12-03T11:25:00+00:00'],
			['case' => 'case-early', 'registrationDate' => '2026-12-03T10:00:00+00:00'],
		]);
		$this->homing->expects($this->once())->method('home')->with('case-early', 'rec-1')->willReturn(true);

		$this->deferred->homeAtEnd(node: $this->file(path: self::RECORD_FILE));
		$this->deferred->homeAtEnd(node: $this->file(path: self::RECORD_FILE));
		$this->deferred->flush();
		$this->deferred->flush();
	}//end testARecordFolderFileIsHomedIntoTheEarliestJoinsCase()

	/**
	 * A record without a join moves nothing.
	 *
	 * @return void
	 */
	public function testARecordWithoutAJoinMovesNothing(): void {
		$this->store->method('joinsFor')->willReturn([]);
		$this->homing->expects($this->never())->method('home');

		$this->deferred->homeAtEnd(node: $this->file(path: self::RECORD_FILE));
		$this->deferred->flush();
	}//end testARecordWithoutAJoinMovesNothing()

	/**
	 * A file deeper than an object's own folder, or outside the register tree, is not remembered.
	 *
	 * @return void
	 */
	public function testOnlyAFileDirectlyInAnObjectFolderIsRemembered(): void {
		$this->store->expects($this->never())->method('joinsFor');

		$this->deferred->homeAtEnd(node: $this->file(path: '/openregister/files/Open Registers/Dossiq Register/rec-1/sub/a.pdf'));
		$this->deferred->homeAtEnd(node: $this->file(path: '/admin/files/Documents/a.pdf'));
		$this->deferred->flush();
	}//end testOnlyAFileDirectlyInAnObjectFolderIsRemembered()

	/**
	 * A failing flush is logged and never thrown.
	 *
	 * @return void
	 */
	public function testAFailingFlushIsLoggedAndNeverThrown(): void {
		$this->store->method('joinsFor')->willThrowException(new RuntimeException('register gone'));
		$this->logger->expects($this->once())->method('warning');

		$this->deferred->homeAtEnd(node: $this->file(path: self::RECORD_FILE));
		$this->deferred->flush();
	}//end testAFailingFlushIsLoggedAndNeverThrown()
}//end class
