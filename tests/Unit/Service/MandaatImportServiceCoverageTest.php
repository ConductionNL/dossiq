<?php

/**
 * MandaatImportService refusal tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Mandaat\MandaatCsvParser;
use OCA\Dossiq\Service\Mandaat\MandaatRepository;
use OCA\Dossiq\Service\MandaatImportService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A row without a role name and a decision the register cannot read are refused by name.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\MandaatImportService::class)]
#[UsesClass(\OCA\Dossiq\Service\MandateApproval::class)]
class MandaatImportServiceCoverageTest extends TestCase {

	/**
	 * A row without rolNaam is refused with its row number, before anything is saved.
	 *
	 * @return void
	 */
	public function testARowWithoutARoleNameIsRefused(): void {
		$parser = $this->createMock(originalClassName: MandaatCsvParser::class);
		$parser->method('parse')->willReturn([['rolNaam' => 'Consulent'], ['rolNaam' => '']]);
		$repository = $this->createMock(originalClassName: MandaatRepository::class);
		$repository->method('loadRoleIndex')->willReturn(['Consulent' => 'rol-consulent']);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Row 2 missing rolNaam');

		(new MandaatImportService(repository: $repository, csvParser: $parser))
			->importFromCsv(decisionNumber: 'B-1', decisionName: 'Test', decideskUuid: 'd-1', csvContents: 'csv');
	}//end testARowWithoutARoleNameIsRefused()

	/**
	 * A decision the register throws on reads as not found.
	 *
	 * @return void
	 */
	public function testAnUnreadableDecisionIsNotFound(): void {
		$objects = new class {
			/**
			 * Refuse every read.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return object
			 */
			public function find(mixed ...$query): object {
				throw new RuntimeException('register down');
			}
		};
		$repository = $this->createMock(originalClassName: MandaatRepository::class);
		$repository->method('resolveApprovalContext')->willReturn(
			['objectService' => $objects, 'register' => 'dossiq', 'bSchema' => 'mandateDecision', 'mSchema' => 'mandate']
		);
		$repository->expects($this->never())->method('activateMandatenForBesluit');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Besluit not found: dec-9');

		(new MandaatImportService(repository: $repository, csvParser: $this->createMock(originalClassName: MandaatCsvParser::class)))
			->approveImport(decisionId: 'dec-9');
	}//end testAnUnreadableDecisionIsNotFound()
}//end class
