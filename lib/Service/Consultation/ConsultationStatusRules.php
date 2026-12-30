<?php

/**
 * Dossiq consultation status rules.
 *
 * What an advice request may be: the statuses it can hold, the moves between
 * them, the advice types an answer can carry, whether a request is still
 * holding its case, and the obligation that mirrors a mandatory request.
 * Reads no store.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Service\Obligations\ObligationService;
use RuntimeException;

/**
 * The status graph, the advice types, the blocking rule and the mirroring obligation of an advice request.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class ConsultationStatusRules {

	/**
	 * Valid consultation statuses.
	 */
	private const VALID_STATUSES = [
		'open',
		'received',
		'in_handling',
		'advice_given',
		'closed',
		'withdrawn',
	];

	/**
	 * Valid advice response types.
	 */
	private const VALID_RESPONSES = [
		'positive',
		'positief_with_terms',
		'negative',
		'non_from_application',
	];

	/**
	 * Allowed status transitions (from => [allowed-to, ...]).
	 */
	private const STATUS_TRANSITIONS = [
		'open' => ['received', 'withdrawn'],
		'received' => ['in_handling', 'withdrawn'],
		'in_handling' => ['advice_given', 'withdrawn'],
		'advice_given' => ['closed'],
		'closed' => [],
		'withdrawn' => [],
	];

	/**
	 * The status an answer writes.
	 */
	private const ANSWERED = 'advice_given';

	/**
	 * The forward step out of each status that comes before the answer.
	 */
	private const FORWARD_STEPS = [
		'open' => 'received',
		'received' => 'in_handling',
	];

	/**
	 * The statuses in which a request no longer holds its case.
	 */
	private const RELEASED_STATUSES = ['advice_given', 'closed', 'withdrawn'];

	/**
	 * Refuse a status that is not one of the declared statuses.
	 *
	 * @param string $newStatus The status asked for.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If the status is unknown.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function assertKnownStatus(string $newStatus): void {
		if (in_array($newStatus, self::VALID_STATUSES, true) === false) {
			throw new RuntimeException('Invalid status: ' . $newStatus);
		}
	}//end assertKnownStatus()

	/**
	 * Refuse a move the declared status graph does not allow.
	 *
	 * Only a recognised current status constrains the move; a consultation
	 * whose stored status is absent or unknown may be set to any valid status
	 * so the graph never wedges an object that predates it.
	 *
	 * @param string $current   The stored status, empty when absent.
	 * @param string $newStatus The status asked for.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If the graph refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function assertMove(string $current, string $newStatus): void {
		if (array_key_exists($current, self::STATUS_TRANSITIONS) === false) {
			return;
		}

		if (in_array($newStatus, self::STATUS_TRANSITIONS[$current], true) === false) {
			throw new RuntimeException('Invalid status transition: ' . $current . ' -> ' . $newStatus);
		}
	}//end assertMove()

	/**
	 * The statuses a request walks through, in order, before its answer is written.
	 *
	 * The declared lifecycle lets an answer be given from in_handling only, so
	 * an advisor who answers a request that is still open or received first
	 * takes the declared steps to in_handling (receipt, then work). A request
	 * already answered, closed or withdrawn takes no answer. A stored status
	 * outside the graph, or none, does not constrain the answer, as in assertMove().
	 *
	 * @param string $current The stored status, empty when absent.
	 *
	 * @return array<int, string> The statuses to write before the answer, in order.
	 *
	 * @throws RuntimeException If the request no longer takes an answer.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function stepsBeforeAnswer(string $current): array {
		if (array_key_exists($current, self::STATUS_TRANSITIONS) === false) {
			return [];
		}

		$steps  = [];
		$status = $current;
		while (in_array(self::ANSWERED, self::STATUS_TRANSITIONS[$status], true) === false) {
			$next = (self::FORWARD_STEPS[$status] ?? null);
			if ($next === null) {
				throw new RuntimeException('Consultation no longer takes an answer: ' . $current);
			}

			$steps[] = $next;
			$status  = $next;
		}

		return $steps;
	}//end stepsBeforeAnswer()

	/**
	 * The advice type of a response, refused when it is not a declared type.
	 *
	 * @param array<string, mixed> $response Response data (advice, notes, terms).
	 *
	 * @return mixed The advice type.
	 *
	 * @throws RuntimeException If the advice type is unknown.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function adviceOf(array $response): mixed {
		$advies = $response['advice'] ?? '';
		if (in_array($advies, self::VALID_RESPONSES, true) === false) {
			throw new RuntimeException('Invalid advice type: ' . $advies);
		}

		return $advies;
	}//end adviceOf()

	/**
	 * Whether one consultation is holding its case: a mandatory request that
	 * has not been answered, closed or withdrawn, or one answered with a negative
	 * advice that no case worker has acknowledged yet.
	 *
	 * @param array<string, mixed> $consultation The consultation row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function blocks(array $consultation): bool {
		if (($consultation['mandatory'] ?? false) !== true) {
			return false;
		}

		$status = (string)($consultation['status'] ?? '');
		if ($status === 'withdrawn') {
			return false;
		}

		if ($this->negativeAdviceAwaitsAcknowledgement(consultation: $consultation) === true) {
			return true;
		}

		return in_array($status, self::RELEASED_STATUSES, true) === false;
	}//end blocks()

	/**
	 * Whether the request holds a negative advice that no case worker has acknowledged yet.
	 *
	 * @param array<string, mixed> $consultation The consultation row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function negativeAdviceAwaitsAcknowledgement(array $consultation): bool {
		return ($consultation['advice'] ?? '') === 'negative'
			&& (string)($consultation['status'] ?? '') !== 'withdrawn'
			&& trim((string)($consultation['negativeAdviceAcknowledgedAt'] ?? '')) === '';
	}//end negativeAdviceAwaitsAcknowledgement()

	/**
	 * The obligation that mirrors a mandatory advice request, or null for one
	 * that is not mandatory.
	 *
	 * The consultation stays the surface a handler works with; the obligation
	 * is what the transition engine reads.
	 *
	 * @param string               $consultationId The consultation just created.
	 * @param array<string, mixed> $data           The consultation payload.
	 *
	 * @return array<string, string>|null The obligation to place.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mirroringObligation(string $consultationId, array $data): ?array {
		if (($data['mandatory'] ?? false) !== true) {
			return null;
		}

		return [
			'case' => (string)($data['parentCase'] ?? ''),
			'kind' => ObligationService::KIND_ADVICE,
			'title' => (string)($data['subject'] ?? 'Advice request'),
			'placedOn' => (string)($data['assignee'] ?? ''),
			'placedOnGroup' => (string)($data['adviceAuthority'] ?? ''),
			'dueAt' => substr((string)($data['latestResponseDate'] ?? ''), 0, 10),
			'source' => $consultationId,
		];
	}//end mirroringObligation()

	/**
	 * Assert that every field required to create a consultation is present.
	 *
	 * @param array<string, mixed> $data Consultation data to validate
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If any required field is missing or empty
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function assertRequiredFields(array $data): void {
		if (empty($data['parentCase']) === true) {
			throw new RuntimeException('parentCase is required');
		}

		if (empty($data['adviceAuthority']) === true) {
			throw new RuntimeException('adviceAuthority is required');
		}

		if (empty($data['questionFormulation']) === true) {
			throw new RuntimeException('questionFormulation is required');
		}

		if (empty($data['latestResponseDate']) === true) {
			throw new RuntimeException('latestResponseDate is required');
		}
	}//end assertRequiredFields()
}//end class
