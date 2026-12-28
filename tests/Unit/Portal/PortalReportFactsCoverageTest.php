<?php

/**
 * PortalReportFacts failure coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Portal\PortalReportFacts;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A report whose facts cannot be read, and a report case without a case type.
 */
#[CoversClass(\OCA\Dossiq\Portal\PortalReportFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalReportFactsCoverageTest extends TestCase {

	/**
	 * The facts reader over a store.
	 *
	 * @param object          $store  The object service.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return PortalReportFacts
	 */
	private function facts(object $store, LoggerInterface $logger): PortalReportFacts {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		return new PortalReportFacts(settingsService: $settings, l10n: $this->createMock(originalClassName: IL10N::class), logger: $logger);
	}//end facts()

	/**
	 * A system run that fails is logged with the report and answers no facts.
	 *
	 * @return void
	 */
	public function testFailingReadIsLoggedAndAnswersNothing(): void {
		$store  = new class {
			/**
			 * Fail.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $operation): mixed {
				throw new RuntimeException('no system user');
			}//end runAsSystem()
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the facts of a report could not be read',
			['report' => 'report-1', 'error' => 'no system user']
		);

		$this->assertSame(expected: [], actual: $this->facts(store: $store, logger: $logger)->forReport(reportId: 'report-1'));
	}//end testFailingReadIsLoggedAndAnswersNothing()

	/**
	 * A report case that names no case type has no declared facts; the case type is never read.
	 *
	 * @return void
	 */
	public function testCaseWithoutCaseTypeAnswersNothing(): void {
		$store  = new class {
			/**
			 * The ids looked up.
			 *
			 * @var array<int, string>
			 */
			public array $found = [];

			/**
			 * Search.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [['id' => 'case-1', 'portalReportRef' => 'report-1', 'caseType' => '  ']];
			}//end searchObjectsBySlug()

			/**
			 * Find.
			 *
			 * @param string $id The id.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id): array {
				$this->found[] = $id;
				return [];
			}//end find()
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame(expected: [], actual: $this->facts(store: $store, logger: $logger)->forReport(reportId: ' report-1 '));
		$this->assertSame(expected: [], actual: $store->found);
	}//end testCaseWithoutCaseTypeAnswersNothing()
}//end class
