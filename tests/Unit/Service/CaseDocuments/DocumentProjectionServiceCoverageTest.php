<?php

/**
 * DocumentProjectionService system run and unrecorded rehome tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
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
 *
 * @spec openspec/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\DocumentDefaults;
use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\CaseDocuments\ExecutableDropRefusal;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\SettingsService;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Without OpenRegister a projection runs as it is; a moved file without a record is projected afresh.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService::class)]
class DocumentProjectionServiceCoverageTest extends TestCase {

	/**
	 * The record store.
	 *
	 * @var DocumentRecordStore&MockObject
	 */
	private DocumentRecordStore $store;

	/**
	 * The service without an object store.
	 *
	 * @return DocumentProjectionService
	 */
	private function service(): DocumentProjectionService {
		$this->store = $this->createMock(DocumentRecordStore::class);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);

		return new DocumentProjectionService(
			store: $this->store,
			defaults: $this->createMock(DocumentDefaults::class),
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			refusal: $this->createMock(ExecutableDropRefusal::class),
		);
	}//end service()

	/**
	 * Without OpenRegister the operation runs once, as it is, and its answer is returned.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheOperationRunsAsItIs(): void {
		$runs = 0;

		$answer = $this->service()->asSystem(
			operation: static function () use (&$runs): string {
				$runs++;
				return 'projected';
			}
		);

		$this->assertSame(expected: 'projected', actual: $answer);
		$this->assertSame(expected: 1, actual: $runs);
	}//end testWithoutOpenRegisterTheOperationRunsAsItIs()

	/**
	 * A moved file without a record is projected as new: its case is looked up, and with none nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnrecordedMoveIsProjectedAfresh(): void {
		$service = $this->service();
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(42);
		$node->method('getPath')->willReturn('/anouk/files/' . DocumentProjectionService::REGISTER_ROOT . '/Zaken/case-7/brief.pdf');
		$this->store->expects($this->once())->method('findRecord')->with($this->anything(), 42)->willReturn(null);
		$this->store->expects($this->once())->method('findCase')->with('case-7')->willReturn(null);
		$this->store->expects($this->never())->method('saveRecord');

		$service->rehomeNode(node: $node, sourcePath: '/anouk/files/Old/brief.pdf');
	}//end testAnUnrecordedMoveIsProjectedAfresh()
}//end class
