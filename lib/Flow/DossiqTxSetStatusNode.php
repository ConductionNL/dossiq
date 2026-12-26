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

use OCA\Dossiq\Kernel\Contracts\SetStatusHandlerInterface;
use OCA\Dossiq\Service\Transitions\ActionHandlerInterface as TransitionActionHandler;
use OCP\IL10N;
use OCP\IURLGenerator;
use UnexpectedValueException;

/**
 * Flow node for the `setStatus` transition action.
 *
 * A thin wrapper: SetStatusHandler keeps the logic.
 *
 * Distinct from a field write (the retired `dossiq.setField`) because `status` is not an ordinary field. It
 * is a reference to a `statusType` whose uuid is minted per installation, so a
 * SHIPPED flow can only name the status — never carry its id. This node takes
 * that name and the handler resolves it inside the case's own case type.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class DossiqTxSetStatusNode extends DossiqTransitionNode {

    /**
     * Constructor.
     *
     * @param SetStatusHandlerInterface $handler The transition handler this node runs.
     * @param IL10N            $l10n    The localisation service.
     * @param IURLGenerator    $urls    The URL generator.
     *
     * @return void
     */
    public function __construct(
        private readonly SetStatusHandlerInterface $handler,
        IL10N $l10n,
        IURLGenerator $urls,
    ) {
        parent::__construct(l10n: $l10n, urls: $urls);

    }//end __construct()


    /**
     * The handler this node runs.
     *
     * Declared here rather than through RunsInjectedHandler: the diff-scoped
     * static analysis reads only changed files, and a trait's read of the
     * promoted `$handler` is then invisible to it.
     *
     * @return TransitionActionHandler The action handler.
     */
    protected function handler(): TransitionActionHandler {
        return $this->handler;

    }//end handler()


    /**
     * This node's id.
     *
     * @return string The namespaced node id.
     */
    protected function nodeId(): string {
        return 'dossiq.setStatus';

    }//end nodeId()


    /**
     * Config keys without which this action cannot run.
     *
     * Empty, because the requirement is "one of two" rather than "all of
     * these", which the base class's per-key loop cannot express.
     * {@see self::validateConfig()} states it instead.
     *
     * @return string[] The required key names.
     */
    protected function requiredConfigKeys(): array {
        return [];

    }//end requiredConfigKeys()


    /**
     * A step must say WHICH status it means, by role or by name.
     *
     * `role` is the one to reach for: it is a machine key that survives both
     * translation and a case type that spells its working phase `Beoordeling`.
     * `status` is the literal name, kept because a case type nobody has
     * annotated still has to work. Either alone is a complete instruction;
     * together, the role is tried first and the name is the fallback.
     * `statusFrom` is a dot path into the item that holds the name, for a step
     * whose status is only known at run time; a literal `status` or a `role`
     * wins over it, and a path that reads nothing is refused when the step runs.
     *
     * Neither is the one thing this refuses, because a step that names no
     * status at all cannot move a case and would otherwise only reveal that at
     * run time, on somebody's case.
     *
     * @param array<string, mixed> $config The step config.
     *
     * @return void
     *
     * @throws UnexpectedValueException When the step names no status.
     *
     * @spec openspec/specs/status-transition-engine/spec.md
     */
    public function validateConfig(array $config): void {
        parent::validateConfig(config: $config);

        foreach (['status', 'role', 'statusFrom'] as $key) {
            if (trim((string) ($config[$key] ?? '')) !== '') {
                return;
            }
        }

        throw new UnexpectedValueException(
            $this->l10n->t('%s needs a status to move the case to: either a "role" or a literal "status" name.', [$this->getDisplayName()])
        );

    }//end validateConfig()


    /**
     * The node's display name.
     *
     * @return string The translated name.
     *
     * @spec openspec/specs/status-transition-engine/spec.md
     */
    public function getDisplayName(): string {
        return $this->l10n->t('Set case status');

    }//end getDisplayName()


    /**
     * What the node does.
     *
     * @return string The translated description.
     *
     * @spec openspec/specs/status-transition-engine/spec.md
     */
    public function getDescription(): string {
        return $this->l10n->t('Move the case to a status of its case type, named rather than referenced by id.');

    }//end getDescription()


}//end class
