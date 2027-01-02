<?php

/**
 * Unit test for ZgwResourceOperationsFactory.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\DecidiqDecisionRecords;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The factory hands its rules and decidiq records to the operations it builds.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
class ZgwResourceOperationsFactoryTest extends TestCase {

	/**
	 * The operations check writes against the factory's rules.
	 *
	 * @return void
	 */
	public function testTheOperationsUseTheFactorysRules(): void {
		$rules = $this->createMock(ZgwBusinessRulesService::class);
		$factory = new ZgwResourceOperationsFactory(
			pagination: $this->createMock(ZgwPaginationHelper::class),
			rules: $rules,
			logger: new NullLogger()
		);

		$operations = $factory->operationsFor(zgw: $this->createMock(ZgwService::class), objectService: null);

		$this->assertSame($rules, $operations->rules());
	}//end testTheOperationsUseTheFactorysRules()

	/**
	 * The decidiq records reach the operations; without them a besluit is read locally.
	 *
	 * @return void
	 */
	public function testTheDecidiqRecordsReachTheOperations(): void {
		$records = $this->createMock(DecidiqDecisionRecords::class);
		$records->method('readsBeside')->willReturn(true);
		$with = new ZgwResourceOperationsFactory(
			pagination: $this->createMock(ZgwPaginationHelper::class),
			rules: $this->createMock(ZgwBusinessRulesService::class),
			logger: new NullLogger(),
			besluitRecords: $records
		);
		$without = new ZgwResourceOperationsFactory(
			pagination: $this->createMock(ZgwPaginationHelper::class),
			rules: $this->createMock(ZgwBusinessRulesService::class),
			logger: new NullLogger()
		);
		$zgw = $this->createMock(ZgwService::class);

		$this->assertSame($records, $with->operationsFor(zgw: $zgw, objectService: null)->decidiqBesluiten(mappingConfig: []));
		$this->assertNull($without->operationsFor(zgw: $zgw, objectService: null)->decidiqBesluiten(mappingConfig: []));
	}//end testTheDecidiqRecordsReachTheOperations()
}//end class
