<?php

/**
 * A decision assembled from a case's document assessments, on the decision-document lifecycle.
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;

/**
 * The assessed-decision kind on the decision-document core.
 *
 * The decision stores its status on the case it decides, in the case's
 * publication state: empty or `none` is a draft, `ready` is the core's
 * `approved` (decided, waiting to be published), `published` is `sent` and
 * `withdrawn` reads as `archived`. Assembling asks the core for `approved`
 * before anything is raised, so a case whose decision is already assembled is
 * refused with the core's sentence and raises nothing twice. The decision app
 * decides, so no mandate act is asked here; there is no remedy clause check and
 * no signature (the Woo request package declares its letter through filinq).
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */
final class AssessedDecisionStatusMoves {

	/**
	 * The decision document kind (the decision schema it is recorded in).
	 *
	 * @var string
	 */
	public const KIND = 'decision';

	/**
	 * The case field that stores this kind's status.
	 *
	 * @var string
	 */
	public const STATUS_FIELD = 'wooPublicationStatus';

	/**
	 * The kind's declaration on the core: no mandate act, no remedy clause, no signature.
	 *
	 * @var array<string, mixed>
	 */
	public const DECISION_KIND = [
		'authorityRequired' => false,
		'remedyRequired' => false,
		'signed' => false,
		'statusNames' => ['approved' => 'ready', 'sent' => 'published'],
		'statusAliases' => ['none' => 'draft', 'withdrawn' => 'archived'],
	];

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document core.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
	) {
	}//end __construct()

	/**
	 * The fields the core writes to approve the case's decision, or the core's refusal.
	 *
	 * @param array<string, mixed> $case  The case, with its publication state.
	 * @param string               $actor The user who assembles the decision.
	 * @param DateTimeImmutable    $now   The moment.
	 *
	 * @return array<string, mixed> The changes, `currentStatus` under the kind's stored name.
	 *
	 * @throws \OCA\Dossiq\Exception\RefusedException When the decision is assembled already.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function approve(array $case, string $actor, DateTimeImmutable $now): array {
		return $this->lifecycle->transition(
			to: 'approved',
			move: new DecisionDocumentMove(
				definition: new DecisionDocumentDefinition(kind: self::KIND, block: self::DECISION_KIND),
				document: [
					'kind' => self::KIND,
					'caseId' => (string)($case['id'] ?? ($case['uuid'] ?? '')),
					'currentStatus' => self::storedStatusOf(case: $case),
				],
				actor: $actor,
				moment: $now,
			),
		);
	}//end approve()

	/**
	 * The fields the core writes to approve the case's decision now, or the core's refusal.
	 *
	 * @param array<string, mixed> $case  The case, with its publication state.
	 * @param string               $actor The user who assembles the decision.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws \OCA\Dossiq\Exception\RefusedException When the decision is assembled already.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function approveNow(array $case, string $actor): array {
		return $this->approve(case: $case, actor: $actor, now: new DateTimeImmutable());
	}//end approveNow()

	/**
	 * The status the case stores for its decision; a case without one holds a draft.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public static function storedStatusOf(array $case): string {
		$stored = trim((string)($case[self::STATUS_FIELD] ?? ''));
		if ($stored === '') {
			return 'draft';
		}

		return $stored;
	}//end storedStatusOf()
}//end class
