<?php

/**
 * Dossiq MandaatVerifier.
 *
 * Mandate verification for the approval step of the beschikking lifecycle.
 * decidiq's delegatie- en mandaatregister answers (decision 182, hydra
 * ADR-118, capability C17); this class asks it one question: may this
 * approver perform this act for this amount.
 *
 * The act is configuration (decided 7 Dec 2026, option (c)): the case type
 * declares, under `decisionActs`, the act key decidiq checks for each kind of
 * decision (toekenning, rejection, amendment, withdrawal). A kind of decision
 * the case type names no act for refuses, so a fleet-wide verb never becomes
 * an organisation-wide mandate by accident.
 *
 * 🔴 EVERY UNCERTAIN ANSWER REFUSES. No decidiq, a decidiq that throws and a
 * case type that cannot be read refuse with 503 (could not tell); an act
 * decidiq does not authorise refuses as an insufficient mandate (403).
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Asks decidiq whether the approver holds the mandate for a beschikking.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
 */
class MandaatVerifier {

	/**
	 * The case-type property that maps a kind of decision to its act key.
	 *
	 * @var string
	 */
	public const ACTS_PROPERTY = 'decisionActs';

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates           $mandates  Asks decidiq's mandate register.
	 * @param CaseStatusStore           $cases     Reads the beschikking's case.
	 * @param CaseTypeResolverInterface $caseTypes The effective case type, parents included.
	 * @param LoggerInterface           $logger    The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly CaseStatusStore $cases,
		private readonly CaseTypeResolverInterface $caseTypes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The mandate that authorises this approver for this beschikking.
	 *
	 * @param array<string, mixed> $decision   The beschikking.
	 * @param string               $approvedBy The approver's Nextcloud UID.
	 *
	 * @return array{act: string, allocation: string} The act checked and decidiq's allocation that authorised it.
	 *
	 * @throws RefusedException When the case type names no act for this decision (409), or the act or the register could not be read (503).
	 * @throws RuntimeException mandaat_insufficient when decidiq does not authorise the approver.
	 *
	 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
	 */
	public function grantFor(array $decision, string $approvedBy): array {
		$act    = $this->actFor(decision: $decision);
		$answer = $this->mandates->check(actor: $approvedBy, act: $act, amountCents: $this->amountCents(decision: $decision));
		if ($answer === null) {
			throw new RefusedException(
				rule: 'mandate-register-unreadable',
				sentence: 'The mandate register could not be asked, so this approval cannot be checked right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		if ($answer['authorised'] !== true) {
			throw new RuntimeException('mandaat_insufficient');
		}

		return ['act' => $act, 'allocation' => $answer['allocation']];
	}//end grantFor()

	/**
	 * The act key the beschikking's case type declares for its kind of decision.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return string The act key, never ''.
	 *
	 * @throws RefusedException When no act is declared (409) or the case type could not be read (503).
	 *
	 * @spec openspec/changes/mandate-matrix-asks-decidiq/tasks.md#1-ask-decidiq
	 */
	public function actFor(array $decision): string {
		$kind = trim((string)($decision['decisionType'] ?? ''));
		$acts = (array)($this->caseTypeOf(decision: $decision)[self::ACTS_PROPERTY] ?? []);
		$act  = '';
		if ($kind !== '' && is_string($acts[$kind] ?? null) === true) {
			$act = trim($acts[$kind]);
		}

		if ($act === '') {
			throw new RefusedException(
				rule: 'mandate-act-undeclared',
				sentence: 'The case type names no mandate act for this kind of decision, so it cannot be approved under mandate.',
			);
		}

		return $act;
	}//end actFor()

	/**
	 * The effective case type of the beschikking's case, or an empty array when the case names none.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RefusedException When the case or its case type could not be read.
	 */
	private function caseTypeOf(array $decision): array {
		$caseId = trim((string)($decision['caseId'] ?? ''));
		if ($caseId === '') {
			return [];
		}

		try {
			$case       = ($this->cases->loadCase(caseId: $caseId) ?? []);
			$caseTypeId = trim((string)($case['caseType'] ?? ''));
			if ($caseTypeId === '') {
				return [];
			}

			return $this->caseTypes->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq could not read the case type to check a beschikking\'s mandate',
				['caseId' => $caseId, 'exception' => $e->getMessage()]
			);
			throw new RefusedException(
				rule: 'mandate-act-unreadable',
				sentence: 'The case type could not be read, so this approval cannot be checked right now.',
				status: RefusedException::STATUS_INDETERMINATE,
				previous: $e,
			);
		}//end try
	}//end caseTypeOf()

	/**
	 * The beschikking's levy in whole euro cents; null when it names none.
	 *
	 * `feeAmount` is euro (decided 7 Dec 2026); decidiq takes euro, and the
	 * adapter converts back at its seam.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return int|null
	 */
	private function amountCents(array $decision): ?int {
		$fee = ($decision['feeAmount'] ?? null);
		if (is_numeric($fee) === false) {
			return null;
		}

		return (int)round(((float)$fee) * 100);
	}//end amountCents()
}//end class
