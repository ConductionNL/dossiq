<?php

/**
 * The status moves of a decision kind that a package declares as data.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

/**
 * One decision kind on the decision-document core, with its name, its block
 * (mandate act, remedy clause, signature, stored status names) and the
 * statuses an older `status` field still holds, all given as data. A kind a
 * package declares needs no class of its own.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class DeclaredDecisionStatusMoves {

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle     The decision-document core.
	 * @param string                    $kind          The kind's name on the core.
	 * @param array<string, mixed>      $block         The kind's declaration on the core.
	 * @param array<int, string>        $olderStatuses The statuses the older `status` field holds.
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
		private readonly string $kind,
		private readonly array $block,
		private readonly array $olderStatuses=[],
	) {
	}//end __construct()

	/**
	 * The fields the core writes to move the decision, or the core's refusal.
	 *
	 * @param DeclaredKindMove $move The decision, the status to move to, who moves it and when.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws \OCA\Dossiq\Exception\RefusedException When the core refuses the move.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function move(DeclaredKindMove $move): array {
		return $this->lifecycle->transition(
			definition: new DecisionDocumentDefinition(kind: $this->kind, block: $this->block),
			document: $move->document,
			to: $move->to,
			actor: $move->actor,
			moment: $move->moment,
		);
	}//end move()

	/**
	 * The status the decision stores, read from its current or its older field.
	 *
	 * @param array<string, mixed> $decision The stored decision.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function storedStatusOf(array $decision): string {
		return (new StoredDecisionStatus())->statusOf(decision: $decision);
	}//end storedStatusOf()

	/**
	 * A patch with the older `status` field written beside the current one.
	 *
	 * @param array<string, mixed> $patch The changes.
	 *
	 * @return array<string, mixed> The changes with the older field.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function withOlderStatus(array $patch): array {
		return (new StoredDecisionStatus())->withOlderField(patch: $patch, olderStatuses: $this->olderStatuses);
	}//end withOlderStatus()
}//end class
