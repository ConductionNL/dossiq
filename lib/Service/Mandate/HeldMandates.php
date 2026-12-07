<?php

/**
 * Dossiq: the mandates an account holds, as decidiq answers them.
 *
 * Reads `DecidiqMandates::heldBy()` and, when a kind of decision is named,
 * keeps only the authorities for the act the case's case type declares for
 * it (`decisionActs`). Each row carries `unilateral: true`: a held authority
 * lets its holder decide within the ceiling without escalation.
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
 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;

/**
 * Lists an account's decidiq authorities for a case.
 *
 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
 */
class HeldMandates {

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates $mandates Asks decidiq which authorities an account holds.
	 * @param MandaatVerifier $acts     Reads the act a case type declares for a kind of decision.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly MandaatVerifier $acts,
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
	 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
	 */
	public function forCase(string $userId, string $caseId, string $decisionType=''): array {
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

		$rows = [];
		foreach ($held as $authority) {
			if ($act !== '' && in_array($act, (array)($authority['acts'] ?? []), true) === false) {
				continue;
			}

			$rows[] = $authority + ['unilateral' => true];
		}

		return $rows;
	}//end forCase()
}//end class
