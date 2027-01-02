<?php

/**
 * A decision kind a package declares, on the decision-document lifecycle.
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

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCP\AppFramework\OCS\OCSBadRequestException;

/**
 * Which status a decision of a package-declared kind may move to, asked of the decision-document core, and the status it is in.
 *
 * The package names the kind, so a grant decision, a permit decision or any other kind
 * needs no class of its own: the caller passes the package, the kind and the statuses
 * its older `status` field still holds, and a refusal of the core comes back as a 400.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
class PackageKindMoves {

	/**
	 * The kind's moves, read from the package on first use.
	 *
	 * @var DeclaredDecisionStatusMoves|null
	 */
	private ?DeclaredDecisionStatusMoves $declared = null;

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle     The decision-document core.
	 * @param DeclaredKindReference     $reference     The package, the kind's name and the statuses the older field holds.
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
		private readonly DeclaredKindReference $reference,
	) {
	}//end __construct()

	/**
	 * The kind's moves, as the package declares it.
	 *
	 * @return DeclaredDecisionStatusMoves The moves.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	private function declared(): DeclaredDecisionStatusMoves {
		if ($this->declared === null) {
			$this->declared = (new PackageDecisionKinds(lifecycle: $this->lifecycle))->movesFor(reference: $this->reference);
		}

		return $this->declared;
	}//end declared()

	/**
	 * The fields the core writes to move a decision to a status, or a 400 with the core's sentence.
	 *
	 * @param array<string, mixed> $document The decision with its current status.
	 * @param string               $to       The generic status.
	 * @param string               $actor    The acting user.
	 * @param DateTimeImmutable    $now      The moment.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws OCSBadRequestException When the core refuses the move.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function move(array $document, string $to, string $actor, DateTimeImmutable $now): array {
		try {
			return $this->declared()->move(move: new DeclaredKindMove(document: $document, to: $to, actor: $actor, moment: $now));
		} catch (RefusedException $e) {
			throw new OCSBadRequestException($e->getSentence());
		}
	}//end move()

	/**
	 * The status a stored decision is in.
	 *
	 * A decision stored before it carried `currentStatus` (the repair step moves them) has its
	 * `status`; a draft that was already signed then is signed.
	 *
	 * @param array<string, mixed> $decision The stored beschikking.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function storedStatusOf(array $decision): string {
		return $this->declared()->storedStatusOf(decision: $decision);
	}//end storedStatusOf()

	/**
	 * The patch with the older `status` field kept in step: the current status where that field knows it, else draft.
	 *
	 * The older field is still what registers and feeds filter on.
	 *
	 * @param array<string, mixed> $patch The patch, with its `currentStatus`.
	 *
	 * @return array<string, mixed> The patch with `status`.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function withLegacyStatus(array $patch): array {
		return $this->declared()->withOlderStatus(patch: $patch);
	}//end withLegacyStatus()
}//end class
