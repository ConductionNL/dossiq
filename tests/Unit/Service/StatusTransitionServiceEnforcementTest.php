<?php

/**
 * What a caller gets for free by going through the engine.
 *
 * `StatusTransitionGroupAuthTest` proves the gate itself answers correctly.
 * It does not prove anyone asks it. That is the gap this file covers, and it
 * is not a hypothetical one: the workflow board moved a case by writing
 * `case.status` through `saveObject('case', ...)`, which reaches neither the
 * gate nor the dispatcher, so a card dragged across the board was moved by a
 * user the transition did not authorise and sent none of the emails and
 * notifications the transition configures. A gate that is never called is a
 * gate that is not there (OWASP A01:2021), and an action that never fires
 * leaves the case in a state the workflow says should have produced one.
 *
 * So this file exercises `execute()` end to end with a REAL
 * `TransitionAuthorizer` and a REAL `TransitionSpecReader` behind it, and asks
 * both questions of the one call:
 *
 *   - a user outside the transition's `authorization` list is refused, and the
 *     case is never saved;
 *   - a user inside it succeeds, and the transition's configured actions are
 *     dispatched with the case and the transition's context.
 *
 * WHICH IDENTITY THIS RUNS AS. Deliberately an explicit, ordinary uid, never
 * the session default. `IUserSession` is mocked to return no user at all, so
 * an accidental fallback to the session would produce the anonymous uid `''`
 * — and `''` is refused by the gate for its own unrelated reason (an
 * anonymous caller can never satisfy a group), which would make the denial
 * assertion pass while proving nothing about roles. The uid is therefore
 * passed explicitly on every call, and the permitted case asserts a real
 * member getting through, which `''` never could.
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Tests\Support\ComposedCaseMoves;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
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
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The role check and the side effects, asked of one execute() call.
 *
 * `TransitionSpecReader` is a real collaborator here rather than a mock, so
 * `beStrictAboutCoverageMetadata` counts its execution and the test reports
 * RISKY without this line. `@uses`, not `@covers`: it is not the subject.
 *
 * @spec openspec/specs/status-transition-engine/spec.md#requirement-transition-execution
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\GuardedMove::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\MoveOutcome::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionStep::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseMoveLedger::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\TransitionAuthorizer::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionSpecReader::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\OfferedTransitions::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseEdgeGuard::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\EdgeJudgement::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActingUser::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseStatusPanel::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\FreeFormMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionLabel::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveAftermath::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveNotes::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\CaseMoveStamp::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\GuardFailedException::class)]
class StatusTransitionServiceEnforcementTest extends TestCase {

	use \OCA\Dossiq\Tests\Support\MovesThroughFakeOpenRegister;
	use MakesStatusDeclarations;
	use MakesTransitionDeclarations;


	/**
	 * The NC group the seeded transition is gated on.
	 */
	private const GATED_GROUP = 'behandelaars';

	/**
	 * A member of that group.
	 */
	private const MEMBER = 'sanne';

	/**
	 * A signed-in user who is not a member, and not an admin.
	 */
	private const OUTSIDER = 'joris';

	/**
	 * The store the engine reads and writes through.
	 *
	 * @var CaseStatusStore&MockObject
	 */
	private CaseStatusStore $store;

	/**
	 * The collaborator that runs a transition's configured actions.
	 *
	 * @var SideEffectDispatcher&MockObject
	 */
	private SideEffectDispatcher $dispatcher;

	/**
	 * The service under test.
	 *
	 * @var ComposedCaseMoves
	 */
	private ComposedCaseMoves $service;

	/**
	 * What the guard registry reports for the transition's guards.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $guardResults = [];

	/**
	 * The guards frozen onto the seeded transition.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $transitionGuards = [];

	/**
	 * The fake OpenRegister the service moves through.
	 *
	 * @var \OCA\Dossiq\Tests\Support\FakeOpenRegisterMoves
	 */
	private $openRegister;

	/**
	 * Wire the engine onto a case with one gated, action-carrying transition.
	 *
	 * The transition moves between two NON-FINAL statuses on purpose: that is
	 * the only kind of move the workflow board can make, since the board draws
	 * a column per non-final status type.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->openRegister = $this->fakeOpenRegister();
		$this->store = $this->createMock(CaseStatusStore::class);
		$this->dispatcher = $this->createMock(SideEffectDispatcher::class);

		$case = [
			'id' => 'case-1',
			'caseType' => 'ct-1',
			'status' => 'st-received',
			'@self' => ['version' => 3],
		];
		$this->store->method('loadCase')->willReturn($case);
		$this->store->method('lookupStatusName')->willReturn('In behandeling');
		$this->store->method('writeStatusRecord')->willReturn(['id' => 'rec-1']);
		$this->store->method('updateStatusRecord')->willReturnArgument(0);
		$this->store->method('saveCase')->willReturnArgument(0);

		$templateLoader = $this->createMock(WorkflowTemplateLoader::class);
		$templateLoader->method('getTransitionForCase')->willReturn(
			[
				'id' => 't1',
				'label' => 'Start behandeling',
				'fromStatus' => 'st-received',
				'toStatus' => 'st-progress',
				'guards' => $this->transitionGuards,
				// Frozen onto the transition at publish time by
				// WorkflowDefinitionService, from roleType.ncGroupId.
				'authorization' => [self::GATED_GROUP],
				'automaticActions' => [
					['type' => 'sendEmail', 'template' => 'in-behandeling'],
					['type' => 'notify', 'target' => 'requester'],
				],
			]
		);

		$guardRegistry = $this->createMock(GuardRegistry::class);
		$guardRegistry->method('evaluateAll')->willReturnCallback(
			fn (): array => $this->guardResults
		);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => (
				$uid === self::MEMBER && $gid === self::GATED_GROUP
			)
		);

		$resultWriter = $this->createMock(CaseResultWriter::class);
		$resultWriter->method('isFinalStatus')->willReturn(false);

		$checklist = $this->createMock(StatusChecklist::class);
		$checklist->method('actionsFor')->willReturn([]);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$this->service = $this->fakeOpenRegister()->bindTo(new ComposedCaseMoves(
			templateLoader: $templateLoader,
			guardRegistry: $guardRegistry,
			// The REAL gate, over a mocked membership lookup. A mocked
			// authorizer answering `true` is the shape that let the board's
			// bypass go unnoticed for as long as it did.
			authorizer: new TransitionAuthorizer(
				$groupManager,
				$this->createMock(LoggerInterface::class),
			),
			specReader: new TransitionSpecReader(),
			userSession: $userSession,
			logger: $this->createMock(LoggerInterface::class),
			processOwnedStatus: $this->createMock(ProcessOwnedStatusRule::class),
			declarations: new CaseDeclarations(
				statuses: $this->undeclaredStatuses(),
				moves: $this->undeclaredTransitions(),
				offered: $this->offeredTransitions(
					guards: $guardRegistry,
					reader: new TransitionSpecReader(),
					statuses: $this->undeclaredStatuses(),
				),
				checklist: $checklist,
				store: $this->store,
			),
			ledger: new CaseMoveLedger(
				store: $this->store,
				resultWriter: $resultWriter,
				dispatcher: $this->dispatcher,
				logger: $this->createMock(LoggerInterface::class),
			),
			openRegister: new OpenRegisterMoveHandoff(moves: $this->fakeOpenRegister(), notes: $this->fakeOpenRegister()->notes),
		));
	}//end setUp()

	/**
	 * A signed-in user outside the transition's group cannot move the case.
	 *
	 * The assertion that carries the requirement is `saveCase` never being
	 * reached: a refusal that still wrote the status would be a refusal in
	 * name only.
	 *
	 * @return void
	 */
	public function testOutsiderIsRefusedAndTheCaseIsNotSaved(): void {
		$this->store->expects($this->never())->method('saveCase');
		$this->dispatcher->expects($this->never())->method('dispatch');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('transition_unauthorized');

		$this->service->execute(
			caseId: 'case-1',
			transitionId: 't1',
			comment: null,
			userId: self::OUTSIDER,
		);
	}//end testOutsiderIsRefusedAndTheCaseIsNotSaved()

	/**
	 * A member moves the case, and the transition's actions run.
	 *
	 * Both halves matter. A move that skipped its actions would leave the case
	 * in a status the workflow says sends an email and a notification, with
	 * neither sent and nothing recording that they were not.
	 *
	 * @return void
	 */
	public function testMemberMovesTheCaseAndItsActionsAreDispatched(): void {
		$this->dispatcher->expects($this->once())
			->method('dispatch')
			->with(
				$this->equalTo(
					[
						['type' => 'sendEmail', 'template' => 'in-behandeling'],
						['type' => 'notify', 'target' => 'requester'],
					]
				),
				$this->anything(),
				$this->callback(
					static fn (array $context): bool => (
						($context['fromStatus'] ?? null) === 'st-received'
						&& ($context['toStatus'] ?? null) === 'st-progress'
						&& ($context['userId'] ?? null) === self::MEMBER
					)
				),
			)
			->willReturn(
				[
					['type' => 'sendEmail', 'status' => 'ok'],
					['type' => 'notify', 'status' => 'ok'],
				]
			);

		$this->store->expects($this->once())
			->method('saveCase')
			->with($this->callback(
				static fn (array $case): bool => ($case['status'] ?? null) === 'st-progress'
			))
			->willReturnArgument(0);

		$result = $this->service->execute(
			caseId: 'case-1',
			transitionId: 't1',
			comment: null,
			userId: self::MEMBER,
		);

		$this->assertSame('ok', $result['status']);
		$this->assertCount(2, $result['dispatchedActions']);
	}//end testMemberMovesTheCaseAndItsActionsAreDispatched()

	/**
	 * A listed edge moves the case, and one status record names the handler and the edge.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 *
	 * @return void
	 */
	public function testAListedEdgeWritesOneRecordNamingTheHandlerAndTheEdge(): void {
		$moves = [];
		$this->store->expects($this->once())
			->method('writeStatusRecord')
			->willReturnCallback(
				function (array $move) use (&$moves): array {
					$moves[] = $move;
					return ['id' => 'rec-1'];
				}
			);

		$result = $this->service->execute(caseId: 'case-1', transitionId: 't1', comment: null, userId: self::MEMBER);

		$this->assertSame('ok', $result['status']);
		$this->assertCount(1, $moves);
		$this->assertSame(self::MEMBER, $moves[0]['actor'], 'the record names the handler');
		$this->assertSame('st-received', $moves[0]['fromStatus'], 'the record names where the edge starts');
		$this->assertSame('st-progress', $moves[0]['toStatus'], 'the record names where the edge ends');
	}//end testAListedEdgeWritesOneRecordNamingTheHandlerAndTheEdge()

	/**
	 * A required checklist item still open refuses the move on the server too.
	 *
	 * Withholding the stage in the browser is a courtesy; the rule is that a
	 * transition posted straight to the API is refused with the failed
	 * `statusChecklist` guard, and the case never leaves its status: no save,
	 * no move handed to OpenRegister, no action dispatched.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md#scenario-the-guard-fails-server-side-too
	 *
	 * @return void
	 */
	public function testAnOpenRequiredChecklistItemRefusesThePostedTransition(): void {
		$this->transitionGuards = [['type' => 'statusChecklist']];
		$this->guardResults = [
			[
				'type' => 'statusChecklist',
				'passed' => false,
				'failureMessage' => 'Finish the required tasks first.',
			],
		];
		$this->setUp();

		$this->store->expects($this->never())->method('saveCase');
		$this->dispatcher->expects($this->never())->method('dispatch');

		try {
			$this->service->execute(
				caseId: 'case-1',
				transitionId: 't1',
				comment: null,
				userId: self::MEMBER,
			);
			$this->fail('The transition was not refused.');
		} catch (GuardFailedException $refused) {
			$failed = $refused->getFailedGuards();
			$this->assertCount(1, $failed);
			$this->assertSame('statusChecklist', $failed[0]['type']);
			$this->assertSame('Finish the required tasks first.', $failed[0]['failureMessage']);
		}

		$this->assertSame([], $this->openRegister->calls, 'The case was handed to OpenRegister to move.');
	}//end testAnOpenRequiredChecklistItemRefusesThePostedTransition()
}//end class
