<?php

/**
 * WorkflowDefinitionService read and guard-path unit tests
 *
 * The read entrypoints (a definition by id, the definition pinned to a case or
 * its case type's active one, every version of a case type) and the early
 * refusals of deprecate, clone and createDraft.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Workflow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/workflow-definition-model/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Workflow;

use OCA\Dossiq\Service\Workflow\TransitionAuthorizationStamper;
use OCA\Dossiq\Service\Workflow\WorkflowDefinitionRepository;
use OCA\Dossiq\Service\Workflow\WorkflowJsonProperty;
use OCA\Dossiq\Service\Workflow\WorkflowLifecycleGuard;
use OCA\Dossiq\Service\WorkflowDefinitionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Reads and early refusals of WorkflowDefinitionService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\WorkflowDefinitionService::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\DefinitionLifecycleRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\WorkflowJsonProperty::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\PublishCandidate::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\DefaultRoute::class)]
class WorkflowDefinitionServiceReadsTest extends TestCase {

	/**
	 * The repository mock.
	 *
	 * @var WorkflowDefinitionRepository&MockObject
	 */
	private WorkflowDefinitionRepository $repository;

	/**
	 * The guard mock.
	 *
	 * @var WorkflowLifecycleGuard&MockObject
	 */
	private WorkflowLifecycleGuard $guard;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var WorkflowDefinitionService
	 */
	private WorkflowDefinitionService $service;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = $this->createMock(WorkflowDefinitionRepository::class);
		$this->guard = $this->createMock(WorkflowLifecycleGuard::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new WorkflowDefinitionService(
			repository: $this->repository,
			guard: $this->guard,
			stamper: $this->createMock(TransitionAuthorizationStamper::class),
			json: new WorkflowJsonProperty(),
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A definition by id and every version of a case type come straight from the repository.
	 *
	 * @return void
	 */
	public function testDefinitionAndVersionsAreTheRepositorysRows(): void {
		$this->repository->expects($this->once())->method('findById')->with('def-1')->willReturn(['id' => 'def-1']);
		$this->repository->expects($this->once())->method('listVersionsForCaseType')->with('ct-1')
			->willReturn([['id' => 'def-2'], ['id' => 'def-1']]);

		self::assertSame(['id' => 'def-1'], $this->service->getDefinition('def-1'));
		self::assertSame([['id' => 'def-2'], ['id' => 'def-1']], $this->service->listVersions('ct-1'));
	}//end testDefinitionAndVersionsAreTheRepositorysRows()

	/**
	 * Without a case type there are no active definitions, and the repository is not asked.
	 *
	 * @return void
	 */
	public function testNoCaseTypeHasNoActiveDefinitions(): void {
		$this->repository->expects($this->never())->method('listVersionsForCaseType');

		self::assertSame([], $this->service->listActiveDefinitionsFor(''));
	}//end testNoCaseTypeHasNoActiveDefinitions()

	/**
	 * An unknown case has no definition.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseHasNoDefinition(): void {
		$this->repository->method('findCase')->with('case-x')->willReturn(null);
		$this->repository->expects($this->never())->method('findById');

		self::assertNull($this->service->getDefinitionForCase('case-x'));
	}//end testAnUnknownCaseHasNoDefinition()

	/**
	 * A case pinned to a template answers that template, whatever its case type.
	 *
	 * @return void
	 */
	public function testAPinnedTemplateWins(): void {
		$this->repository->method('findCase')->willReturn(['workflowTemplate' => 'def-7', 'caseType' => 'ct-1']);
		$this->repository->expects($this->once())->method('findById')->with('def-7')->willReturn(['id' => 'def-7']);
		$this->repository->expects($this->never())->method('listVersionsForCaseType');

		self::assertSame(['id' => 'def-7'], $this->service->getDefinitionForCase('case-1'));
	}//end testAPinnedTemplateWins()

	/**
	 * A case without a pin and without a case type has no definition.
	 *
	 * @return void
	 */
	public function testAnUnpinnedCaseWithoutCaseTypeHasNone(): void {
		$this->repository->method('findCase')->willReturn(['workflowTemplate' => '', 'caseType' => '']);
		$this->repository->expects($this->never())->method('findById');
		$this->repository->expects($this->never())->method('listVersionsForCaseType');

		self::assertNull($this->service->getDefinitionForCase('case-1'));
	}//end testAnUnpinnedCaseWithoutCaseTypeHasNone()

	/**
	 * An unpinned case falls back to its case type's active definition.
	 *
	 * @return void
	 */
	public function testAnUnpinnedCaseFallsBackToItsCaseType(): void {
		$this->repository->method('findCase')->willReturn(['caseType' => 'ct-1']);
		$this->repository->expects($this->atLeastOnce())->method('listVersionsForCaseType')->with('ct-1')->willReturn([]);

		self::assertNull($this->service->getDefinitionForCase('case-1'));
	}//end testAnUnpinnedCaseFallsBackToItsCaseType()

	/**
	 * Deprecate and clone of an unknown definition answer null and write nothing.
	 *
	 * @return void
	 */
	public function testDeprecateAndCloneOfAnUnknownDefinition(): void {
		$this->repository->method('findById')->willReturn(null);
		$this->guard->expects($this->never())->method('isDeprecatable');
		$this->repository->expects($this->never())->method('save');
		$this->repository->expects($this->never())->method('nextVersionFor');

		self::assertNull($this->service->deprecate('def-x'));
		self::assertNull($this->service->cloneDefinition('def-x'));
	}//end testDeprecateAndCloneOfAnUnknownDefinition()

	/**
	 * A draft needs a case type and a title; without either it is refused with a warning.
	 *
	 * @return void
	 */
	public function testCreateDraftNeedsCaseTypeAndTitle(): void {
		$this->repository->expects($this->never())->method('save');
		$this->logger->expects($this->exactly(3))->method('warning')
			->with('Dossiq: createDraft() — missing caseType or title', ['app' => 'dossiq']);

		self::assertNull($this->service->createDraft(['title' => 'Vergunning']));
		self::assertNull($this->service->createDraft(['caseType' => 'ct-1']));
		self::assertNull($this->service->createDraft(['caseType' => 'ct-1', 'title' => '']));
	}//end testCreateDraftNeedsCaseTypeAndTitle()

	/**
	 * A new draft takes the next version of its case type and starts as an inactive draft.
	 *
	 * @return void
	 */
	public function testANewDraftTakesTheNextVersionAndIsNeitherActiveNorPublished(): void {
		$this->repository->expects($this->once())->method('nextVersionFor')->with('ct-1')->willReturn(4);
		$this->repository->expects($this->once())->method('save')
			->willReturnCallback(static fn (array $payload): array => $payload + ['id' => 'wf-new']);

		$draft = $this->service->createDraft(
			['caseType' => 'ct-1', 'title' => 'Vergunning', 'steps' => [['id' => 's1']], 'transitions' => []]
		);

		self::assertSame('wf-new', $draft['id']);
		self::assertSame(4, $draft['version']);
		self::assertTrue($draft['isDraft']);
		self::assertFalse($draft['isActive']);
		self::assertSame(WorkflowLifecycleGuard::STATUS_DRAFT, $draft['lifecycleStatus']);
		self::assertSame('ct-1', $draft['caseType']);
		self::assertStringContainsString('s1', (string)$draft['steps']);
	}//end testANewDraftTakesTheNextVersionAndIsNeitherActiveNorPublished()

	/**
	 * The active definition of a case type is its published, active version, not a draft or a retired one.
	 *
	 * @return void
	 */
	public function testTheActiveDefinitionIsThePublishedActiveVersion(): void {
		$rows = [
			['id' => 'v3-draft', 'version' => 3, 'isActive' => false, 'lifecycleStatus' => 'draft'],
			['id' => 'v2', 'version' => 2, 'isActive' => true, 'lifecycleStatus' => 'published'],
			['id' => 'v1', 'version' => 1, 'isActive' => false, 'lifecycleStatus' => 'published'],
		];
		$this->repository->method('listVersionsForCaseType')->with('ct-1')->willReturn($rows);
		$this->guard->method('statusOf')->willReturnCallback(
			static fn (array $row): string => (string)$row['lifecycleStatus']
		);
		$this->guard->method('defaultAmong')->willReturnCallback(
			static fn (array $active): array => $active[0]
		);

		self::assertSame('v2', $this->service->getActiveDefinitionFor('ct-1')['id']);
		self::assertSame([['id' => 'v2', 'version' => 2, 'isActive' => true, 'lifecycleStatus' => 'published']], $this->service->listActiveDefinitionsFor('ct-1'));
	}//end testTheActiveDefinitionIsThePublishedActiveVersion()
}//end class
