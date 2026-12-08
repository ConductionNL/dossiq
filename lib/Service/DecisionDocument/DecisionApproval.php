<?php

/**
 * Approves a stored decision through the decision-document lifecycle and records what authorised it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;

/**
 * The approval step of a stored decision, on the core.
 *
 * The kind comes from the decision's case type ({@see MandaatVerifier::definitionFor()}),
 * the check and the status from {@see DecisionDocumentLifecycle::transition()}.
 * What it writes back is the decision's own record of the grant:
 * `mandateGranted` with decidiq's allocation, the act, the approver and the moment.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */
class DecisionApproval {

	/**
	 * Constructor.
	 *
	 * @param MandaatVerifier           $kinds     Reads the decision's kind and acts from its case type.
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document lifecycle.
	 */
	public function __construct(
		private readonly MandaatVerifier $kinds,
		private readonly DecisionDocumentLifecycle $lifecycle,
	) {
	}//end __construct()

	/**
	 * The decision, approved by the actor: its stored status and its grant record.
	 *
	 * The decision's `legalRemediesClause` is its remedy clause, so a kind that
	 * requires one is checked against it. Nothing is saved here.
	 *
	 * @param array<string, mixed> $decision   The stored decision.
	 * @param string               $approvedBy The approver's Nextcloud UID.
	 *
	 * @return array<string, mixed> The decision to save.
	 *
	 * @throws RefusedException 409 for a move the core does not allow or an act the case type does not name;
	 *                          422 when invalid; 403 when the approver does not hold the act; 503 when the
	 *                          case type or decidiq could not be asked.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function approve(array $decision, string $approvedBy): array {
		$changes = $this->lifecycle->transition(
			definition: $this->kinds->definitionFor(decision: $decision),
			document: $decision + ['remedyClause' => ($decision['legalRemediesClause'] ?? null)],
			to: 'approved',
			actor: $approvedBy,
		);

		$decision['mandateGranted'] = [
			'mandateSchemeId' => (string)($changes['approvedUnder'] ?? ''),
			'mandateLevel' => (string)($changes['approvedAct'] ?? ''),
			'approvedBy' => $approvedBy,
			'approvedDate' => (string)$changes['approvedAt'],
		];
		$decision['currentStatus'] = (string)$changes['currentStatus'];

		return $decision;
	}//end approve()
}//end class
