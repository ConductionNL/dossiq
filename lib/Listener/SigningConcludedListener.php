<?php

/**
 * Dossiq Signing Concluded Listener
 *
 * Hears how filinq concluded a signing request dossiq raised (filinq's
 * SigningConcludedEvent) and records it on the decision the request was for.
 * Filinq concludes every request it took: signed, declined, cancelled, or
 * expired once its deadline passes, so a decision waiting on a signature
 * always hears an end.
 *
 * Filinq's event is named by string, registered by name in
 * CrossAppListenerRegistrar, and read through its getters; only conclusions
 * dossiq asked for (source app dossiq) are taken.
 *
 * A CONCLUSION IS A SYSTEM EVENT, so it is always recorded as dossiq's
 * background service account (decision 242), never as whoever happened to be
 * signed in: the signer may not be allowed to write the decision, and filinq's
 * expiry runs with nobody signed in. With no usable service account the
 * conclusion is NOT written (no `_rbac: false`, no admin fallback). The
 * decision then still reads `signing.state: requested`, the nearest state it
 * can show without a write, and an error naming the decision and the signing
 * request is logged so the conclusion can be reconciled by hand.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCA\Dossiq\Service\Signing\SigningConclusion;
use OCA\Dossiq\Service\Signing\SigningConclusionRecorder;
use OCA\Filinq\Event\SigningConcludedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Records filinq's signing conclusion on the decision that asked for it.
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
 *
 * @template-implements IEventListener<Event>
 */
class SigningConcludedListener implements IEventListener {
	/**
	 * Filinq's conclusion event.
	 */
	public const EVENT = 'OCA\\Filinq\\Event\\SigningConcludedEvent';

	/**
	 * Constructor.
	 *
	 * @param SigningConclusionRecorder $recorder Records the conclusion on the decision.
	 * @param BackgroundServiceAccount $serviceAccount The identity every conclusion is written as.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly SigningConclusionRecorder $recorder,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a conclusion of a request dossiq raised.
	 *
	 * @param Event $event Filinq's SigningConcludedEvent; any other event is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	#[Override]
	public function handle(Event $event): void {
		// `instanceof` autoloads nothing: without filinq it is simply false.
		if (($event instanceof SigningConcludedEvent) === false) {
			return;
		}

		$ids = $this->idsOf(event: $event);
		if ($ids === null) {
			return;
		}

		if ($this->record(event: $event, ids: $ids) === false) {
			$this->logger->info(
				'Dossiq: a signing conclusion for a request no decision waits on was ignored',
				$ids
			);
		}
	}//end handle()

	/**
	 * The decision and signing request a conclusion names, when dossiq raised it.
	 *
	 * @param SigningConcludedEvent $event Filinq's conclusion.
	 *
	 * @return array{decision: string, signingRequest: string}|null The ids, or null for another app's or an incomplete conclusion.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	private function idsOf(SigningConcludedEvent $event): ?array {
		if ($event->getSourceApp() !== Application::APP_ID) {
			return null;
		}

		$ids = ['decision' => (string)($event->getSubjectId() ?? ''), 'signingRequest' => $event->getSigningRequestId()];
		if ($ids['decision'] === '' || $ids['signingRequest'] === '') {
			return null;
		}

		return $ids;
	}//end idsOf()

	/**
	 * Record the conclusion as the background service account.
	 *
	 * @param SigningConcludedEvent                           $event The conclusion.
	 * @param array{decision: string, signingRequest: string} $ids   The decision and the signing request.
	 *
	 * @return bool|null True when a decision took it, false when none waited on it, null when it could not be recorded.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	private function record(SigningConcludedEvent $event, array $ids): ?bool {
		try {
			return $this->serviceAccount->runAs(
				operation: fn (): bool => $this->recorder->record(conclusion: $this->conclusionOf(event: $event, ids: $ids))
			) === true;
		} catch (ServiceAccountUnavailableException $e) {
			// The account's own refusal already told the administrators; this
			// line names what is left to reconcile.
			$this->logger->error(
				'Dossiq: a signing conclusion was not recorded, because the background service account is not usable; the decision still reads requested',
				$ids + ['status' => $event->getStatus(), 'error' => $e->getMessage()]
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: a signing conclusion could not be recorded', $ids + ['error' => $e->getMessage()]);
		}

		return null;
	}//end record()

	/**
	 * The conclusion to record, from Filinq's event.
	 *
	 * @param SigningConcludedEvent                           $event The conclusion.
	 * @param array{decision: string, signingRequest: string} $ids   The decision and the signing request.
	 *
	 * @return SigningConclusion The conclusion.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	private function conclusionOf(SigningConcludedEvent $event, array $ids): SigningConclusion {
		return new SigningConclusion(
			decisionId: $ids['decision'],
			requestId: $ids['signingRequest'],
			status: $event->getStatus(),
			signedDocumentRef: $event->getSignedDocumentRef(),
			signedAt: $event->getSignedAt(),
		);
	}//end conclusionOf()
}//end class
