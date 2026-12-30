<?php

/**
 * Dossier ZIP exports: which documents go in, and how the archive is built.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\DossierZipExporter;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\ZipManifestBuilder;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../../Support/function-shadows.php';

#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\DossierZipExporter::class)]
class DossierZipExporterTest extends TestCase {

	/**
	 * The dossier orchestrator.
	 *
	 * @var CaseDocumentsService&MockObject
	 */
	private CaseDocumentsService&MockObject $files;

	/**
	 * The ZIP builder.
	 *
	 * @var ZipManifestBuilder&MockObject
	 */
	private ZipManifestBuilder&MockObject $zip;

	/**
	 * Fresh collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->files = $this->createMock(CaseDocumentsService::class);
		$this->zip   = $this->createMock(ZipManifestBuilder::class);
	}//end setUp()

	/**
	 * The exporter under test.
	 *
	 * @return DossierZipExporter
	 */
	private function exporter(): DossierZipExporter {
		return new DossierZipExporter($this->files, $this->zip, $this->createMock(LoggerInterface::class));
	}//end exporter()

	/**
	 * Without a selection every document of the case's dossier is exported.
	 *
	 * @return void
	 */
	public function testWithoutASelectionEveryDocumentIsExported(): void {
		$docs = [['id' => 'd1'], ['id' => 'd2']];
		$this->files->expects($this->once())->method('getDossierForCase')->with('case-1')
			->willReturn(['informatieobjecten' => $docs]);

		self::assertSame($docs, $this->exporter()->collectDocuments('case-1', []));
	}//end testWithoutASelectionEveryDocumentIsExported()

	/**
	 * A selection narrows to those ids, compared as strings, as a list without gaps.
	 *
	 * @return void
	 */
	public function testASelectionNarrowsToAListOfThoseDocuments(): void {
		$this->files->method('getDossierForCase')->willReturn(
			['informatieobjecten' => [['id' => 'd1'], ['id' => '2'], ['title' => 'no id'], ['id' => 'd3']]]
		);

		self::assertSame(
			[['id' => '2'], ['id' => 'd3']],
			$this->exporter()->collectDocuments('case-1', [2, 'd3', 'unknown'])
		);
	}//end testASelectionNarrowsToAListOfThoseDocuments()

	/**
	 * A dossier without a document list exports nothing.
	 *
	 * @return void
	 */
	public function testADossierWithoutDocumentsExportsNothing(): void {
		$this->files->method('getDossierForCase')->willReturnOnConsecutiveCalls([], ['informatieobjecten' => 'oops']);

		self::assertSame([], $this->exporter()->collectDocuments('case-1', []));
		self::assertSame([], $this->exporter()->collectDocuments('case-1', ['d1']));
	}//end testADossierWithoutDocumentsExportsNothing()

	/**
	 * The archive is built per type by default, flat on request, and its bytes returned.
	 *
	 * @return void
	 */
	public function testTheArchiveBytesAreReturnedForEitherLayout(): void {
		$docs    = [['id' => 'd1']];
		$layouts = [];
		$paths   = [];
		$this->zip->expects($this->exactly(2))->method('buildZip')->willReturnCallback(
			static function (string $targetPath, array $documents, string $layout) use ($docs, &$layouts, &$paths): array {
				self::assertSame($docs, $documents);
				file_put_contents($targetPath, 'PK-' . $layout);
				$layouts[] = $layout;
				$paths[]   = $targetPath;

				return [];
			}
		);

		self::assertSame('PK-per-type', $this->exporter()->buildZipData($docs, false));
		self::assertSame('PK-flat', $this->exporter()->buildZipData($docs, true));
		self::assertSame([ZipManifestBuilder::LAYOUT_PER_TYPE, ZipManifestBuilder::LAYOUT_FLAT], $layouts);
		foreach ($paths as $path) {
			self::assertFileDoesNotExist($path);
		}
	}//end testTheArchiveBytesAreReturnedForEitherLayout()

	/**
	 * A failing build propagates and still removes the temp file.
	 *
	 * @return void
	 */
	public function testAFailingBuildPropagatesAndCleansUp(): void {
		$path = null;
		$this->zip->method('buildZip')->willReturnCallback(
			static function (string $targetPath) use (&$path): array {
				$path = $targetPath;
				throw new RuntimeException('zip failed');
			}
		);

		try {
			$this->exporter()->buildZipData([], true);
			self::fail('Expected the build failure to propagate');
		} catch (RuntimeException $e) {
			self::assertSame('zip failed', $e->getMessage());
		}

		self::assertIsString($path);
		self::assertFileDoesNotExist($path);
	}//end testAFailingBuildPropagatesAndCleansUp()

	/**
	 * A temporary ZIP that cannot be removed is logged with its path; the bytes are still returned.
	 *
	 * @return void
	 */
	public function testATemporaryZipThatCannotBeRemovedIsLogged(): void {
		$this->zip->method('buildZip')->willReturnCallback(
			static function (string $targetPath): array {
				file_put_contents($targetPath, 'PK-flat');
				return [];
			}
		);
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged = [$message, $context];
			}
		);
		$exporter = new DossierZipExporter($this->files, $this->zip, $logger);

		$bytes = FunctionShadow::with('unlink', static fn (string $path): bool => false, static fn (): string => $exporter->buildZipData([], true));

		self::assertSame('PK-flat', $bytes);
		self::assertSame('Dossiq dossier: temporary ZIP could not be removed', $logged[0]);
		self::assertFileExists($logged[1]['path']);
		unlink($logged[1]['path']);
	}//end testATemporaryZipThatCannotBeRemovedIsLogged()
}//end class
