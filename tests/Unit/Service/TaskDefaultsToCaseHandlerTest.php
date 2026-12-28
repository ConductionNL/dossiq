<?php

/**
 * A task a status transition creates lands on the case handler when nothing names anyone.
 *
 * This file used to run two paths over one case: the transition's
 * `CreateTaskHandler` and the flow step `dossiq.askPerson`, which drifted apart
 * once. The flow step is retired (ask-person-onto-the-user-task-node, task 4.2):
 * a flow asks a person through OpenRegister's `openregister.user-task` node,
 * whose assignee is declared with a `routingFallback`. What stays here is the
 * transition half: the default lives in `AssigneeResolver`, not in the caller.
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
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Service\Transitions\CreateTaskHandler;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The transition handler sends unassigned work to the case handler.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AssigneeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CreateTaskHandler::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActionResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TaskAction::class)]
class TaskDefaultsToCaseHandlerTest extends TestCase {

	/**
	 * Every task either caller asked the engine to write.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->written = [];
	}//end setUp()

	/**
	 * The one case both paths run over: a handler, and nothing authored.
	 *
	 * @return array<string, mixed> The case.
	 */
	private static function theCase(): array {
		return ['id' => 'case-1', 'title' => 'Dakkapel', 'assignee' => 'alice'];
	}//end theCase()

	/**
	 * An engine that records what it was asked to write and reads nothing back.
	 *
	 * Reading nothing back is correct here: neither assertion is about a
	 * re-entry, and a task written in this test is never looked up again.
	 *
	 * @return EngineTaskGateway The double.
	 */
	private function engine(): EngineTaskGateway {
		return new class($this->written) extends EngineTaskGateway {
			/**
			 * @param array<int, array<string, mixed>> $sink Where writes land.
			 */
			public function __construct(private array &$sink) {
			}

			/**
			 * @return string The reason the engine is unusable, or ''.
			 */
			public function unavailableReason(): string {
				return '';
			}

			/**
			 * @return string The last error.
			 */
			public function lastError(): string {
				return 'the engine said no';
			}

			/**
			 * @param array<string, mixed> $task   The task.
			 * @param string               $caseId The case.
			 * @param string|null          $actor  The acting identity.
			 *
			 * @return string The new task id.
			 */
			public function mirrorImport(array $task, string $caseId, ?string $actor): string {
				$this->sink[] = $task;

				return 'task-' . count($this->sink);
			}

			/**
			 * @param string $taskId The task id.
			 *
			 * @return array<string, mixed>|null The task, or null.
			 */
			public function find(string $taskId): ?array {
				return null;
			}
		};
	}//end engine()

	/**
	 * A session naming a user, because the engine refuses a verb with no actor.
	 *
	 * Deliberately NOT the case handler: if either path ever fell back to
	 * whoever triggered the work, this fixture would show it as "sander".
	 *
	 * @return IUserSession The session.
	 */
	private function session(): IUserSession {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('sander');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * The assignee a status transition's `createTask` lands on.
	 *
	 * @param array<string, mixed> $actionConfig The action.
	 * @param array<string, mixed> $case         The case.
	 *
	 * @return array<string, mixed> The task the engine was handed.
	 */
	private function taskFromTransition(array $actionConfig, array $case): array {
		$handler = new CreateTaskHandler(
			assignees: new AssigneeResolver(logger: new NullLogger()),
			engineTasks: $this->engine(),
			logger: new NullLogger(),
			userSession: $this->session()
		);

		$handler->handle(actionConfig: $actionConfig, case: $case, transitionContext: []);

		return end($this->written);
	}//end taskFromTransition()

	/**
	 * An authored template that renders nothing lands on the case handler.
	 *
	 * `{{ case.responsible }}` is authored and renders to nothing on a case that
	 * fills no `responsible`; the task goes to the case handler, not nowhere.
	 *
	 * @return void
	 */
	public function testATemplateThatRendersNothingReachesTheHandler(): void {
		$task = $this->taskFromTransition(
			actionConfig: ['type' => 'createTask', 'title' => 'Beoordeel', 'assignee' => '{{ case.responsible }}'],
			case: self::theCase()
		);

		self::assertSame(expected: 'alice', actual: $task['assignee']);
	}//end testATemplateThatRendersNothingReachesTheHandler()

	/**
	 * An action with no assignee at all reaches the handler too.
	 *
	 * @return void
	 */
	public function testAnUnauthoredTransitionReachesTheHandler(): void {
		$task = $this->taskFromTransition(
			actionConfig: ['type' => 'createTask', 'title' => 'Beoordeel'],
			case: self::theCase()
		);

		self::assertSame(expected: 'alice', actual: $task['assignee']);
	}//end testAnUnauthoredTransitionReachesTheHandler()

	/**
	 * The shipped template spelling `{{ case.assignee }}` lands on the case handler.
	 *
	 * @return void
	 */
	public function testTheShippedSpellingReachesTheHandler(): void {
		$task = $this->taskFromTransition(
			actionConfig: ['type' => 'createTask', 'title' => 'Beoordeel', 'assignee' => '{{ case.assignee }}'],
			case: self::theCase()
		);

		self::assertSame(expected: 'alice', actual: $task['assignee']);
	}//end testTheShippedSpellingReachesTheHandler()

	/**
	 * A transition does not fall back to whoever triggered the work.
	 *
	 * The actor is "sander", and a case with no handler must leave the task
	 * unassigned rather than put a passer-by's name on it.
	 *
	 * @return void
	 */
	public function testATransitionDoesNotFallBackToTheActor(): void {
		$case = ['id' => 'case-2', 'title' => 'Dakkapel'];

		$fromTransition = $this->taskFromTransition(
			actionConfig: ['type' => 'createTask', 'title' => 'Beoordeel', 'assignee' => '{{ case.responsible }}'],
			case: $case
		);

		self::assertSame(expected: '', actual: $fromTransition['assignee']);
		self::assertNotSame(expected: 'sander', actual: $fromTransition['assignee']);
	}//end testATransitionDoesNotFallBackToTheActor()
}//end class
