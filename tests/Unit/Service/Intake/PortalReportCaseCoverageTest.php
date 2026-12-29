<?php

/**
 * PortalReportCase existing-case lookup failure test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\Intake\SystemCaseStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A register that cannot be searched for an earlier case still opens the report's case, and says so.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\PortalReportCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalReportCaseCoverageTest extends TestCase {

	/**
	 * A failed existing-case search is logged and the case is opened.
	 *
	 * @return void
	 */
	public function testAFailedExistingCaseSearchStillOpensTheCase(): void {
		$objects = new class {
			/**
			 * Refuse every search by register slug.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(mixed ...$query): array {
				throw new RuntimeException('index offline');
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		$caseType = ['id' => 'type-report', 'title' => 'Melding', 'portalReportDeclaration' => ['custodianGroup' => 'vertrouwenspersonen']];
		$cases = $this->createMock(SystemCaseStore::class);
		$cases->method('currentCaseType')->willReturn($caseType);
		$cases->expects($this->once())
			->method('write')
			->with(
				$objects,
				'dossiq',
				$this->callback(callback: static fn (array $case): bool => $case['portalReportRef'] === 'report-1'),
				$caseType
			)
			->willReturn(['id' => 'case-new']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'PortalReportCase: could not check for an existing case',
				['report' => 'report-1', 'error' => 'index offline']
			);

		$opener = new PortalReportCase(settingsService: $settings, logger: $logger, cases: $cases);

		$this->assertSame(expected: 'case-new', actual: $opener->open(report: ['id' => 'report-1', 'caseType' => 'type-report']));
	}//end testAFailedExistingCaseSearchStillOpensTheCase()
	/**
	 * Without an object service, a register, or a case type on the report, the case type is never even read.
	 *
	 * @return void
	 */
	public function testAMissingSourceOrCaseTypeReadsNoCaseType(): void {
		$service = new class {
		};
		$reports = [
			'no object service' => [null, 'dossiq', ['id' => 'report-1', 'caseType' => 'type-report']],
			'no register' => [$service, '', ['id' => 'report-1', 'caseType' => 'type-report']],
			'no case type' => [$service, 'dossiq', ['id' => 'report-1', 'caseType' => '  ']],
		];
		foreach ($reports as $label => [$objects, $register, $report]) {
			$settings = $this->createMock(originalClassName: SettingsService::class);
			$settings->method('getObjectService')->willReturn($objects);
			$settings->method('getConfigValue')->willReturnCallback(
				static fn (string $key, string $default = ''): string => (['register' => $register, 'case_schema' => 'case'][$key] ?? $default)
			);
			$cases = $this->createMock(originalClassName: SystemCaseStore::class);
			$cases->expects($this->never())->method('currentCaseType');
			$cases->expects($this->never())->method('write');
			$logger = $this->createMock(originalClassName: LoggerInterface::class);
			$logger->expects($this->never())->method('warning');

			$opener = new PortalReportCase(settingsService: $settings, logger: $logger, cases: $cases);

			self::assertSame(expected: '', actual: $opener->open(report: $report), message: $label);
		}
	}//end testAMissingSourceOrCaseTypeReadsNoCaseType()
}//end class
