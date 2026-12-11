<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Flow
 * @package   OCA\Dossiq\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Kernel\Contracts\AssigneeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\EngineTaskGatewayInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Ask a person something, and wait for their answer.
 *
 * WHY THIS IS ONE NODE AND NOT TWO. The obvious composition — `createTask`
 * followed by `await-signal` — cannot work, and the reason is worth stating
 * because it looks like it should. A run holds one awaiting slot PER NODE, so
 * whatever resumes it must name the node, not just the run. `createTask` runs
 * BEFORE the await node and therefore cannot know which node the task will end
 * up blocking. The task would be created with no way back to the question it
 * answers, and the flow would look correct while nothing could ever wake it.
 *
 * So the node that suspends is the node that creates the task, and it stamps
 * the task with its own run and its own id. That is the whole design.
 *
 * 🔴 THE HEARTBEAT MUST NOT CREATE A SECOND TASK. This node suspends with a
 * resume time as a safety net against a lost signal, which means it is
 * re-entered on a timer with no answer present. Creating the task
 * unconditionally would leave one task per heartbeat sitting in somebody's
 * list — every one of them able to resume the run, and all but one of them
 * noise. Creation is therefore guarded on the resume slot, exactly as
 * AwaitSignalNode guards its own request record.
 *
 * 🔴 THE ANSWER IS IN THE TASK, NOT IN THE SIGNAL. This node used to advance
 * only when a signal carrying a `decision` arrived, which made the heartbeat a
 * timer that could do nothing but suspend again. A completion whose signal was
 * refused (the assignee guard, a group that did not exist yet) or lost
 * therefore wedged the run PERMANENTLY: `resume_at` rolled 11:28 → 11:29 →
 * 11:30 while the task sat `completed` in somebody's finished list. That is
 * exactly the wedge openregister#3358 taught `UserTaskNode` to recover from,
 * and the recovery never reached this node because the recovery lives in the
 * engine's node and the shipped case flow waits on this one.
 *
 * So a re-entry RE-READS the task the slot names, and terminality — a property
 * of that row — is what advances the run. A signal is then what it always
 * should have been: a wake, whose payload adds detail the row does not carry
 * (who completed it) and never decides the answer. That also removes a race
 * this node used to lose: `context.signal` is ONE slot per run, so a flow with
 * two asks had the second read the answer given to the first.
 *
 * The cycle itself (create, wait, re-read, answer) is {@see AskPersonExchange};
 * the refusals of a step that cannot be answered are {@see AskPersonConfigCheck}.
 * Both are built here from what the node is given, so its published
 * dependencies are unchanged (method-decomposition 8gg).
 *
 * @spec openspec/specs/case-flow-human-steps/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DossiqAskPersonNode implements ICallFlowNode {

    /**
     * The refusals of a step nobody could answer.
     *
     * @var AskPersonConfigCheck
     */
    private readonly AskPersonConfigCheck $configCheck;

    /**
     * The ask itself: create the task, wait, read the answer.
     *
     * @var AskPersonExchange
     */
    private readonly AskPersonExchange $exchange;

    /**
     * Where the deprecation warning goes.
     *
     * @var LoggerInterface
     */
    private readonly LoggerInterface $logger;

    /**
     * Constructor.
     *
     * The config check and the exchange (and the task store inside it) are
     * BUILT here rather than injected, so the node's published dependencies
     * are unchanged and every existing construction site — the container, and
     * the suites that build it by hand — keeps working. They need nothing this
     * node was not already given.
     *
     * @param AssigneeResolverInterface    $assignees   The app's one answer to who work goes to.
     * @param IL10N               $l10n        The localisation service.
     * @param LoggerInterface     $logger      The logger.
     * @param EngineTaskGatewayInterface   $engineTasks The seam onto OpenRegister's task engine.
     * @param IUserSession        $userSession The acting identity the engine records.
     * @param TaskFormReader|null $forms       The engine's own form reader, which
     *                                         is what refuses a declaration nobody
     *                                         could fill. Nullable and LAST so every
     *                                         existing construction site keeps working;
     *                                         a step that declares a form and finds it
     *                                         missing is REFUSED rather than accepted
     *                                         unchecked, because an unvalidated form is
     *                                         the one failure this change exists to end.
     *
     * @return void
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function __construct(
        AssigneeResolverInterface $assignees,
        private readonly IL10N $l10n,
        LoggerInterface $logger,
        EngineTaskGatewayInterface $engineTasks,
        IUserSession $userSession,
        ?TaskFormReader $forms = null,
    ) {
        $this->logger      = $logger;
        $this->configCheck = new AskPersonConfigCheck(l10n: $l10n, forms: $forms);
        $this->exchange    = new AskPersonExchange(
            tasks: new AskPersonTaskStore(
                engineTasks: $engineTasks,
                userSession: $userSession
            ),
            assignees: $assignees,
            logger: $logger
        );

    }//end __construct()


    /**
     * This node's catalogue id.
     *
     * @return string The namespaced node id.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    public function getId(): string {
        return 'dossiq.askPerson';

    }//end getId()


    /**
     * The node's display name.
     *
     * @return string The translated name.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    public function getDisplayName(): string {
        return $this->l10n->t('Ask a person');

    }//end getDisplayName()


    /**
     * What the node does.
     *
     * @return string The translated description.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    public function getDescription(): string {
        return $this->l10n->t('Create a task for somebody and pause the case until they complete it.');

    }//end getDescription()


    /**
     * The node's icon.
     *
     * @return string The icon name.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    public function getIcon(): string {
        return 'account-question';

    }//end getIcon()


    /**
     * Where this node may be offered.
     *
     * @param integer $scope The Nextcloud workflow scope.
     *
     * @return boolean True when available in this scope.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    public function isAvailableForScope(int $scope): bool {
        return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);

    }//end isAvailableForScope()


    /**
     * Refuse a step that nobody could answer.
     *
     * The question, the assignee and any form declaration are checked by
     * {@see AskPersonConfigCheck::check()}, which names what is wrong.
     *
     * @param array $config The step configuration.
     *
     * @return void
     *
     * @throws UnexpectedValueException When the question or the assignee is
     *                                  missing, or the form declaration cannot
     *                                  be rendered by the person it is for.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function validateConfig(array $config): void {
        $this->configCheck->check(config: $config);

    }//end validateConfig()


    /**
     * Check the step, then ask: create the task on the first pass, read it on
     * every later one ({@see AskPersonExchange::run()}).
     *
     * @param FlowNodeCall $call The items, the step config and the run context.
     *
     * @return array The items, each carrying the answer.
     *
     * @throws UnexpectedValueException When the step cannot be answered.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function execute(FlowNodeCall $call): array {
        $this->warnDeprecated(context: $call->context);
        $this->validateConfig(config: $call->config);

        return $this->exchange->run(call: $call);

    }//end execute()


    /**
     * Say which flow and node still use this step, which goes in the next release.
     *
     * @param array<string, mixed> $context The run context.
     *
     * @return void
     *
     * @spec openspec/changes/ask-person-onto-the-user-task-node/specs/case-flow-human-steps/spec.md
     */
    private function warnDeprecated(array $context): void {
        $resume = ($context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
        $node   = '';
        if ($resume instanceof FlowNodeResumeState) {
            $node = $resume->nodeId();
        }

        $this->logger->warning(
            'dossiq.askPerson is deprecated and goes in the next release: flow {flow}, node {node}. '
            . 'Run the repair step "Rewrite Dossiq flows that still use a retired step type" or use openregister.user-task.',
            ['app' => 'dossiq', 'flow' => (string) ($context['flowId'] ?? ''), 'node' => $node]
        );

    }//end warnDeprecated()


}//end class
