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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads what a beschikking's case type says about its approval: the act per
 * kind of decision, and the beschikking as a decision-document kind. Whether
 * the approver holds that act is decidiq's answer, asked by the decision
 * document core through {@see DecisionAuthority}.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class MandaatVerifier {

	/**
	 * The case-type property that maps a kind of decision to its act key.
	 *
	 * @var string
	 */
	public const ACTS_PROPERTY = 'decisionActs';

	/**
	 * The decision-document kind a beschikking is.
	 *
	 * @var string
	 */
	public const KIND = 'beschikking';

	/**
	 * The beschikking kind's block when the case type configures none; a configured block wins key by key.
	 *
	 * @var array<string, mixed>
	 */
	public const DEFAULTS = [
		'remedyRequired' => false,
		'authorityRequired' => true,
		'statusNames' => ['approved' => 'approved-mandate'],
		'statusAliases' => ['received-confirmation' => 'sent'],
	];

	/**
	 * Constructor.
	 *
	 * @param CaseStatusStore           $cases     Reads the beschikking's case.
	 * @param CaseTypeResolverInterface $caseTypes The effective case type, parents included.
	 * @param LoggerInterface           $logger    The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CaseStatusStore $cases,
		private readonly CaseTypeResolverInterface $caseTypes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The beschikking as a decision-document kind: the case type's `decisionDocuments.beschikking`
	 * block over the beschikking's own defaults.
	 *
	 * The defaults keep what approval did before it moved onto the core: no
	 * remedy or required-field check, an act is required (a beschikking is
	 * approved under mandate or not at all), and the approved status is
	 * stored as `approved-mandate`, the name the schema and every row carry;
	 * a beschikking whose receipt was confirmed (`received-confirmation`)
	 * moves on as a sent one. It names no number series: a beschikking takes
	 * its number at birth (decision 167), so the core does not number it
	 * again at signing.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return DecisionDocumentDefinition The kind, with the case type's `decisionActs`.
	 *
	 * @throws RefusedException 409 when the case type's block is incomplete; 503 when the case type could not be read.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function definitionFor(array $decision): DecisionDocumentDefinition {
		$caseType = $this->caseTypeOf(decision: $decision);
		$block    = array_merge(
			self::DEFAULTS,
			['decisionActs' => (array)($caseType[self::ACTS_PROPERTY] ?? [])],
			(array)($caseType[DecisionDocumentDefinition::CASE_TYPE_KEY][self::KIND] ?? [])
		);

		try {
			return new DecisionDocumentDefinition(kind: self::KIND, block: $block);
		} catch (InvalidArgumentException $e) {
			throw new RefusedException(
				rule: 'decision-document-misconfigured',
				sentence: $e->getMessage(),
				previous: $e,
			);
		}
	}//end definitionFor()

	/**
	 * The act key the beschikking's case type declares for its kind of decision.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return string The act key, never ''.
	 *
	 * @throws RefusedException When no act is declared (409) or the case type could not be read (503).
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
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
}//end class
