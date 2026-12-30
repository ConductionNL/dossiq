<?php

/**
 * Records the decision app's conclusion on a decision on an objection.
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
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A raised decision on an objection leaves `awaiting-decidesk` when the decision app concludes it.
 *
 * Adopted, the core signs and sends it, stored as `published` with `publishedAt`;
 * rejected or withdrawn, it moves back to draft and loses its reference, so the
 * objection's guard no longer counts it as decided. Anything else is left alone,
 * which makes a repeated conclusion a no-op.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */
class ConcludedObjectionDecision {

	use SearchesObjects;

	/**
	 * Who the core records as acting on a conclusion.
	 */
	private const ACTOR = 'decidesk';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register and decision schema.
	 * @param DecisionStatusMoves $moves The decision on the decision-document core.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly DecisionStatusMoves $moves,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Move the concluded decision, when it is a raised decision on an objection.
	 *
	 * @param array{schema: string, subjectId: string, decisionId: string, status: string} $conclusion The event's
	 *        subject schema, subject id (the decision on the objection), the decision app's decision id and its
	 *        terminal status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	public function record(array $conclusion): void {
		$target = $this->targetFor(conclusion: $conclusion);
		if ($target === null) {
			return;
		}

		try {
			$this->conclude(target: $target, conclusion: $conclusion);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq bezwaar-decision: could not record the conclusion: ' . $e->getMessage(),
				['decisionId' => $conclusion['subjectId'], 'status' => $conclusion['status']]
			);
		}
	}//end record()

	/**
	 * Where the objection decision is stored, or null when this conclusion is not one for it.
	 *
	 * @param array{schema: string, subjectId: string, decisionId: string, status: string} $conclusion The conclusion.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null
	 */
	private function targetFor(array $conclusion): ?array {
		$target = $this->configured();
		if ($target === null
			|| $conclusion['schema'] !== $target['schema']
			|| in_array('', [$conclusion['subjectId'], $conclusion['decisionId']], true) === true
		) {
			return null;
		}

		return $target;
	}//end targetFor()

	/**
	 * The object service, register and objection decision schema, or null when one is not set up.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null
	 */
	private function configured(): ?array {
		$target = [
			'objectService' => $this->settingsService->getObjectService(),
			'register' => $this->settingsService->getConfigValue(key: 'register'),
			'schema' => $this->settingsService->getConfigValue(key: 'objection_decision_schema'),
		];
		if ($target['objectService'] === null || in_array('', [$target['register'], $target['schema']], true) === true) {
			return null;
		}

		return $target;
	}//end configured()

	/**
	 * Patch the decision the conclusion is for, when it still waits on it.
	 *
	 * @param array{objectService: object, register: string, schema: string}               $target     Where the decision is stored.
	 * @param array{schema: string, subjectId: string, decisionId: string, status: string} $conclusion The conclusion.
	 *
	 * @return void
	 */
	private function conclude(array $target, array $conclusion): void {
		$decision = $this->stored(target: $target, decisionId: $conclusion['subjectId']);
		if ($this->awaits(decision: $decision, decisionId: $conclusion['decisionId']) === false) {
			return;
		}

		$this->patchObjectAsArrayUnscoped(
			objectService: $target['objectService'],
			target: [$target['register'], $target['schema']],
			id: $conclusion['subjectId'],
			changes: $this->patchFor(decision: (array)$decision, status: $conclusion['status'])
		);
	}//end conclude()

	/**
	 * The stored decision on the objection, or null when there is none.
	 *
	 * @param array{objectService: object, register: string, schema: string} $target     Where the decision is stored.
	 * @param string                                                          $decisionId The decision on the objection.
	 *
	 * @return array<string, mixed>|null
	 */
	private function stored(array $target, string $decisionId): ?array {
		return $this->findObjectAsArrayUnscoped(
			objectService: $target['objectService'],
			register: $target['register'],
			schema: $target['schema'],
			id: $decisionId
		);
	}//end stored()

	/**
	 * Whether the decision was raised as this decision and still waits on it.
	 *
	 * @param array<string, mixed>|null $decision   The stored decision on the objection.
	 * @param string                    $decisionId The decision app's decision id.
	 *
	 * @return bool
	 */
	private function awaits(?array $decision, string $decisionId): bool {
		return $decision !== null
			&& (string)($decision['decisionRef'] ?? '') === $decisionId
			&& $this->moves->genericStatusOf(decision: $decision) === 'approved';
	}//end awaits()

	/**
	 * The patch a conclusion writes: adopted is signed and sent (published), anything else back to draft.
	 *
	 * @param array<string, mixed> $decision The stored decision, awaiting the decision app.
	 * @param string               $status   The decision app's terminal status.
	 *
	 * @return array<string, mixed> The patch, with the older `status` in step.
	 *
	 * @throws \RuntimeException When the core refuses a move it should allow.
	 */
	private function patchFor(array $decision, string $status): array {
		$now = new DateTimeImmutable();
		if ($status !== 'approved') {
			$back = $this->moves->move(document: $decision, to: 'draft', actor: self::ACTOR, now: $now);

			return $this->moves->withLegacyStatus(patch: array_merge($back, ['decisionRef' => null]));
		}

		$signed = $this->moves->move(document: $decision, to: 'signed', actor: self::ACTOR, now: $now);
		$sent = $this->moves->move(document: array_merge($decision, $signed), to: 'sent', actor: self::ACTOR, now: $now);

		return $this->moves->withLegacyStatus(
			patch: array_merge($signed, $sent, ['publishedAt' => $sent['sentAt']])
		);
	}//end patchFor()
}//end class
