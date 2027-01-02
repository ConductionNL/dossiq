<?php

/**
 * A decision on an objection on the decision-document lifecycle.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Objection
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Objection;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove;
use RuntimeException;

/**
 * Which status a decision on an objection may move to, asked of the decision-document core, and the status it is in.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */
class DecisionStatusMoves {

	/**
	 * The kind's name on the core.
	 */
	public const KIND = 'bezwaarDecision';

	/**
	 * The decision on an objection as a kind on the decision-document core (T08 path 3).
	 *
	 * The decision app decides it, so no mandate act is asked here: raising it
	 * there is the core's `approved`, stored as `awaiting-decidesk` until that
	 * app concludes it. Adopted, it is signed and sent at once, and `sent` is
	 * stored as `published`; rejected or withdrawn, it moves back to draft.
	 * The remedy clause is the structured `appealNotice`, which
	 * {@see DecisionValidator} checks, and no filinq signature is asked.
	 *
	 * @var array<string, mixed>
	 */
	public const DECISION_KIND = [
		'authorityRequired' => false,
		'remedyRequired' => false,
		'signed' => false,
		'statusNames' => ['approved' => 'awaiting-decidesk', 'sent' => 'published'],
	];

	/**
	 * The statuses the older `status` field holds; any other current status shows there as `draft`.
	 *
	 * @var array<int, string>
	 */
	public const LEGACY_STATUSES = ['draft', 'awaiting-decidesk', 'published'];

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document core.
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
	) {
	}//end __construct()

	/**
	 * The fields the core writes to move a decision to a status, or a refusal with the core's sentence.
	 *
	 * @param array<string, mixed> $document The decision with its current status.
	 * @param string               $to       The generic status.
	 * @param string               $actor    The acting user, or the deciding app.
	 * @param DateTimeImmutable    $now      The moment.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws RuntimeException When the core refuses the move.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	public function move(array $document, string $to, string $actor, DateTimeImmutable $now): array {
		try {
			return $this->lifecycle->transition(
				to: $to,
				move: new DecisionDocumentMove(
					definition: new DecisionDocumentDefinition(kind: self::KIND, block: self::DECISION_KIND),
					document: array_merge($document, ['currentStatus' => $this->storedStatusOf(decision: $document)]),
					actor: $actor,
					moment: $now,
				),
			);
		} catch (RefusedException $e) {
			throw new RuntimeException($e->getSentence(), 0, $e);
		}
	}//end move()

	/**
	 * The generic status a stored decision is in.
	 *
	 * @param array<string, mixed> $decision The stored decision.
	 *
	 * @return string One of the core's statuses.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	public function genericStatusOf(array $decision): string {
		return (new DecisionDocumentDefinition(kind: self::KIND, block: self::DECISION_KIND))
			->genericStatus(stored: $this->storedStatusOf(decision: $decision));
	}//end genericStatusOf()

	/**
	 * The status a stored decision is in: its `currentStatus`, else the older `status`, else draft.
	 *
	 * @param array<string, mixed> $decision The stored decision.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	public function storedStatusOf(array $decision): string {
		foreach (['currentStatus', 'status'] as $field) {
			$status = trim((string)($decision[$field] ?? ''));
			if ($status !== '') {
				return $status;
			}
		}

		return 'draft';
	}//end storedStatusOf()

	/**
	 * The patch with the older `status` field kept in step: the current status where that field knows it, else draft.
	 *
	 * The objection guard reads `status` = published.
	 *
	 * @param array<string, mixed> $patch The patch, with its `currentStatus`.
	 *
	 * @return array<string, mixed> The patch with `status`.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	public function withLegacyStatus(array $patch): array {
		$current = (string)($patch['currentStatus'] ?? 'draft');
		$patch['status'] = 'draft';
		if (in_array($current, self::LEGACY_STATUSES, true) === true) {
			$patch['status'] = $current;
		}

		return $patch;
	}//end withLegacyStatus()
}//end class
