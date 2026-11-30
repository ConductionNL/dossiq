<?php

/**
 * The payment rule on the transition engine's write path
 *
 * A case type can declare that a case waits for its leges before it is handled
 * (`paymentRequiredBeforeHandling`, REQ-FEE-04). OpenRegister's lifecycle
 * actions already refuse such a move ({@see \OCA\Dossiq\Lifecycle\CaseActionList::whyPaymentBlocks()}),
 * but the engine's own route, `POST /api/case/{caseId}/transition`, wrote the
 * move without asking: an unpaid aanvraag on a case type that requires payment
 * first moved on with a 200 (live, 30 Nov 2026, fees-and-payments-on-the-case).
 * A rule one write path checks and the other does not is a suggestion.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CasePaymentReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\UnpaidCaseGateInterface;

/**
 * Refuses a move while the case's type requires payment first and it is not settled.
 *
 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
 */
class PaymentFirstRule {
	/**
	 * Constructor.
	 *
	 * @param CaseTypeReaderInterface    $caseTypes   What the case type declares about paying first.
	 * @param UnpaidCaseGateInterface    $unpaidCases What the declaration means for an unpaid case.
	 * @param CasePaymentReaderInterface $payments    The live payment state of one case.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CaseTypeReaderInterface $caseTypes,
		private readonly UnpaidCaseGateInterface $unpaidCases,
		private readonly CasePaymentReaderInterface $payments,
	) {
	}//end __construct()

	/**
	 * Refuse the move when the money is in the way, naming the rule.
	 *
	 * The rule is asked before shillinq is: most case types cost nothing, and a
	 * case type that does not wait for money must not pay for a cross-app read
	 * on every move. The payment state is read live, as the lifecycle path does:
	 * a refusal is a decision, and the stored projection can be an hour old.
	 *
	 * @param array<string, mixed> $case   The case payload.
	 * @param string               $caseId The case uuid.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case type requires payment first and it is outstanding or unreadable.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public function assertSettled(array $case, string $caseId): void {
		$rule = $this->caseTypes->paymentRule(caseTypeId: self::caseTypeIdOf(case: $case));
		if ($this->unpaidCases->requiresPayment(caseType: $rule) === false) {
			return;
		}

		$sentence = $this->unpaidCases->whyItWaits(case: $this->payments->stateOf(caseId: $caseId), caseType: $rule);
		if ($sentence === '') {
			return;
		}

		throw new RefusedException(
			rule: 'payment-required-first',
			sentence: $sentence,
			status: RefusedException::STATUS_REFUSED,
		);
	}//end assertSettled()

	/**
	 * The case type a case names, as a plain uuid or as an extended object.
	 *
	 * Public and static so the lifecycle path ({@see \OCA\Dossiq\Lifecycle\CaseActionList}) reads
	 * the case type the same way: a reference arrives as a uuid on a flat read
	 * and as an object on an extended one, and reading only the first would
	 * apply the rule to nothing.
	 *
	 * @param array<string, mixed> $case The case payload.
	 *
	 * @return string The case type uuid, '' when the case names none.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public static function caseTypeIdOf(array $case): string {
		$caseType = ($case['caseType'] ?? '');
		if (is_array($caseType) === true) {
			$caseType = ($caseType['id'] ?? ($caseType['@self']['id'] ?? ''));
		}

		return trim((string)$caseType);
	}//end caseTypeIdOf()
}//end class
