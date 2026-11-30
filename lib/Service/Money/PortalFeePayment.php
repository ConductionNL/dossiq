<?php

/**
 * Dossiq PortalFeePayment
 *
 * The pay action behind a portal fee. Portaliq forwards the fee it declared
 * for a form (`{reference, amount, currency, description, returnUrl}`, built
 * on its server, never by the browser) with the resident's signed subject;
 * this finds the resident's own case by that reference, asks shillinq to
 * raise a `leges` payment request on it and hands back shillinq's checkout.
 *
 * The same resident's portal reads the fee's state live through `status()`
 * (action `feeStatus`) on the page the payer returns to, so "paid" shows
 * without waiting for the hourly projection (coordinator 29 Nov 2026).
 *
 * NOTHING HERE OWNS MONEY (REQ-DQM-001, REQ-DQM-004). The request, its
 * checkout link and its state are shillinq's; the case's `paymentState` is
 * projected from shillinq as for every other request. Dossiq stores nothing.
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

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Raises the fee of a resident's case in shillinq and returns its checkout.
 *
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
 */
class PortalFeePayment {

	/**
	 * The kind of payment request a portal fee is.
	 *
	 * @var string
	 */
	public const REQUEST_TYPE = 'leges';

	/**
	 * The case payment states that leave nothing to pay.
	 *
	 * @var array<int, string>
	 */
	private const SETTLED = [CasePaymentState::PAID, CasePaymentState::WAIVED];

	/**
	 * The levels of assurance that may pay: a fee requires `substantial`.
	 *
	 * @var array<int, string>
	 */
	private const TRUST = ['substantial', 'high'];

	/**
	 * A decimal amount with a point, at most two decimals.
	 *
	 * @var string
	 */
	private const AMOUNT = '/^\d{1,9}(\.\d{1,2})?$/';

	/**
	 * The longest description passed on.
	 *
	 * @var int
	 */
	private const DESCRIPTION_MAX = 255;

	/**
	 * The longest reference looked up for a fee's state.
	 *
	 * @var int
	 */
	private const REFERENCE_MAX = 255;

	/**
	 * The longest return address passed on.
	 *
	 * @var int
	 */
	private const RETURN_URL_MAX = 2048;

	/**
	 * Constructor.
	 *
	 * @param PortalFeeCases    $cases    Finds the resident's own case.
	 * @param CasePaymentReader $payments Gives shillinq's payment leaf and reads a case's state.
	 * @param LoggerInterface   $logger   Records why a fee could not be raised.
	 */
	public function __construct(
		private readonly PortalFeeCases $cases,
		private readonly CasePaymentReader $payments,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Raise the fee on the subject's case and answer with its checkout.
	 *
	 * @param array{subject: string, trust: string} $holder Who pays: the asserted subject and their level of assurance.
	 * @param array<string, mixed>                  $fee    The forwarded body: reference, amount, currency, description.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	public function pay(array $holder, array $fee): array {
		if (in_array((string)($holder['trust'] ?? ''), self::TRUST, true) === false) {
			return self::answer(status: 403, error: 'forbidden');
		}

		$asked = $this->feeOf(fee: $fee);
		if ($asked === null) {
			return self::answer(status: 400, error: 'invalid');
		}

		try {
			$case = $this->cases->ownCase(subjectRef: (string)($holder['subject'] ?? ''), reference: $asked['reference']);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the case a resident asks to pay for could not be read', ['exception' => $e]);
			return self::answer(status: 503, error: 'payment_unavailable');
		}

		if ($case === null || (string)($case['id'] ?? '') === '') {
			return self::answer(status: 404, error: 'not_found');
		}

		if (in_array((string)($case['paymentState'] ?? ''), self::SETTLED, true) === true) {
			return self::answer(status: 409, error: 'nothing_to_pay');
		}

		return $this->raise(case: $case, asked: $asked);
	}//end pay()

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
	 * The fee as asked, or null when it cannot be raised as sent.
	 *
	 * @param array<string, mixed> $fee The forwarded body.
	 *
	 * @return array{reference: string, amount: string, currency: string, description: string, returnUrl: string, intakeChannel: string}|null
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#1-2
	 */
	private function feeOf(array $fee): ?array {
		$reference = trim((string)($fee['reference'] ?? ''));
		$amount    = trim((string)($fee['amount'] ?? ''));
		$currency  = strtoupper(trim((string)($fee['currency'] ?? 'EUR')));
		if ($reference === '' || preg_match(self::AMOUNT, $amount) !== 1 || (float)$amount <= 0.0
			|| preg_match('/^[A-Z]{3}$/', $currency) !== 1
		) {
			return null;
		}

		return [
			'reference' => $reference,
			'amount' => $amount,
			'currency' => $currency,
			'description' => mb_substr(trim((string)($fee['description'] ?? '')), 0, self::DESCRIPTION_MAX),
			'returnUrl' => self::returnUrlOf(value: $fee['returnUrl'] ?? ''),
			'intakeChannel' => self::intakeChannelOf(value: $fee['intakeChannel'] ?? ''),
		];
	}//end feeOf()

	/**
	 * The intake channel the portal names when the amount is the case type's
	 * own fee: only `portal` is passed on, so shillinq prices the leges from a
	 * published fee schedule for the portal (REQ-FEE-01, shillinq REQ-FPCR-002).
	 * Anything else is dropped and the amount is raised as sent.
	 *
	 * @param mixed $value The `intakeChannel` portaliq sent.
	 *
	 * @return string `portal` or ''.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-types-fee-is-published-in-shillinq-per-intake-channel-req-fee-01
	 */
	private static function intakeChannelOf(mixed $value): string {
		if (is_string($value) === true && trim($value) === 'portal') {
			return 'portal';
		}

		return '';
	}//end intakeChannelOf()

	/**
	 * The portal's return address, passed on to shillinq as given; shillinq
	 * uses it only on this instance's own origin (REQ-PFP-001, REQ-RPL-008).
	 * Anything that is not a short string is dropped.
	 *
	 * @param mixed $value The `returnUrl` portaliq sent.
	 *
	 * @return string The trimmed address, or ''.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#1-2
	 */
	private static function returnUrlOf(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		$value = trim($value);
		if (strlen($value) > self::RETURN_URL_MAX || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
			return '';
		}

		return $value;
	}//end returnUrlOf()

	/**
	 * Ask shillinq for the request and its checkout.
	 *
	 * @param array<string, mixed>                                                            $case  The resident's case.
	 * @param array{reference: string, amount: string, currency: string, description: string, returnUrl: string, intakeChannel: string} $asked The fee.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function raise(array $case, array $asked): array {
		$leaf = $this->payments->paymentLeaf();
		if ($leaf === null || method_exists($leaf, 'createAsApp') === false) {
			$this->logger->info('Dossiq: a portal fee was not raised: no finance app', ['case' => $case['id']]);
			return self::answer(status: 503, error: 'payment_unavailable');
		}

		try {
			$created = $leaf->createAsApp(
				AppIdentity::APP_ID,
				CasePaymentReader::CASE_REGISTER,
				CasePaymentReader::CASE_SCHEMA,
				(string)$case['id'],
				$this->requestOf(case: $case, asked: $asked)
			);
		} catch (InvalidArgumentException $e) {
			// Shillinq refuses the request itself, most often because a
			// pending leges request already stands on the case.
			$this->logger->info('Dossiq: shillinq refused a portal fee', ['case' => $case['id'], 'reason' => $e->getMessage()]);
			return self::answer(status: 409, error: 'payment_pending');
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: a portal fee could not be raised', ['case' => $case['id'], 'exception' => $e]);
			return self::answer(status: 503, error: 'payment_unavailable');
		}

		return $this->checkoutOf(created: (array)$created, caseId: (string)$case['id']);
	}//end raise()

	/**
	 * The payment request shillinq raises on the case.
	 *
	 * @param array<string, mixed>                                                            $case  The resident's case.
	 * @param array{reference: string, amount: string, currency: string, description: string, returnUrl: string, intakeChannel: string} $asked The fee.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#1-2
	 */
	private function requestOf(array $case, array $asked): array {
		$description = $asked['description'];
		if ($description === '') {
			$description = trim('Leges ' . (string)($case['identifier'] ?? $asked['reference']));
		}

		$request = [
			'requestType' => self::REQUEST_TYPE,
			'amount' => (float)$asked['amount'],
			'currency' => $asked['currency'],
			'description' => $description,
			'subjectType' => 'case',
			'returnUrl' => $asked['returnUrl'],
		];
		if ($asked['intakeChannel'] !== '') {
			// Shillinq charges the schedule's amount for this channel where
			// one is published; the amount sent is the default (REQ-FEE-01).
			$request['intakeChannel'] = $asked['intakeChannel'];
		}

		return $request;
	}//end requestOf()

	/**
	 * The checkout shillinq gave the request, or 503 when it gave none.
	 *
	 * @param array<string, mixed> $created The created request.
	 * @param string               $caseId  The case, for the log.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function checkoutOf(array $created, string $caseId): array {
		$checkout = trim((string)($created['paymentLink'] ?? ''));
		$intent   = trim((string)($created['paymentIntentId'] ?? ''));
		if ($checkout === '' || $intent === '') {
			// The request stands and a handler sees it on the case; only the
			// online payment is not there (no live payment provider).
			$this->logger->info('Dossiq: a portal fee was raised without a checkout link', ['case' => $caseId, 'request' => ($created['id'] ?? '')]);
			return self::answer(status: 503, error: 'payment_unavailable');
		}

		return [
			'status' => 201,
			'body' => [
				'checkoutUrl' => $checkout,
				'paymentIntentId' => $intent,
				'paymentRequestId' => (string)($created['id'] ?? ''),
			],
		];
	}//end checkoutOf()

	/**
	 * A refusal.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $error  The error code.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private static function answer(int $status, string $error): array {
		return ['status' => $status, 'body' => ['error' => $error]];
	}//end answer()
}//end class
