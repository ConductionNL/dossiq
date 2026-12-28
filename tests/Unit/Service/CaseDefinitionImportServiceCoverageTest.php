<?php

/**
 * CaseDefinitionImportService coverage tests
 *
 * Validation is delegated, a component whose file is absent is skipped, a
 * component that is not JSON is an error, and a component whose write throws
 * becomes that component's error result instead of ending the import.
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
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseDefinition\PackageValidator;
use OCA\Dossiq\Service\CaseDefinition\PackageWriter;
use OCA\Dossiq\Service\CaseDefinition\WorkflowDeployer;
use OCA\Dossiq\Service\CaseDefinitionImportService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for CaseDefinitionImportService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinitionImportService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\PackageImport::class)]
class CaseDefinitionImportServiceCoverageTest extends TestCase {

	private LoggerInterface&MockObject $logger;
	private PackageWriter&MockObject $writer;
	private WorkflowDeployer&MockObject $workflows;
	private PackageValidator&MockObject $validator;

	/**
	 * The package written for the test.
	 *
	 * @var string
	 */
	private string $zipPath = '';

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$this->writer    = $this->createMock(originalClassName: PackageWriter::class);
		$this->workflows = $this->createMock(originalClassName: WorkflowDeployer::class);
		$this->validator = $this->createMock(originalClassName: PackageValidator::class);
	}//end setUp()

	/**
	 * Remove the package written for the test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->zipPath !== '' && file_exists($this->zipPath) === true) {
			unlink($this->zipPath);
		}
	}//end tearDown()

	/**
	 * The service under test.
	 *
	 * @return CaseDefinitionImportService
	 */
	private function service(): CaseDefinitionImportService {
		return new CaseDefinitionImportService(
			logger: $this->logger,
			writer: $this->writer,
			workflows: $this->workflows,
			validator: $this->validator,
		);
	}//end service()

	/**
	 * Write a ZIP holding these files, and have the validator accept it naming these components.
	 *
	 * @param array<string, string> $files      File name => content.
	 * @param array<int, string>    $components The manifest's components.
	 *
	 * @return string The ZIP path.
	 */
	private function package(array $files, array $components): string {
		$this->zipPath = (string)tempnam(sys_get_temp_dir(), 'dqimp') . '.zip';
		$zip = new ZipArchive();
		$zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$zip->addFromString('manifest.json', '{}');
		foreach ($files as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();

		$this->validator->method('validatePackage')->with($this->zipPath)->willReturn([
			'valid' => true,
			'errors' => [],
			'warnings' => [],
			'manifest' => ['components' => $components],
			'conflicts' => [],
		]);

		return $this->zipPath;
	}//end package()

	/**
	 * Validating a package is the validator's answer, unchanged.
	 *
	 * @return void
	 */
	public function testValidatePackageIsTheValidatorsAnswer(): void {
		$answer = ['valid' => false, 'errors' => ['no manifest'], 'warnings' => ['w'], 'manifest' => null, 'conflicts' => []];
		$this->validator->expects($this->once())->method('validatePackage')->with('/tmp/x.zip')->willReturn($answer);

		self::assertSame($answer, $this->service()->validatePackage(zipPath: '/tmp/x.zip'));
	}//end testValidatePackageIsTheValidatorsAnswer()

	/**
	 * A component whose file is absent is skipped and named, and writes nothing.
	 *
	 * @return void
	 */
	public function testAComponentWithoutItsFileIsSkipped(): void {
		$path = $this->package(files: [], components: ['statuses']);
		$this->writer->expects($this->never())->method('writeCollections');

		$result = $this->service()->importCaseDefinition(zipPath: $path);

		self::assertTrue($result['success']);
		self::assertSame(
			['status' => 'skipped', 'message' => 'Component file statuses.json not found in archive'],
			$result['components']['statuses']
		);
	}//end testAComponentWithoutItsFileIsSkipped()

	/**
	 * A component file that is not JSON is that component's error, and fails the import.
	 *
	 * @return void
	 */
	public function testAComponentThatIsNotJsonIsAnError(): void {
		$path = $this->package(files: ['documents.json' => 'not json {'], components: ['documents']);
		$this->writer->expects($this->never())->method('writeCollections');

		$result = $this->service()->importCaseDefinition(zipPath: $path);

		self::assertFalse($result['success']);
		self::assertSame('Import completed with errors', $result['message']);
		self::assertSame(
			['status' => 'error', 'message' => 'Invalid JSON in documents.json'],
			$result['components']['documents']
		);
	}//end testAComponentThatIsNotJsonIsAnError()

	/**
	 * A write that throws becomes that component's error and is logged; later components still import.
	 *
	 * @return void
	 */
	public function testAThrowingComponentIsReportedNotThrown(): void {
		$path = $this->package(
			files: ['statuses.json' => '{"statusTypes":[]}'],
			components: ['statuses', 'workflows']
		);
		$this->writer->method('writeCollections')->willThrowException(new RuntimeException('store down'));
		$this->workflows->expects($this->once())->method('deploy')
			->willReturn(['status' => 'success', 'message' => 'deployed']);
		$this->logger->expects($this->once())->method('error')->with(
			'Failed to import component {component}: {error}',
			['component' => 'statuses', 'error' => 'store down']
		);

		$result = $this->service()->importCaseDefinition(zipPath: $path, strategy: 'overwrite');

		self::assertFalse($result['success']);
		self::assertSame(['status' => 'error', 'message' => 'store down'], $result['components']['statuses']);
		self::assertSame(['status' => 'success', 'message' => 'deployed'], $result['components']['workflows']);
	}//end testAThrowingComponentIsReportedNotThrown()
}//end class
