<?php

/**
 * The seam between the transition engine and the workflow a case runs on.
 *
 * 🔴 THE ENGINE ASKED BY CASE TYPE, AND THE CASE TYPE IS NOT THE ANSWER.
 * `getAvailableTransitions()` and `execute()` both resolved through
 * `WorkflowTemplateLoader::getActiveTemplate($caseTypeId)`, which searches for
 * active definitions and takes the first. A case type may now carry several
 * ROUTES with an active definition each, so asking by case type would offer a
 * spoedeisende case the ordinary route's transitions, silently.
 *
 * This test locks the seam itself. The resolution logic is covered by
 * WorkflowTemplateLoaderVariantTest; what is asserted here is that the engine
 * hands over the case and never falls back to asking by case type, because that
 * is the line a later refactor would quietly put back.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\ComposedCaseMoves;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Archival\ArchivalBaseDateResolver;
use OCA\Dossiq\Service\Archival\ArchivalNominationDeriver;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\SideEffectDispatcher;
use OCA\Dossiq\Service\Transitions\StatusChecklist;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Dossiq\Tests\Support\MakesStatusDeclarations;
use OCA\Dossiq\Tests\Support\MakesTransitionDeclarations;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The OpenRegister ObjectService shape CaseStatusStore reads through.
 *
 * `register` and `schema` are `mixed` because the production caller hands them
 * over as the strings app-config stores.
 */
interface RouteSeamObjectServiceStub {
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed;

	public function searchObjects(array $query): array;

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed;
}//end interface

/**
 * The engine resolves the workflow through the case.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\GuardedMove::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\MoveOutcome::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\FreeFormMove::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseStatusPanel::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionStep::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseMoveLedger::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\ArchivalBaseDateResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\ArchivalNominationDeriver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseResultWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseStatusStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionAuthorizer::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\StatusTypeLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionSpecReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\OfferedTransitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueCaseFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseEdgeGuard::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveAftermath::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveNotes::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveStamp::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\EdgeJudgement::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\JsonEncodedStringProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActingUser::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionLabel::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\RowOrigins::class)]
class StatusTransitionServiceRouteSeamTest extends TestCase {

	use \OCA\Dossiq\Tests\Support\MovesThroughFakeOpenRegister;
	use MakesStatusDeclarations;
	use MakesTransitionDeclarations;


	/**
	 * @var WorkflowTemplateLoader&MockObject
	 */
	private WorkflowTemplateLoader $templateLoader;

	/**
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The service under test.
	 *
	 * @var ComposedCaseMoves
	 */
	private ComposedCaseMoves $service;

	/**
	 * @var SideEffectDispatcher&MockObject
	 */
	private SideEffectDispatcher $dispatcher;

	/**
	 * @var StatusChecklist&MockObject
	 */
	private StatusChecklist $statusChecklist;

	/**
	 * @var GuardRegistry&MockObject
	 */
	private GuardRegistry $guardRegistry;

	/**
	 * The group manager the admin gate reads.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * Every payload the store was asked to save, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Wire the engine onto a loader we can watch, and a store that answers with
	 * one case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->templateLoader = $this->createMock(WorkflowTemplateLoader::class);

		// Answers BY ID, not with one row for every read: the free-form path
		// asks the target STATUS which case type it belongs to, and a stub that
		// hands back the case for that question refuses every move.
		$objectService = $this->createMock(RouteSeamObjectServiceStub::class);
		$objectService->method('find')->willReturnCallback(
			static fn (string $id): array => match ($id) {
				'case-1' => [
					'id' => 'case-1',
					'caseType' => 'ct-handhaving',
					'status' => 'st-constatering',
					'workflowTemplate' => 'spoed-1',
				],
				'case-closed' => [
					'id' => 'case-closed',
					'caseType' => 'ct-handhaving',
					'status' => 'st-afgehandeld',
					'endDate' => '2026-12-01',
					'endingAct' => 'finish',
					'archiveNomination' => 'vernietigen',
					'archiveActionDate' => '2031-12-01',
				],
				'st-afgehandeld' => [
					'id' => 'st-afgehandeld',
					'name' => 'Afgehandeld',
					'isFinal' => true,
					'caseType' => 'ct-handhaving',
				],
				'ct-handhaving' => ['id' => 'ct-handhaving'],
				// The status names its case type, which is the link the schema
				// actually declares — see CaseStatusStoreOwnershipTest.
				'st-behandeling' => [
					'id' => 'st-behandeling',
					'name' => 'In behandeling',
					'isFinal' => false,
					'caseType' => 'ct-handhaving',
				],
				default => [],
			}
		);
		$objectService->method('searchObjects')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object): array {
				$this->saved[] = $object;
				return array_merge(['id' => 'saved-1'], $object);
			}
		);

		$this->settingsService->method('getObjectService')->willReturn($objectService);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => '7',
				'case_schema' => '11',
				'status_type_schema' => '12',
				'status_record_schema' => '13',
				'case_type_schema' => '14',
				default => '',
			}
		);

		$this->dispatcher = $this->createMock(SideEffectDispatcher::class);
		$this->guardRegistry = $this->createMock(GuardRegistry::class);
		$this->statusChecklist = $this->createMock(StatusChecklist::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$this->service = $this->fakeOpenRegister()->bindTo(new ComposedCaseMoves(
			templateLoader: $this->templateLoader,
			guardRegistry: $this->guardRegistry,
			authorizer: new TransitionAuthorizer($this->groupManager, $logger),
			specReader: new TransitionSpecReader(),
			userSession: $this->createMock(IUserSession::class),
			logger: $logger,
			processOwnedStatus: $this->createMock(originalClassName: ProcessOwnedStatusRule::class),
			declarations: new CaseDeclarations(
				statuses: $this->undeclaredStatuses(),
				moves: $this->undeclaredTransitions(),
				offered: $this->offeredTransitions(
					guards: $this->guardRegistry,
					reader: new TransitionSpecReader(),
					statuses: $this->undeclaredStatuses(),
				),
				checklist: $this->statusChecklist,
				store: new CaseStatusStore($this->settingsService, new StatusTypeLookup($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService))), $logger),
			),
			ledger: new CaseMoveLedger(
				store: new CaseStatusStore($this->settingsService, new StatusTypeLookup($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService))), $logger),
				resultWriter: new CaseResultWriter($this->settingsService, new CaseTypeResolver(new CaseTypeStore($this->settingsService)), new ArchivalNominationDeriver($this->settingsService, new ArchivalBaseDateResolver($this->settingsService), $logger)),
				dispatcher: $this->dispatcher,
				logger: $logger,
			),
			openRegister: new OpenRegisterMoveHandoff(moves: $this->fakeOpenRegister(), notes: $this->fakeOpenRegister()->notes),
		));
	}//end setUp()

	/**
	 * 🔴 Listing a case's transitions hands the loader the CASE.
	 *
	 * @return void
	 */
	public function testAvailableTransitionsResolveThroughTheCase(): void {
		$this->templateLoader->expects($this->once())
			->method('getTemplateForCase')
			->with(
				$this->callback(
					static fn (array $case): bool => ($case['workflowTemplate'] ?? '') === 'spoed-1'
				)
			)
			->willReturn(['id' => 'spoed-1', 'transitions' => []]);

		$this->templateLoader->expects($this->never())->method('getActiveTemplate');

		$result = $this->service->getAvailableTransitions(caseId: 'case-1', userId: 'alice');

		self::assertSame([], $result['transitions']);
	}//end testAvailableTransitionsResolveThroughTheCase()

	/**
	 * 🔴 Executing a transition looks it up inside the case's own workflow.
	 *
	 * @return void
	 */
	public function testExecuteResolvesTheTransitionThroughTheCase(): void {
		$this->templateLoader->expects($this->once())
			->method('getTransitionForCase')
			->with(
				$this->callback(
					static fn (array $case): bool => ($case['workflowTemplate'] ?? '') === 'spoed-1'
				),
				'spoed-t1'
			)
			->willReturn(null);

		$this->templateLoader->expects($this->never())->method('getTransitionById');

		$this->expectExceptionMessage('transition_not_found');

		$this->service->execute(caseId: 'case-1', transitionId: 'spoed-t1', comment: null, userId: 'alice');
	}//end testExecuteResolvesTheTransitionThroughTheCase()

	/**
	 * A guarded move dispatches the target status's checklist FIRST.
	 *
	 * The order is the assertion, not decoration: the transition's own actions
	 * may read the tasks the phase asks for, and a notify that runs before the
	 * tasks exist reports an empty list.
	 *
	 * @return void
	 */
	public function testExecuteDispatchesTheChecklistBeforeTheTransitionsOwnActions(): void {
		$this->templateLoader->method('getTransitionForCase')->willReturn(
			[
				'id' => 'spoed-t1',
				'label' => 'Start behandeling',
				'fromStatus' => 'st-constatering',
				'toStatus' => 'st-behandeling',
				'guards' => [],
				'automaticActions' => [['type' => 'notify', 'message' => 'moved']],
			]
		);

		$this->statusChecklist->expects($this->once())
			->method('actionsFor')
			->with('st-behandeling', $this->callback(static fn (array $case): bool => ($case['id'] ?? '') === 'case-1'))
			->willReturn(
				[['type' => 'createTask', 'title' => 'Assemble the case file', 'workflowStepId' => 'st-behandeling']]
			);

		$dispatched = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			function (array $actions) use (&$dispatched): array {
				$dispatched = $actions;
				return [];
			}
		);

		$this->service->execute(caseId: 'case-1', transitionId: 'spoed-t1', comment: null, userId: 'alice');

		self::assertSame(
			['createTask', 'notify'],
			array_map(static fn (array $action): string => (string)$action['type'], $dispatched)
		);
		self::assertSame('Assemble the case file', $dispatched[0]['title']);
		self::assertSame('st-behandeling', $dispatched[0]['workflowStepId']);
	}//end testExecuteDispatchesTheChecklistBeforeTheTransitionsOwnActions()

	/**
	 * An admin's free-form move brings the checklist too.
	 *
	 * This path dispatched NOTHING before: it has no transition to read actions
	 * off. The work belongs to the phase, so a case an admin drops into a
	 * status arrives with the same tasks as one that walked in.
	 *
	 * @return void
	 */
	public function testFreeFormDispatchesTheChecklistOfTheStatusItMovesTo(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);

		$this->statusChecklist->expects($this->once())
			->method('actionsFor')
			->with('st-behandeling', $this->callback(static fn (array $case): bool => ($case['id'] ?? '') === 'case-1'))
			->willReturn(
				[['type' => 'createTask', 'title' => 'Assemble the case file', 'workflowStepId' => 'st-behandeling']]
			);

		$dispatched = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			function (array $actions) use (&$dispatched): array {
				$dispatched = $actions;
				return [['type' => 'createTask', 'succeeded' => true]];
			}
		);

		$result = $this->service->executeFreeForm(
			caseId: 'case-1',
			toStatusId: 'st-behandeling',
			comment: null,
			userId: 'alice',
		);

		self::assertCount(1, $dispatched);
		self::assertSame('createTask', $dispatched[0]['type']);
		self::assertSame([['type' => 'createTask', 'succeeded' => true]], $result['dispatchedActions']);
	}//end testFreeFormDispatchesTheChecklistOfTheStatusItMovesTo()

	/**
	 * Every transition is checked against the status checklist, declared or not.
	 *
	 * A guard a template has to remember is a guard the next case type forgets,
	 * and a required item that holds only one road out of a phase holds
	 * nothing at all. The transition below declares no guards whatsoever.
	 *
	 * @return void
	 */
	public function testEveryTransitionIsCheckedAgainstTheStatusChecklist(): void {
		$this->templateLoader->method('getTemplateForCase')->willReturn(
			[
				'id' => 'spoed-1',
				'transitions' => [
					[
						'id' => 'spoed-t1',
						'label' => 'Start behandeling',
						'fromStatus' => 'st-constatering',
						'toStatus' => 'st-behandeling',
					],
				],
			]
		);

		$seen = [];
		$this->guardRegistry->method('evaluateAll')->willReturnCallback(
			function (array $guards) use (&$seen): array {
				$seen = $guards;
				return [];
			}
		);

		$this->service->getAvailableTransitions(caseId: 'case-1', userId: 'alice');

		self::assertSame(
			['statusChecklist', 'statusCapacity'],
			array_map(static fn (array $guard): string => (string)$guard['type'], $seen)
		);

		// The capacity guard carries the TARGET, which is the one thing it
		// cannot read off the case: the case still holds the status it is
		// leaving. A guard entry appended without it passes everything,
		// silently, which is the same green as a status that had room.
		self::assertSame('st-behandeling', $seen[1]['toStatus']);
	}//end testEveryTransitionIsCheckedAgainstTheStatusChecklist()
	/**
	 * 🔴 A free-form move into a final status closes the case.
	 *
	 * The move off the edges runs no move stamp of its own, so before this
	 * the case sat in its final status with no end date: reports and the act
	 * menu still read it as open.
	 *
	 * @return void
	 */
	public function testFreeFormIntoAFinalStatusSettlesTheEndDate(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->dispatcher->method('dispatch')->willReturn([]);

		$this->service->executeFreeForm(caseId: 'case-1', toStatusId: 'st-afgehandeld', comment: null, userId: 'alice');

		$case = $this->savedCase(id: 'case-1');
		self::assertSame(date('Y-m-d'), $case['endDate']);
	}//end testFreeFormIntoAFinalStatusSettlesTheEndDate()

	/**
	 * 🔴 A free-form move out of a final status withdraws the ending.
	 *
	 * Before this the case was open again while it kept its end date, its
	 * ending act and its archival claim: an archivist was handed a due date
	 * for a case still being worked.
	 *
	 * @return void
	 */
	public function testFreeFormOutOfAFinalStatusWithdrawsTheEnding(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->dispatcher->method('dispatch')->willReturn([]);

		$this->service->executeFreeForm(caseId: 'case-closed', toStatusId: 'st-behandeling', comment: null, userId: 'alice');

		$case = $this->savedCase(id: 'case-closed');
		self::assertSame('', $case['endDate']);
		self::assertNull($case['endingAct']);
		self::assertNull($case['archiveNomination']);
		self::assertNull($case['archiveActionDate']);
	}//end testFreeFormOutOfAFinalStatusWithdrawsTheEnding()

	/**
	 * 🔴 A free-form close OpenRegister refuses leaves the case as it was.
	 *
	 * The ending is saved before OpenRegister moves the status. When the
	 * case type's lifecycle refused the move (409 lifecycle-off-edge-refused),
	 * the case kept its end date on a status that never moved: reports read
	 * an open case as closed.
	 *
	 * @return void
	 */
	public function testARefusedFreeFormCloseIsPutBack(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->dispatcher->method('dispatch')->willReturn([]);
		$this->fakeOpenRegister()->refusesOffEdgeMoves = new RuntimeException('lifecycle-off-edge-refused');

		try {
			$this->service->executeFreeForm(caseId: 'case-1', toStatusId: 'st-afgehandeld', comment: null, userId: 'alice');
			self::fail('The refusal must reach the caller');
		} catch (RuntimeException $e) {
			self::assertSame('lifecycle-off-edge-refused', $e->getMessage());
		}

		$cases = array_values(array_filter($this->saved, static fn (array $object): bool => ($object['id'] ?? '') === 'case-1'));
		self::assertCount(2, $cases, 'The ending is saved, then put back');
		self::assertSame(date('Y-m-d'), $cases[0]['endDate']);
		self::assertArrayNotHasKey('endDate', $cases[1]);
		self::assertSame('st-constatering', $cases[1]['status']);
	}//end testARefusedFreeFormCloseIsPutBack()

	/**
	 * A free-form move between open statuses leaves the ending fields alone.
	 *
	 * @return void
	 */
	public function testFreeFormBetweenOpenStatusesWritesNoEnding(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->dispatcher->method('dispatch')->willReturn([]);

		$this->service->executeFreeForm(caseId: 'case-1', toStatusId: 'st-behandeling', comment: null, userId: 'alice');

		self::assertArrayNotHasKey('endDate', $this->savedCase(id: 'case-1'));
	}//end testFreeFormBetweenOpenStatusesWritesNoEnding()

	/**
	 * 🔴 A free-form move OpenRegister announces is recorded once, as free-form.
	 *
	 * A move off the edges that follows a declared transition is announced as
	 * that transition and the listener records it; the free-form move recorded
	 * it again, so the history held the move twice.
	 *
	 * @return void
	 */
	public function testAnAnnouncedFreeFormMoveIsRecordedOnce(): void {
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->dispatcher->method('dispatch')->willReturn([]);
		$this->fakeOpenRegister()->announcesOffEdgeMoves = true;

		$result = $this->service->executeFreeForm(caseId: 'case-1', toStatusId: 'st-behandeling', comment: 'Bij de hand', userId: 'alice');

		// A record is created once (no id) and written back with its actions (with its id).
		$records = array_values(array_filter($this->saved, static fn (array $object): bool => array_key_exists('transitionLabel', $object) && array_key_exists('id', $object) === false));
		self::assertCount(1, $records);
		self::assertSame('Free-form transition', $records[0]['transitionLabel']);
		self::assertSame('Bij de hand', $records[0]['description']);
		self::assertSame('ok', $result['status']);
	}//end testAnAnnouncedFreeFormMoveIsRecordedOnce()

	/**
	 * The first case payload saved for a case id.
	 *
	 * @param string $id The case id
	 *
	 * @return array<string, mixed>
	 */
	private function savedCase(string $id): array {
		foreach ($this->saved as $object) {
			if (($object['id'] ?? '') === $id) {
				return $object;
			}
		}

		self::fail('No case '.$id.' was saved');
	}//end savedCase()
}//end class
