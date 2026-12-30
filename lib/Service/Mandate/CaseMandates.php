<?php

/**
 * Dossiq: a case's mandate questions, asked of decidiq.
 *
 * Two questions. `heldFor()` reads `DecidiqMandates::heldBy()` and, when a kind of decision is named,
 * keeps only the authorities for the act the case's case type declares for
 * it (`decisionActs`). Each row carries `unilateral: true`: a held authority
 * lets its holder decide within the ceiling without escalation.
 *
 * `escalate()` hands a refused act to the people who hold it: it opens one
 * OpenRegister user task on the case whose candidates are the users and
 * groups `holdersOf()` names (design.md section 3). Approve and reject are the
 * task's outcomes, and a personnel change is OpenRegister's candidate
 * re-resolution: nothing escalation-specific stays in dossiq.
 *
 * 🔴 FAIL CLOSED. A decidiq that cannot answer refuses with 503; it is never
 * an empty list a screen could read as "you hold no mandates".
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\EngineTaskGatewayInterface;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;

/**
 * Lists an account's decidiq authorities for a case, and escalates a refused act to its holders.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class CaseMandates {

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates $mandates Asks decidiq which authorities an account holds.
	 * @param MandaatVerifier $acts     Reads the act a case type declares for a kind of decision.
	 * @param EngineTaskGatewayInterface|null $tasks OpenRegister's task engine, for an escalation.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly MandaatVerifier $acts,
		private readonly ?EngineTaskGatewayInterface $tasks=null,
	) {
	}//end __construct()

	/**
	 * The account's authorities, narrowed to the case's act when a kind of decision is named.
	 *
	 * @param string $userId       The account.
	 * @param string $caseId       The case.
	 * @param string $decisionType The kind of decision, or '' for every authority.
	 *
	 * @return array<int, array<string, mixed>> Each: allocation, acts, ceilingCents, validTo, delegateGroup, unilateral.
	 *
	 * @throws RefusedException When decidiq cannot answer (503), or the case type names no act for the kind (409).
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function heldFor(string $userId, string $caseId, string $decisionType=''): array {
		$held = $this->mandates->heldBy(actor: $userId);
		if ($held === null) {
			throw new RefusedException(
				rule: 'mandate-register-unreadable',
				sentence: 'The mandate register could not be asked, so your mandates cannot be listed right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		$act = '';
		if ($decisionType !== '') {
			$act = $this->acts->actFor(decision: ['caseId' => $caseId, 'decisionType' => $decisionType]);
		}

		return self::coveringAct(held: $held, act: $act);
	}//end heldFor()

	/**
	 * The held mandates that cover the act (all of them when no act is asked), each marked unilateral.
	 *
	 * @param array<int, array<string, mixed>> $held The mandates the user holds.
	 * @param string                           $act  The act, or '' for every act.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function coveringAct(array $held, string $act): array {
		$rows = [];
		foreach ($held as $authority) {
			if ($act !== '' && in_array($act, (array)($authority['acts'] ?? []), true) === false) {
				continue;
			}

			$rows[] = $authority + ['unilateral' => true];
		}

		return $rows;
	}//end coveringAct()

	/**
	 * Open a user task on the case for the people who hold the act the requester could not perform.
	 *
	 * @param string   $caseId       The case.
	 * @param string   $decisionType The kind of decision.
	 * @param string   $initiatorId  Who escalates.
	 * @param string   $reason       Why, shown on the task.
	 * @param int|null $amountCents  The amount in euro cents, or null.
	 *
	 * @return array{taskId: string, act: string, candidateUsers: array<int, string>, candidateGroups: array<int, string>}
	 *
	 * @throws RefusedException When the case type names no act (409), nobody holds it (409), or decidiq or the task engine cannot answer (503).
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function escalate(string $caseId, string $decisionType, string $initiatorId, string $reason, ?int $amountCents=null): array {
		$act     = $this->acts->actFor(decision: ['caseId' => $caseId, 'decisionType' => $decisionType]);
		$holders = $this->holdersFor(act: $act, amountCents: $amountCents);
		$request = ['act' => $act, 'decisionType' => $decisionType, 'initiatorId' => $initiatorId, 'reason' => $reason, 'amountCents' => $amountCents];
		$taskId  = $this->openTask(task: $this->mandateTask(request: $request, holders: $holders), caseId: $caseId, actor: $initiatorId);

		return ['taskId' => $taskId, 'act' => $act, 'candidateUsers' => $holders['users'], 'candidateGroups' => $holders['groups']];
	}//end escalate()

	/**
	 * Who holds the act for the amount; refuse when decidiq cannot say, or nobody does.
	 *
	 * @param string   $act         The act.
	 * @param int|null $amountCents The amount in euro cents, or null.
	 *
	 * @return array{users: array<int, string>, groups: array<int, string>} The holders.
	 *
	 * @throws RefusedException When the mandate register cannot be asked (503) or nobody holds the act (409).
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function holdersFor(string $act, ?int $amountCents): array {
		$holders = $this->mandates->holdersOf(act: $act, amountCents: $amountCents);
		if ($holders === null) {
			throw new RefusedException(
				rule: 'mandate-register-unreadable',
				sentence: 'The mandate register could not be asked, so this decision cannot be escalated right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		return $this->heldBySomeone(holders: $holders);
	}//end holdersFor()

	/**
	 * The holders, when anybody holds the act.
	 *
	 * @param array{users: array<int, string>, groups: array<int, string>} $holders The holders decidiq named.
	 *
	 * @return array{users: array<int, string>, groups: array<int, string>} The same holders.
	 *
	 * @throws RefusedException When nobody holds the act (409).
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function heldBySomeone(array $holders): array {
		if ($holders['users'] === [] && $holders['groups'] === []) {
			throw new RefusedException(
				rule: 'mandate-no-holder',
				sentence: 'Nobody holds the mandate for this decision, so it cannot be escalated.',
			);
		}

		return $holders;
	}//end heldBySomeone()

	/**
	 * The user task the escalation opens for the holders.
	 *
	 * @param array<string, mixed>                                         $request The act, decision type, initiator, reason and amount.
	 * @param array{users: array<int, string>, groups: array<int, string>} $holders The holders.
	 *
	 * @return array<string, mixed> The task.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private function mandateTask(array $request, array $holders): array {
		return [
			'title'           => 'Decide under mandate: ' . $request['decisionType'],
			'description'     => $request['reason'],
			'status'          => 'available',
			'kind'            => 'mandate-decision',
			'requester'       => $request['initiatorId'],
			'candidateUsers'  => $holders['users'],
			'candidateGroups' => $holders['groups'],
			'metadata'        => [
				'dossiq' => ['mandate' => ['act' => $request['act'], 'decisionType' => $request['decisionType'], 'amountCents' => $request['amountCents']]],
			],
		];
	}//end mandateTask()

	/**
	 * Write the task through the engine; refuse when it was not written.
	 *
	 * @param array<string, mixed> $task   The task.
	 * @param string               $caseId The case.
	 * @param string               $actor  Who opens it.
	 *
	 * @return string The engine task id.
	 *
	 * @throws RefusedException When the task engine is absent or did not write the task.
	 */
	private function openTask(array $task, string $caseId, string $actor): string {
		$taskId = (string)$this->tasks?->mirrorImport(task: $task, caseId: $caseId, actor: $actor);
		if ($taskId === '') {
			throw new RefusedException(
				rule: 'task-engine-unavailable',
				sentence: 'The task could not be opened, so this decision cannot be escalated right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		return $taskId;
	}//end openTask()
}//end class
