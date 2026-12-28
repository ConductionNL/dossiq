<?php

/**
 * ReconcileCaseDeadlinesWithTerms failure-path tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/termijn-binding/spec.md#requirement-existing-cases-are-repaired-once-req-ote-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\ReconcileCaseDeadlinesWithTerms;
use OCA\Dossiq\Tests\Unit\Service\SubstitutionObjectServiceStub;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the branches ReconcileCaseDeadlinesWithTermsTest leaves out.
 */
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchema::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchemas::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Repair\ReconcileCaseDeadlinesWithTerms::class)]
class ReconcileCaseDeadlinesWithTermsCoverageTest extends TestCase {

	/**
	 * The mirror.
	 *
	 * @var CaseDeadlineMirrorInterface&MockObject
	 */
	private CaseDeadlineMirrorInterface&MockObject $mirror;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mirror = $this->createMock(originalClassName: CaseDeadlineMirrorInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The step over a store answering the given term rows.
	 *
	 * @param array<int, array<string, mixed>> $rows       The term instance rows.
	 * @param string                           $termSchema The configured term instance schema.
	 *
	 * @return ReconcileCaseDeadlinesWithTerms
	 */
	private function step(array $rows, string $termSchema = 'deadlineInstance'): ReconcileCaseDeadlinesWithTerms {
		$store = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$store->method('searchObjectsBySlug')->willReturn($rows);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'termijn_instance_schema' => $termSchema][$key] ?? ''
		);

		return new ReconcileCaseDeadlinesWithTerms(settingsService: $settings, mirror: $this->mirror, logger: $this->logger);
	}//end step()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame(expected: 'Write every Dossiq case deadline from its statutory term', actual: $this->step(rows: [])->getName());
	}//end testName()

	/**
	 * A case that cannot be reconciled is counted as failed and logged; the rest still run.
	 *
	 * @return void
	 */
	public function testAFailingCaseIsCountedAndLogged(): void {
		$this->mirror->method('isStatutory')->willReturn(true);
		$this->mirror->method('follow')->willReturnCallback(
			static function (string $caseId): bool {
				if ($caseId === 'broken') {
					throw new RuntimeException('store refused');
				}

				return true;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq case deadline repair: a case could not be reconciled',
			['case' => 'broken', 'error' => 'store refused']
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Case deadlines from their statutory terms: 1 written, 0 already right, 1 failed.');

		$this->step(rows: [['case' => 'broken'], ['case' => 'fine']])->run(output: $output);
	}//end testAFailingCaseIsCountedAndLogged()

	/**
	 * Without a configured term schema the step warns and reconciles nothing.
	 *
	 * @return void
	 */
	public function testUnconfiguredTermSchemaSkips(): void {
		$this->mirror->expects($this->never())->method('follow');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Term instances not readable (schemas unconfigured, or the read was refused). Skipping the case deadline repair.');
		$output->expects($this->never())->method('info');

		$this->step(rows: [['case' => 'c1']], termSchema: '')->run(output: $output);
	}//end testUnconfiguredTermSchemaSkips()
}//end class
