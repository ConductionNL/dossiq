<?php

/**
 * WorkflowTemplateLoader coverage tests
 *
 * The case-type transition lookup, a pin given as an expanded reference, a
 * pin that resolves to nothing being remembered, and the search results that
 * are not plain rows: a count, serialisable entities, and things that are
 * neither.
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
 * @spec openspec/specs/workflow-variants/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Workflow\WorkflowDefinitionRepository;
use OCA\Dossiq\Service\Workflow\WorkflowLifecycleGuard;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An object service whose search may answer anything, as OpenRegister's may.
 */
interface LoaderCoverageObjectServiceStub {
	public function searchObjects(array $query): mixed;
}//end interface

/**
 * Coverage tests for WorkflowTemplateLoader.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\WorkflowTemplateLoader::class)]
class WorkflowTemplateLoaderCoverageTest extends TestCase {

	private SettingsService&MockObject $settingsService;
	private WorkflowDefinitionRepository&MockObject $repository;
	private WorkflowLifecycleGuard&MockObject $guard;
	private LoggerInterface&MockObject $logger;
	private LoaderCoverageObjectServiceStub&MockObject $objectService;

	/**
	 * Set up test fixtures: a configured register and a guard that picks the first active row.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->repository      = $this->createMock(originalClassName: WorkflowDefinitionRepository::class);
		$this->guard           = $this->createMock(originalClassName: WorkflowLifecycleGuard::class);
		$this->logger          = $this->createMock(originalClassName: LoggerInterface::class);
		$this->objectService   = $this->createMock(originalClassName: LoaderCoverageObjectServiceStub::class);

		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => '7',
				'workflow_template_schema' => '42',
				default => '',
			}
		);
		$this->settingsService->method('getObjectService')->willReturn($this->objectService);
	}//end setUp()

	/**
	 * The loader under test.
	 *
	 * @return WorkflowTemplateLoader
	 */
	private function loader(): WorkflowTemplateLoader {
		return new WorkflowTemplateLoader(
			settingsService: $this->settingsService,
			repository: $this->repository,
			guard: $this->guard,
			logger: $this->logger,
		);
	}//end loader()

	/**
	 * The guard answers the first active row it is given.
	 *
	 * @return void
	 */
	private function guardPicksFirst(): void {
		$this->guard->method('defaultAmong')->willReturnCallback(
			static fn (array $active, string $caseTypeId): array => $active[0]
		);
	}//end guardPicksFirst()

	/**
	 * A transition is found by id in the case type's default route; an unknown id is null.
	 *
	 * @return void
	 */
	public function testGetTransitionByIdFindsTheTransitionInTheDefaultRoute(): void {
		$this->guardPicksFirst();
		$this->objectService->method('searchObjects')->willReturn([
			['id' => 'wf-1', 'transitions' => '[{"id":"t-a","to":"s-1"},"junk",{"id":"t-b","to":"s-2"}]'],
		]);
		$loader = $this->loader();

		self::assertSame(['id' => 't-b', 'to' => 's-2'], $loader->getTransitionById(caseTypeId: 'ct-1', transitionId: 't-b'));
		self::assertNull($loader->getTransitionById(caseTypeId: 'ct-1', transitionId: 't-missing'));
	}//end testGetTransitionByIdFindsTheTransitionInTheDefaultRoute()

	/**
	 * Transitions that are not a list (undecodable JSON) yield no transition.
	 *
	 * @return void
	 */
	public function testTransitionsThatAreNotAListYieldNothing(): void {
		$this->guardPicksFirst();
		$this->objectService->method('searchObjects')->willReturn([
			['id' => 'wf-1', 'transitions' => 'not json'],
		]);

		self::assertNull($this->loader()->getTransitionById(caseTypeId: 'ct-1', transitionId: 'not json'));
	}//end testTransitionsThatAreNotAListYieldNothing()

	/**
	 * A pin given as an expanded reference is read by its uuid.
	 *
	 * @return void
	 */
	public function testAnExpandedPinIsReadByItsUuid(): void {
		$this->repository->expects($this->once())->method('findById')->with('wf-pinned')
			->willReturn(['id' => 'wf-pinned', 'steps' => '[{"id":"s1"}]']);
		$this->objectService->expects($this->never())->method('searchObjects');

		$template = $this->loader()->getTemplateForCase(case: ['caseType' => 'ct-1', 'workflowTemplate' => ['uuid' => 'wf-pinned']]);

		self::assertSame(['id' => 'wf-pinned', 'steps' => [['id' => 's1']]], $template);
	}//end testAnExpandedPinIsReadByItsUuid()

	/**
	 * A pin that resolves to nothing is read once; every later lookup falls back to the default route.
	 *
	 * @return void
	 */
	public function testAPinThatResolvesToNothingIsReadOnce(): void {
		$this->guardPicksFirst();
		$this->repository->expects($this->once())->method('findById')->with('wf-gone')->willReturn(null);
		$this->objectService->expects($this->once())->method('searchObjects')->willReturn([['id' => 'wf-default']]);
		$this->logger->expects($this->exactly(2))->method('warning');
		$loader = $this->loader();
		$case = ['caseType' => 'ct-1', 'workflowTemplate' => 'wf-gone'];

		self::assertSame(['id' => 'wf-default'], $loader->getTemplateForCase(case: $case));
		self::assertSame(['id' => 'wf-default'], $loader->getTemplateForCase(case: $case));
	}//end testAPinThatResolvesToNothingIsReadOnce()

	/**
	 * A search that answers a count rather than rows finds no template.
	 *
	 * @return void
	 */
	public function testASearchAnsweringACountFindsNoTemplate(): void {
		$this->objectService->method('searchObjects')->willReturn(3);
		$this->guard->expects($this->never())->method('defaultAmong');

		self::assertNull($this->loader()->getActiveTemplate(caseTypeId: 'ct-1'));
	}//end testASearchAnsweringACountFindsNoTemplate()

	/**
	 * Serialisable entities count as rows; things that serialise to no array, or cannot, are dropped.
	 *
	 * @return void
	 */
	public function testSerialisableEntitiesAreRowsAndTheRestIsDropped(): void {
		$entity = new class() implements \JsonSerializable {
			public function jsonSerialize(): mixed {
				return ['id' => 'wf-entity', 'transitions' => '[{"id":"t-1"}]'];
			}
		};
		$scalarEntity = new class() implements \JsonSerializable {
			public function jsonSerialize(): mixed {
				return 'not a row';
			}
		};
		$this->objectService->method('searchObjects')->willReturn([$scalarEntity, new \stdClass(), 'loose', $entity]);
		$this->guard->expects($this->once())->method('defaultAmong')
			->with([['id' => 'wf-entity', 'transitions' => '[{"id":"t-1"}]']], 'ct-1')
			->willReturnCallback(static fn (array $active): array => $active[0]);

		self::assertSame(
			['id' => 'wf-entity', 'transitions' => [['id' => 't-1']]],
			$this->loader()->getActiveTemplate(caseTypeId: 'ct-1')
		);
	}//end testSerialisableEntitiesAreRowsAndTheRestIsDropped()
}//end class
