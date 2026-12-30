<?php

/**
 * Asking shillinq what this case owes, and taking no for an answer.
 *
 * 🔑 THE READ GOES THROUGH SHILLINQ'S OWN LEAF (ADR-022, ADR-011). The payment
 * requests raised on a case are shillinq objects, and the state a handler
 * reads is derived by shillinq from the provider state and the counter
 * settlements together. So this class calls
 * `PaymentRequestLeafProvider::list()` and maps its answer, rather than
 * querying shillinq's register behind its back and re-deriving the maths. A
 * second derivation is a second answer, and money with two answers is the
 * failure this whole change is about.
 *
 * 🔴 THE LOOKUP IS RUNTIME AND DUCK-TYPED, LIKE EVERY OTHER CROSS-APP SEAM
 * HERE (ADR-083). shillinq is an optional runtime dependency: naming its class
 * in a constructor signature would make dossiq uninstallable without it. Every
 * way the seam can fail — the app absent, the class renamed, the call throwing
 * — lands on ONE answer, `stale`, and never on "nothing is owed". Those two
 * are opposite facts and they must never be the same bytes.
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
 * @spec openspec/specs/financial-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CasePaymentReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Reads a case's payment state from shillinq, or says it could not.
 *
 * @spec openspec/specs/financial-integration/spec.md
 */
class CasePaymentReader implements CasePaymentReaderInterface {

	/**
	 * The register and schema shillinq's leaf identifies a dossiq case by.
	 *
	 * The leaf keys its requests on `{register, schema, id}`, so these two
	 * literals are how a payment request finds its way back to a case. They
	 * are dossiq's own register and schema slug, frozen the way every stored
	 * literal is frozen: changing them orphans every request already raised.
	 *
	 * @var string
	 */
	public const CASE_REGISTER = 'dossiq';
	public const CASE_SCHEMA = 'case';

	/**
	 * Every spelling of shillinq's payment leaf, newest first.
	 *
	 * ONE SPELLING, because shillinq has only ever published one. The list is
	 * a list so a genuine second spelling has somewhere to go, not because a
	 * second one is expected: a `class_exists()` on a name the other app never
	 * published is dead code pretending to be a fallback.
	 *
	 * @var array<int, string>
	 */
	private const LEAF_CLASSES = [
		'\\OCA\\Shillinq\\Integration\\PaymentRequestLeafProvider',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager Nextcloud's app manager, for the installed check.
	 * @param ContainerInterface $container The server container, for the runtime lookup.
	 * @param ITimeFactory $time The clock, so a test can say when "now" is.
	 * @param CasePaymentState $states The state vocabulary.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly ITimeFactory $time,
		private readonly CasePaymentState $states,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The payment state of one case, and when it was read.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{paymentState: string, paymentStateCheckedAt: string} The projection.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-the-payment-state-is-on-the-case-and-read-from-shillinq-req-fee-02
	 */
	#[Override]
	public function stateOf(string $caseId): array {
		$now = $this->time->getDateTime()->format('c');

		if ($caseId === '') {
			return $this->states->projection(state: CasePaymentState::STALE, checkedAt: $now);
		}

		$leaf = $this->paymentLeaf();
		if ($leaf === null) {
			// Shillinq is not installed, or does not publish the leaf this app
			// knows how to read. NOT "nothing is owed": a gemeente that
			// disabled the money app has not waived its leges.
			return $this->states->projection(state: CasePaymentState::STALE, checkedAt: $now);
		}

		return $this->readState(leaf: $leaf, read: ['caseId' => $caseId, 'now' => $now]);
	}//end stateOf()

	/**
	 * The leaf's envelope of the requests on the case.
	 *
	 * Read as dossiq itself where shillinq offers it (`listAsApp`, REQ-SOPR-012):
	 * the requests dossiq raises with `createAsApp` are written as the system,
	 * so the resident's portal (no user) and the projection job (a service
	 * account outside the request's organisation) do not see them under their
	 * own rights and would read `notRequired` for a paid case. Where dossiq is
	 * not granted `payment.request` (403), or shillinq is older, the read
	 * falls back to the caller's own rights as before.
	 *
	 * @param object $leaf   The leaf provider.
	 * @param string $caseId The case uuid.
	 *
	 * @return mixed The envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-2
	 */
	private function requestsOf(object $leaf, string $caseId): mixed {
		if (method_exists($leaf, 'listAsApp') === true) {
			try {
				return $leaf->listAsApp(AppIdentity::APP_ID, self::CASE_REGISTER, self::CASE_SCHEMA, $caseId);
			} catch (RuntimeException $e) {
				if (str_starts_with($e->getMessage(), '403') === false) {
					throw $e;
				}
			}
		}

		return $leaf->list(new ObjectRef(register: self::CASE_REGISTER, schema: self::CASE_SCHEMA, id: $caseId));
	}//end requestsOf()

	/**
	 * The case's payment state as the leaf lists it, stale when it cannot be read.
	 *
	 * @param object $leaf   The leaf provider.
	 * @param array{caseId: string, now: string} $read The case uuid and when it is read.
	 *
	 * @return array{paymentState: string, paymentStateCheckedAt: string} The projection.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-the-payment-state-is-on-the-case-and-read-from-shillinq-req-fee-02
	 */
	private function readState(object $leaf, array $read): array {
		['caseId' => $caseId, 'now' => $now] = $read;
		try {
			$answer = $this->requestsOf(leaf: $leaf, caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the payment state of a case could not be read from shillinq',
				['exception' => $e, 'caseId' => $caseId],
			);

			return $this->states->projection(state: CasePaymentState::STALE, checkedAt: $now);
		}

		return $this->stateOfAnswer(answer: $answer, now: $now);
	}//end readState()

	/**
	 * The payment state of the leaf's answer, stale when it holds no items.
	 *
	 * @param mixed  $answer What the leaf listed.
	 * @param string $now    When it is read.
	 *
	 * @return array{paymentState: string, paymentStateCheckedAt: string} The projection.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-the-payment-state-is-on-the-case-and-read-from-shillinq-req-fee-02
	 */
	private function stateOfAnswer($answer, string $now): array {
		$items = ($answer['items'] ?? null);
		if (is_array($items) === false) {
			// An envelope without items is a shape this app does not know how
			// to read, which is a failure to answer rather than an answer of
			// none.
			return $this->states->projection(state: CasePaymentState::STALE, checkedAt: $now);
		}

		return $this->states->projection(
			state: $this->states->fromRequests(requests: $items),
			checkedAt: $now,
		);
	}//end stateOfAnswer()

	/**
	 * shillinq's payment leaf, or null when it cannot be had. ForfeitInvoiceRaiser
	 * raises a request through it too.
	 *
	 * @return object|null The leaf provider.
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
	 */
	public function paymentLeaf(): ?object {
		if ($this->appManager->isInstalled(self::MONEY_APP) === false) {
			return null;
		}

		foreach (self::LEAF_CLASSES as $class) {
			$leaf = $this->leafOf(class: $class);
			if ($leaf !== false) {
				return $leaf;
			}
		}

		return null;
	}//end paymentLeaf()

	/**
	 * The leaf one candidate class resolves to, or false when it is absent, fails to resolve or cannot list.
	 *
	 * @param string $class The candidate leaf class.
	 *
	 * @return object|false
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
	 */
	private function leafOf(string $class): object|false {
		if (class_exists($class) === false) {
			return false;
		}

		$leaf = $this->resolved(class: $class);
		if ($leaf !== false && method_exists($leaf, 'list') === true) {
			return $leaf;
		}

		return false;
	}//end leafOf()

	/**
	 * The object the container resolves a class to, or false when it fails (logged) or answers no object.
	 *
	 * @param string $class The class.
	 *
	 * @return object|false
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
	 */
	private function resolved(string $class): object|false {
		try {
			$leaf = $this->container->get(ltrim($class, '\\'));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: shillinq is installed but its payment leaf could not be resolved',
				['exception' => $e, 'class' => $class],
			);

			return false;
		}

		if (is_object($leaf) === false) {
			return false;
		}

		return $leaf;
	}//end resolved()
}//end class
