<?php

/**
 * MilestoneService::definitionOnCase() Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Milestone\MilestoneRepository;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\MilestoneService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A milestone definition belongs to a case only when it is on the case's own type.
 */
#[CoversClass(MilestoneService::class)]
class MilestoneServiceDefinitionOnCaseTest extends TestCase {

	/**
	 * The service over a repository answering the given type and definitions.
	 *
	 * @param string|null                       $caseTypeId  The case's type, null when unknown.
	 * @param array<int, array<string, mixed>>  $definitions The type's milestone definitions.
	 *
	 * @return MilestoneService The service.
	 */
	private function service(?string $caseTypeId, array $definitions): MilestoneService {
		$repository = $this->createMock(MilestoneRepository::class);
		$repository->method('findCaseTypeId')->with('case-1')->willReturn($caseTypeId);
		$repository->method('findDefinitions')->willReturnCallback(
			function (string $caseTypeId) use ($definitions): array {
				$this->assertSame('type-1', $caseTypeId);
				return $definitions;
			}
		);

		return new MilestoneService(
			settingsService: $this->createMock(SettingsService::class),
			repository: $repository,
			stalledDetector: $this->createMock(StalledCaseDetector::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * An unknown case (or type) gives no answer.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseGivesNull(): void {
		$this->assertNull($this->service(caseTypeId: null, definitions: [['id' => 'm-1']])->definitionOnCase(caseId: 'case-1', definitionId: 'm-1'));
	}//end testAnUnknownCaseGivesNull()

	/**
	 * A definition matched by id or by uuid is on the case.
	 *
	 * @return void
	 */
	public function testADefinitionOnTheTypeIsFoundByIdOrUuid(): void {
		$service = $this->service(caseTypeId: 'type-1', definitions: [['id' => 'm-1'], ['uuid' => 'm-2'], []]);

		$this->assertTrue($service->definitionOnCase(caseId: 'case-1', definitionId: 'm-1'));
		$this->assertTrue($service->definitionOnCase(caseId: 'case-1', definitionId: 'm-2'));
	}//end testADefinitionOnTheTypeIsFoundByIdOrUuid()

	/**
	 * A definition of another type is not on the case.
	 *
	 * @return void
	 */
	public function testADefinitionOfAnotherTypeIsNot(): void {
		$service = $this->service(caseTypeId: 'type-1', definitions: [['id' => 'm-1'], []]);

		$this->assertFalse($service->definitionOnCase(caseId: 'case-1', definitionId: 'm-9'));
	}//end testADefinitionOfAnotherTypeIsNot()

	/**
	 * An empty id names no definition, even beside a definition with neither id nor uuid.
	 *
	 * @return void
	 */
	public function testAnEmptyIdIsNeverOnTheCase(): void {
		$service = $this->service(caseTypeId: 'type-1', definitions: [['id' => 'm-1'], []]);

		$this->assertFalse($service->definitionOnCase(caseId: 'case-1', definitionId: ''));
	}//end testAnEmptyIdIsNeverOnTheCase()
}//end class
