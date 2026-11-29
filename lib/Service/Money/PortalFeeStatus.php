<?php

/**
 * Dossiq PortalFeeStatus
 *
 * The payment state of a resident's own case, read live from shillinq for
 * the portal's return page. Portaliq asks it through the endpoint action
 * `feeStatus` with the reference it showed and the resident's signed
 * subject; this finds that case (only when it is the subject's own) and
 * answers what `CasePaymentReader::stateOf()` reads from shillinq's leaf,
 * the same read the payment gate makes.
 *
 * NOTHING IS STORED (REQ-DQM-001). The stored `paymentState` on the case is
 * the hourly projection for lists; this answer is the live one, so a payer
 * who comes back from the checkout sees "paid" at once, with no system scope
 * and no cron.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers the live payment state of the subject's own case.
 *
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
 */
class PortalFeeStatus {

	/**
	 * The levels of assurance that may read a fee's state: the same as may pay it.
	 *
	 * @var array<int, string>
	 */
	private const TRUST = ['substantial', 'high'];

	/**
	 * The longest reference looked up.
	 *
	 * @var int
	 */
	private const REFERENCE_MAX = 255;

	/**
	 * Constructor.
	 *
	 * @param PortalFeeCases    $cases    Finds the resident's own case.
	 * @param CasePaymentReader $payments Reads the state from shillinq.
	 * @param LoggerInterface   $logger   Records why a case could not be read.
	 */
	public function __construct(
		private readonly PortalFeeCases $cases,
		private readonly CasePaymentReader $payments,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The live payment state of the subject's case with this reference.
	 *
	 * @param array{subject: string, trust: string} $holder    Who asks: the asserted subject and their level of assurance.
	 * @param string                                $reference The reference the resident was shown.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#5-1
	 */
	public function status(array $holder, string $reference): array {
		if (in_array((string)($holder['trust'] ?? ''), self::TRUST, true) === false) {
			return self::answer(status: 403, error: 'forbidden');
		}

		$reference = trim($reference);
		if ($reference === '' || mb_strlen($reference) > self::REFERENCE_MAX) {
			return self::answer(status: 400, error: 'invalid');
		}

		try {
			$case = $this->cases->ownCase(subjectRef: (string)($holder['subject'] ?? ''), reference: $reference);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the case a resident asks the fee state of could not be read', ['exception' => $e]);
			return self::answer(status: 503, error: 'payment_unavailable');
		}

		$caseId = (string)($case['id'] ?? '');
		if ($caseId === '') {
			return self::answer(status: 404, error: 'not_found');
		}

		$state = $this->payments->stateOf(caseId: $caseId);

		return [
			'status' => 200,
			'body' => [
				'reference' => (string)($case['identifier'] ?? $reference),
				'paymentState' => $state['paymentState'],
				'paymentStateCheckedAt' => $state['paymentStateCheckedAt'],
			],
		];
	}//end status()

	/**
	 * A refusal.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $error  The error code.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
	 */
	private static function answer(int $status, string $error): array {
		return ['status' => $status, 'body' => ['error' => $error]];
	}//end answer()
}//end class
