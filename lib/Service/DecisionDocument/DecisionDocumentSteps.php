<?php

/**
 * The steps of a stored decision on the decision-document lifecycle: approval with its grant record, and sending.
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
 * The steps of a stored decision, on the core.
 *
 * The kind comes from the decision's case type ({@see MandaatVerifier::definitionFor()}),
 * the check and the status from {@see DecisionDocumentLifecycle::transition()}.
 * What it writes back is the decision's own record of the grant:
 * `mandateGranted` with decidiq's allocation, the act, the approver and the moment.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */
class DecisionDocumentSteps {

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

	/**
	 * The status a stored decision takes when it is sent, asked of the core before anything goes out.
	 *
	 * The core refuses a move its lifecycle does not allow and answers the
	 * name the kind stores `sent` under; asking before the letter is
	 * dispatched means a refusal leaves nothing sent. When the letter went
	 * out is the transport's answer (`dispatch.sentAt`), not this moment.
	 *
	 * @param array<string, mixed> $decision The stored decision.
	 * @param string               $actor    The dispatching user's UID.
	 *
	 * @return string The status to store once a transport took the letter.
	 *
	 * @throws RefusedException 409 for a move the core does not allow or an incomplete kind; 503 when the case
	 *                          type could not be read.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function sentStatus(array $decision, string $actor): string {
		$changes = $this->lifecycle->transition(
			definition: $this->kinds->definitionFor(decision: $decision),
			document: $decision,
			to: 'sent',
			actor: $actor,
		);

		return (string)$changes['currentStatus'];
	}//end sentStatus()
}//end class
