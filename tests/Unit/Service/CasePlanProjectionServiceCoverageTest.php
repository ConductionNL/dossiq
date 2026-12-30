<?php

/**
 * Projection tests for the case-start entry point and a refused plan write.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retire-cmmn-caseplanstate/spec.md#requirement-req-rcmn-001-case-semantics-are-consumed-from-openregister
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CasePlanProjectionService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\CasePlanProjectionService::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseModelConverter::class)]
#[UsesClass(\OCA\Dossiq\Service\SentryConverter::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseModelSearchHits::class)]
#[UsesClass(\OCA\Dossiq\Service\PlanItemIndex::class)]
#[UsesClass(\OCA\Dossiq\Service\StoredCaseTypeReader::class)]
final class CasePlanProjectionServiceCoverageTest extends TestCase {

	/**
	 * Without an object service, or with no caseType schema configured, the caseType is not found.
	 *
	 * @return void
	 */
	public function testACaseTypeThatCannotBeLookedUpIsNotFound(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('7');
		$settings->expects($this->never())->method('getOpenRegisterClass');

		$projection = new CasePlanProjectionService($settings, $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['projected' => false, 'reason' => 'case_type_not_found'],
			$projection->projectForCase(caseId: 'case-1', caseTypeId: 'ct-1'),
		);
	}//end testACaseTypeThatCannotBeLookedUpIsNotFound()

	/**
	 * The caseType is read unscoped from the configured register and schema, then projected.
	 *
	 * @return void
	 */
	public function testTheCaseTypeIsReadAndThenProjected(): void {
		$objects = new class {
			/**
			 * What find() was asked.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Answer a BPMN caseType.
			 *
			 * @param string            $id            The uuid.
			 * @param ObjectFindOptions $options       Register and schema.
			 * @param bool              $_rbac         Scoped or not.
			 * @param bool              $_multitenancy Scoped or not.
			 *
			 * @return array<string, mixed> The caseType.
			 */
			public function find(string $id, ObjectFindOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['id' => $id, 'register' => $options->register, 'schema' => $options->schema, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];

				return ['id' => $id, 'handlingModel' => 'bpmn'];
			}
		};

		$projection = new CasePlanProjectionService($this->settings(objects: $objects), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['projected' => false, 'reason' => 'case_not_cmmn_managed'],
			$projection->projectForCase(caseId: 'case-1', caseTypeId: 'ct-1'),
		);
		$this->assertSame(
			[['id' => 'ct-1', 'register' => '7', 'schema' => '17', 'rbac' => false, 'multitenancy' => false]],
			$objects->calls,
		);
	}//end testTheCaseTypeIsReadAndThenProjected()

	/**
	 * A caseType lookup that throws is logged and reads as not found.
	 *
	 * @return void
	 */
	public function testAFailedCaseTypeLookupIsLoggedAndNotFound(): void {
		$objects = new class {
			/**
			 * Fail the lookup.
			 *
			 * @param string            $id            The uuid.
			 * @param ObjectFindOptions $options       Register and schema.
			 * @param bool              $_rbac         Scoped or not.
			 * @param bool              $_multitenancy Scoped or not.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function find(string $id, ObjectFindOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('register down');
			}
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'CasePlanProjectionService: caseType lookup failed',
			['caseType' => 'ct-1', 'exception' => 'register down'],
		);

		$projection = new CasePlanProjectionService($this->settings(objects: $objects), $logger);

		$this->assertSame(
			['projected' => false, 'reason' => 'case_type_not_found'],
			$projection->projectForCase(caseId: 'case-1', caseTypeId: 'ct-1'),
		);
	}//end testAFailedCaseTypeLookupIsLoggedAndNotFound()

	/**
	 * A plan OpenRegister refuses is logged and reported with the refusal's message.
	 *
	 * @return void
	 */
	public function testAPlanTheCaseLayerRefusesIsReportedWithItsReason(): void {
		$layer = new class {
			/**
			 * Refuse the plan.
			 *
			 * @param object $write The plan write.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function createPlanAsSystem(object $write): array {
				throw new \RuntimeException('plan_already_exists');
			}
		};
		$model = ['planItems' => [['id' => 'intake', 'type' => 'stage', 'name' => 'Intake']]];
		$objects = new class($model) {
			/**
			 * Hold the model.
			 *
			 * @param array<string, mixed> $model The published caseModel.
			 */
			public function __construct(private readonly array $model) {
			}//end __construct()

			/**
			 * Answer the model for any query.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The model.
			 */
			public function searchObjects(array $query): array {
				unset($query);

				return [$this->model];
			}
		};

		$settings = $this->settings(objects: $objects);
		$settings->method('getOpenRegisterClass')->willReturn($layer);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'CasePlanProjectionService: OpenRegister refused the projected plan',
			['caseId' => 'case-1', 'exception' => 'plan_already_exists'],
		);

		$projection = new CasePlanProjectionService($settings, $logger);

		$this->assertSame(
			['projected' => false, 'reason' => 'plan_already_exists'],
			$projection->projectAtCaseStart(caseId: 'case-1', caseType: ['id' => 'ct-1', 'handlingModel' => 'cmmn']),
		);
	}//end testAPlanTheCaseLayerRefusesIsReportedWithItsReason()

	/**
	 * Settings answering the given object service and a full configuration.
	 *
	 * @param object $objects The stand-in object service.
	 *
	 * @return SettingsService&\PHPUnit\Framework\MockObject\MockObject The settings stub.
	 */
	private function settings(object $objects): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', '7'],
				['case_schema', '', '11'],
				['case_model_schema', '', '13'],
				['case_type_schema', '', '17'],
			]
		);

		return $settings;
	}//end settings()
}//end class
