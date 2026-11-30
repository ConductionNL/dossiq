<?php

/**
 * Dossiq Portal Fee Controller
 *
 * The receiving end of the portal's "Pay {amount} now": portaliq forwards the
 * fee it declared for a form, with its signed `X-Portal-Subject` assertion,
 * to the endpoint action `payFee`. Public and CSRF-free because the caller is
 * portaliq's backend: the assertion is the only identity this route trusts.
 *
 * Order, fail-closed: verify (401), audience (403), then PortalFeePayment,
 * which refuses a session below `substantial` (403).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\PortalAssertionGate;
use OCA\Dossiq\Controller\Support\ReadsStringParams;
use OCA\Dossiq\Service\Money\PortalFeePayment;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The portal's pay action for a fee.
 *
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
 */
class PortalFeeController extends Controller {
	use ReadsStringParams;

	/**
	 * Constructor.
	 *
	 * @param string              $appName  The app name.
	 * @param IRequest            $request  The request.
	 * @param PortalAssertionGate $gate     Verifies the portal assertion.
	 * @param PortalFeePayment    $payments Raises the fee in shillinq.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PortalAssertionGate $gate,
		private readonly PortalFeePayment $payments,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Raise the fee on the resident's case and answer with shillinq's checkout.
	 *
	 * @return JSONResponse `{checkoutUrl, paymentIntentId, paymentRequestId}` (201), or a refusal.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#1-2
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: PortalAssertionGate::THROTTLE_ACTION)]
	public function pay(): JSONResponse {
		$holder = $this->holder();
		if ($holder instanceof JSONResponse) {
			return $holder;
		}

		$result = $this->payments->pay(
			holder: $holder,
			fee: [
				'reference' => ($this->stringParam(name: 'reference') ?? ''),
				'amount' => $this->amountParam(),
				'currency' => ($this->stringParam(name: 'currency') ?? ''),
				'description' => ($this->stringParam(name: 'description') ?? ''),
				'returnUrl' => ($this->stringParam(name: 'returnUrl') ?? ''),
				'intakeChannel' => ($this->stringParam(name: 'intakeChannel') ?? ''),
			],
		);

		return new JSONResponse($result['body'], $result['status']);
	}//end pay()

	/**
	 * The live payment state of the resident's own case, for the portal's return page.
	 *
	 * @return JSONResponse `{reference, paymentState, paymentStateCheckedAt}` (200), or a refusal.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#5-1
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: PortalAssertionGate::THROTTLE_ACTION)]
	public function status(): JSONResponse {
		$holder = $this->holder();
		if ($holder instanceof JSONResponse) {
			return $holder;
		}

		$result = $this->payments->status(holder: $holder, reference: ($this->stringParam(name: 'reference') ?? ''));

		return new JSONResponse($result['body'], $result['status']);
	}//end status()

	/**
	 * The resident behind the verified assertion, or the refusal (401, 403).
	 *
	 * @return array{subject: string, trust: string}|JSONResponse The asserted subject and trust.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-the-portal-reads-the-live-payment-state-of-the-residents-own-case-req-pfp-002
	 */
	private function holder(): array|JSONResponse {
		$claims = $this->gate->claimsFor(
			request: $this->request,
			audiences: PortalAssertionGate::RESIDENTS,
			throttleAction: PortalAssertionGate::THROTTLE_ACTION
		);
		if ($claims instanceof JSONResponse) {
			return $claims;
		}

		return ['subject' => (string)($claims['sub'] ?? ''), 'trust' => (string)($claims['trust'] ?? '')];
	}//end holder()

	/**
	 * The amount as sent: portaliq declares it as a decimal string, a number is read the same.
	 *
	 * @return string The amount, empty when it is neither.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function amountParam(): string {
		$value = $this->request->getParam('amount');
		if (is_int($value) === true || is_float($value) === true) {
			return number_format((float)$value, 2, '.', '');
		}

		return (string)($this->stringParam(name: 'amount') ?? '');
	}//end amountParam()
}//end class
