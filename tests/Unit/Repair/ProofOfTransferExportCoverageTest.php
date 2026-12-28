<?php

/**
 * ProofOfTransferExport unreadable-proofs test.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\ProofOfTransferExport;
use OCA\Dossiq\Tests\Unit\Service\SubstitutionObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Proof records that cannot be read.
 */
#[CoversClass(\OCA\Dossiq\Repair\ProofOfTransferExport::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ProofOfTransferExportCoverageTest extends TestCase {

	/**
	 * Unreadable proofs export nothing, write nothing and are logged.
	 *
	 * @return void
	 */
	public function testUnreadableProofsExportNothing(): void {
		$objects = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException('index down'));
		$objects->expects($this->never())->method('saveObject');
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['archief_bewijs_schema' => 'archiveProof', 'case_document_schema' => 'caseDocument'][$key] ?? ''
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Archival migration: could not read proof records', ['error' => 'index down']);

		$export = new ProofOfTransferExport(settings: $settings, logger: $logger);

		$this->assertSame(expected: 0, actual: $export->export(register: 'dossiq'));
	}//end testUnreadableProofsExportNothing()
}//end class
