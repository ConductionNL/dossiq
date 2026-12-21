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

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\Dossiq\Service\Transitions\ActionHandlerInterface as TransitionActionHandler;
use OCP\IL10N;
use OCP\WorkflowEngine\IManager;
use OCP\IURLGenerator;
use UnexpectedValueException;

/**
 * Presents one dossiq action handler to OpenRegister's flow engine.
 *
 * DossiqTransitionNode extends this for the transition vocabulary
 * (`dossiq.*`). The configured-action catalogue (`dossiq.action.*`) was the
 * second family until change flow-nodes-to-their-owners retired every one of
 * its nodes.
 *
 * WHY A NODE AND NOT A MAPPING. A node here exists only for what a dossiq
 * case can do and no other app owns: set its status, open a task or a
 * sub-case, ensure its committee, publish its besluit. What another app owns
 * is that app's node. OpenRegister sends mail and notifications, writes
 * objects and evaluates decision tables; Filinq generates documents; Decidiq
 * raises decisions; Integriq makes outbound calls. dossiq used to carry its
 * own copies of those, and they are gone.
 *
 * THE HANDLERS KEEP THEIR LOGIC. This is a wrapper, not a port: each subclass
 * hands its existing ActionHandlerInterface the same `(actionConfig, case,
 * transitionContext)` it always got. What changes is who calls it — the flow
 * engine rather than dossiq's private registry.
 *
 * @spec openspec/specs/automatic-actions-surface/spec.md
 */
abstract class DossiqFlowNodeBase implements ICallFlowNode {


    /**
     * Constructor.
     *
     * @param IL10N         $l10n The localisation service.
     * @param IURLGenerator $urls The URL generator, for the node icon.
     *
     * @return void
     */
    public function __construct(
        protected readonly IL10N $l10n,
        protected readonly IURLGenerator $urls,
    ) {

    }//end __construct()


    /**
     * The handler this node runs.
     *
     * @return TransitionActionHandler The action handler.
     */
    abstract protected function handler(): TransitionActionHandler;


    /**
     * Config keys without which this action cannot run.
     *
     * @return string[] The required key names.
     */
    abstract protected function requiredConfigKeys(): array;


    /**
     * This node's id: `dossiq.<type>`, stated by the subclass.
     *
     * @return string The namespaced node id.
     */
    abstract protected function nodeId(): string;


    /**
     * The node id.
     *
     * @return string The namespaced node id.
     *
     * @spec openspec/specs/automatic-actions-surface/spec.md
     */
    public function getId(): string {
        return $this->nodeId();

    }//end getId()


    /**
     * The node icon.
     *
     * @return string The icon path.
     *
     * @spec openspec/specs/automatic-actions-surface/spec.md
     */
    public function getIcon(): string {
        return $this->urls->imagePath('dossiq', 'app-dark.svg');

    }//end getIcon()


    /**
     * Reject a config this node cannot act on.
     *
     * @param array<string, mixed> $config The step config.
     *
     * @return void
     *
     * @throws UnexpectedValueException When a required key is missing.
     *
     * @spec openspec/specs/automatic-actions-surface/spec.md
     */
    public function validateConfig(array $config): void {
        foreach ($this->requiredConfigKeys() as $key) {
            if (trim((string) ($config[$key] ?? '')) === '') {
                throw new UnexpectedValueException(
                    $this->l10n->t('%1$s needs a value for "%2$s".', [$this->getDisplayName(), $key])
                );
            }
        }

    }//end validateConfig()


    /**
     * Run the handler once per item.
     *
     * The item's `json` payload is the case; the flow context carries the
     * transition. A FAILED action THROWS rather than returning the item
     * untouched: the engine's per-step `onError` policy is what decides, and it
     * only ever sees failures that propagate out of execute(). Swallowing one
     * here would make the step a silent pass-through whose output key is simply
     * absent — and a downstream router would then take its default branch as
     * though the action had succeeded.
     *
     * @param FlowNodeCall $call The items, the step config and the run context.
     *
     * @return array<int, array<string, mixed>> The items, each carrying the result.
     *
     * @throws UnexpectedValueException When the config is unusable.
     *
     * @spec openspec/specs/automatic-actions-surface/spec.md
     */
    public function execute(FlowNodeCall $call): array {
        $config = $call->config;
        // ValidateConfig() only runs when a flow is SAVED; a flow imported or
        // seeded through another path reaches execute() unvalidated. Same shape
        // of defect hermiq's agent node documents, so the same guard.
        $this->validateConfig(config: $config);

        $outKey = (string) ($config['output'] ?? 'actionResult');
        $out    = [];

        foreach ($call->items as $item) {
            $out[] = $this->withResult(item: $item, call: $call, outKey: $outKey);
        }//end foreach

        return $out;

    }//end execute()

    /**
     * Run the handler on one item and return the item carrying the result.
     *
     * @param array        $item   The flow item (its `json` is the case).
     * @param FlowNodeCall $call   The step config and the run context.
     * @param string       $outKey The key the handler's data goes under.
     *
     * @return array The item, with the handler's case writes and data.
     *
     * @throws UnexpectedValueException When the handler reports a failure.
     */
    private function withResult(array $item, FlowNodeCall $call, string $outKey): array {
        $case   = (array) ($item['json'] ?? []);
        $result = $this->handler()->handle(
            actionConfig: $call->config,
            case: $case,
            transitionContext: $call->context
        );

        if ($result->succeeded === false) {
            throw new UnexpectedValueException(
                (string) ($result->error ?? $this->l10n->t('The action did not complete.'))
            );
        }

        // The handler's own case writes travel with the item, so the NEXT
        // step's snapshot already carries what this step just stored.
        // Without this, the document step wrote `besluitDocument` to
        // storage while the outgoing item still lacked it — and one hop
        // later a stale snapshot was all the status step had.
        $item['json'] = array_merge($case, $result->caseChanges, [$outKey => $result->data]);

        return $item;
    }//end withResult()

    /**
     * Where this node may be offered.
     *
     * Admin and user scope, matching every other action-bearing node in the
     * fleet: a case action is not a system-internal step.
     *
     * @param integer $scope The Nextcloud workflow scope.
     *
     * @return boolean True when available in this scope.
     *
     * @spec openspec/specs/automatic-actions-surface/spec.md
     */
    public function isAvailableForScope(int $scope): bool {
        return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);

    }//end isAvailableForScope()


}//end class
