<?php

/**
 * SupervisionPlanController planned-map tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SupervisionPlanController;
use OCA\Dossiq\Service\Inspection\SupervisionPlanProgress;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use OCA\Dossiq\Service\Inspection\SupervisionScheduleProposal;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The planned map answers an empty map without a plan, and the refusal when the plan cannot be read.
 */
#[CoversClass(\OCA\Dossiq\Controller\SupervisionPlanController::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlannedMapRead::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlannedMap::class)]
#[UsesClass(\OCA\Dossiq\Service\Csv\CsvWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionScheduleProposal::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionClusterRoutes::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanProgress::class)]
class SupervisionPlanControllerCoverageTest extends TestCase {

	/**
	 * The plan reader.
	 *
	 * @var SupervisionPlanReader&MockObject
	 */
	private SupervisionPlanReader $reader;

	/**
	 * The controller asked for November 2026.
	 *
	 * @return SupervisionPlanController
	 */
	private function controller(): SupervisionPlanController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('month', '')->willReturn('2026-11');

		return new SupervisionPlanController(
			request: $request,
			reader: $this->reader,
			progress: new SupervisionPlanProgress(),
			proposal: new SupervisionScheduleProposal(
				progress: new SupervisionPlanProgress(),
				time: $this->createMock(ITimeFactory::class)
			),
			l10n: $this->createMock(IL10N::class),
		);
	}//end controller()

	/**
	 * Build the reader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(SupervisionPlanReader::class);
	}//end setUp()

	/**
	 * A year without a plan answers an empty map of the asked month.
	 *
	 * @return void
	 */
	public function testAYearWithoutAPlanAnswersAnEmptyMap(): void {
		$this->reader->expects($this->once())->method('idForYear')->with(2026)->willReturn(['status' => SupervisionPlanReader::NOT_FOUND]);

		$response = $this->controller()->plannedMap();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 0, actual: $response->getData()['total']);
	}//end testAYearWithoutAPlanAnswersAnEmptyMap()

	/**
	 * Unconfigured schemas answer the refusal with its status.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredPlanIsRefused(): void {
		$this->reader->method('idForYear')->willReturn(['status' => SupervisionPlanReader::UNCONFIGURED]);

		$response = $this->controller()->plannedMap();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The supervision plan schemas are not configured'], actual: $response->getData());
	}//end testAnUnconfiguredPlanIsRefused()
}//end class
