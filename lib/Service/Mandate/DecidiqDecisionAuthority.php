<?php

/**
 * Dossiq: the decision document's authority check, answered by decidiq.
 *
 * Binds {@see DecisionAuthority} to decidiq's delegatie- en mandaatregister
 * (capability C17, lane R9): the actor may decide the act the decision
 * definition names when decidiq's check authorises it for the document's
 * amount. A document's `feeAmount` is euro (decided 7 Dec 2026); the
 * adapter takes cents and converts back at its seam.
 *
 * 🔴 EVERY UNCERTAIN ANSWER REFUSES. A decidiq that cannot answer refuses 503
 * (could not tell); an act it does not authorise refuses 403.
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
 * @spec openspec/specs/decision-document/spec.md
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionAuthority;
use Override;

/**
 * Asks decidiq whether an actor may decide a decision document's act.
 *
 * @spec openspec/specs/decision-document/spec.md
 */
class DecidiqDecisionAuthority implements DecisionAuthority {

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates $mandates Asks decidiq's mandate register.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
	) {
	}//end __construct()

	/**
	 * Refuse when decidiq does not authorise the actor for the act and the document's amount.
	 *
	 * @param string               $caseId   The case.
	 * @param string               $act      The act the definition names.
	 * @param string               $actor    The deciding user.
	 * @param array<string, mixed> $document The decision document.
	 *
	 * @return string The allocation that authorised the actor; '' when decidiq names none.
	 *
	 * @throws RefusedException 403 when decidiq does not authorise; 503 when it cannot answer.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	#[Override]
	public function assertMayDecide(string $caseId, string $act, string $actor, array $document): string {
		$answer = $this->mandates->check(actor: $actor, act: $act, amountCents: $this->amountCents(document: $document));
		if ($answer === null) {
			throw self::unreadable();
		}

		if ($answer['authorised'] !== true) {
			throw new RefusedException(
				rule: 'decision-authority-refused',
				sentence: 'You do not hold the mandate for this decision.',
				status: RefusedException::STATUS_FORBIDDEN,
			);
		}

		return $answer['allocation'];
	}//end assertMayDecide()

	/**
	 * The refusal when the mandate register could not be asked.
	 *
	 * @return RefusedException
	 */
	private static function unreadable(): RefusedException {
		return new RefusedException(
			rule: 'decision-authority-unreadable',
			sentence: 'The mandate register could not be asked, so this decision cannot be checked right now.',
			status: RefusedException::STATUS_INDETERMINATE,
		);
	}//end unreadable()

	/**
	 * The document's amount in whole euro cents; null when it names none.
	 *
	 * @param array<string, mixed> $document The decision document.
	 *
	 * @return int|null
	 */
	private function amountCents(array $document): ?int {
		$fee = ($document['feeAmount'] ?? null);
		if (is_numeric($fee) === false) {
			return null;
		}

		return (int)round(((float)$fee) * 100.0);
	}//end amountCents()
}//end class
