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

use OCA\Dossiq\Flow\Support\RunsInjectedHandler;
use OCA\Dossiq\Service\Transitions\WriteObjectHandler;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Flow node: write an object in a register from the case.
 *
 * A thin wrapper over WriteObjectHandler, so a transition's `writeObject`
 * action runs OpenRegister's object-write node with the case's answers
 * addressable as `answers.<name>`.
 *
 * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
 */
class DossiqTxWriteObjectNode extends DossiqTransitionNode {

    use RunsInjectedHandler;

    /**
     * Constructor.
     *
     * @param WriteObjectHandler $handler The handler this node runs.
     * @param IL10N              $l10n    The localisation service.
     * @param IURLGenerator      $urls    The URL generator.
     *
     * @return void
     */
    public function __construct(
        private readonly WriteObjectHandler $handler,
        IL10N $l10n,
        IURLGenerator $urls,
    ) {
        parent::__construct(l10n: $l10n, urls: $urls);

    }//end __construct()


    /**
     * This node's id.
     *
     * @return string The namespaced node id.
     */
    protected function nodeId(): string {
        return 'dossiq.writeObject';

    }//end nodeId()


    /**
     * Config keys without which this action cannot run.
     *
     * @return string[] The required key names.
     */
    protected function requiredConfigKeys(): array {
        return ['register', 'schema', 'operation'];

    }//end requiredConfigKeys()


    /**
     * The node's display name.
     *
     * @return string The translated name.
     *
     * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
     */
    public function getDisplayName(): string {
        return $this->l10n->t('Write an object from the case');

    }//end getDisplayName()


    /**
     * What the node does.
     *
     * @return string The translated description.
     *
     * @spec openspec/changes/transition-writes-an-object/specs/automatic-actions/spec.md
     */
    public function getDescription(): string {
        return $this->l10n->t('Create, update or upsert an object in a register from the case; the case\'s answers are available as answers.<name>.');

    }//end getDescription()


}//end class
