<?php

/**
 * Hands a public-law restriction to integriq's gateway when a decision is made.
 *
 * A case type may declare `publicRestrictionType`: its decisions register a
 * public-law restriction (WKPB) on the property the case is about. When a
 * decision is created on such a case, this listener asks integriq, through its
 * typed `GatewayDeliveryRequestedEvent`, to register that restriction against
 * each BAG address among the case's locations. dossiq declares and hands over;
 * it never dials a registry, and integriq's gateway decides whether anything is
 * sent (an incomplete request or an unresolvable property is refused there).
 *
 * Without integriq the event class is absent and nothing happens. A refusal or
 * a missing answer is logged; it never blocks the decision's save.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\Dossiq\Service\Cases\PublicRestrictionRequests;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Registers a declared public-law restriction through integriq on a new decision.
 *
 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
 *
 * @template-implements IEventListener<Event>
 */
class PublicRestrictionRegistrationListener implements IEventListener {

	use SavedObjectPayload;

	/**
	 * Integriq's typed gateway command, by name: integriq is optional at runtime.
	 *
	 * @var string
	 */
	public const DELIVERY_EVENT = 'OCA\Integriq\Event\GatewayDeliveryRequestedEvent';

	/**
	 * The gateway that registers a public-law restriction.
	 *
	 * @var string
	 */
	public const GATEWAY_ID = 'wkpb';

	/**
	 * The schema a decision is saved in.
	 *
	 * @var string
	 */
	private const DECISION_SCHEMA = 'decision';

	/**
	 * Constructor.
	 *
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Names the saved object's schema.
	 * @param PublicRestrictionRequests         $requests     Builds the requests a decision asks for.
	 * @param IEventDispatcher                  $dispatcher   Dispatches the gateway command.
	 * @param LoggerInterface                   $logger       Records what was not handed over.
	 */
	public function __construct(
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly PublicRestrictionRequests $requests,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Hand the restriction over when a decision is created on a declaring case type.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false || class_exists(self::DELIVERY_EVENT) === false) {
			return;
		}

		$decision = $this->savedObject(event: $event);
		if ($decision === null || $this->slugResolver->resolveFromPayload(payload: $decision) !== self::DECISION_SCHEMA) {
			return;
		}

		try {
			$this->handOver(decision: $decision);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a public-law restriction could not be handed to integriq',
				['decision' => (string)($decision['id'] ?? ''), 'exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Dispatch one gateway request per BAG address of the decision's case.
	 *
	 * @param array<string, mixed> $decision The saved decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-restriction-registration/spec.md#requirement-req-prr-001-a-decision-on-a-case-type-that-declares-a-restriction-is-handed-to-integriqs-gateway
	 */
	private function handOver(array $decision): void {
		$requests = $this->requests->forDecision(decision: $decision);
		if ($requests === null) {
			return;
		}

		$caseId = trim((string)($decision['case'] ?? ''));
		if ($requests === []) {
			$this->logger->warning(
				'Dossiq: the case type declares a public-law restriction, but the case has no BAG address; nothing was handed over',
				['case' => $caseId]
			);
			return;
		}

		$eventClass = self::DELIVERY_EVENT;
		foreach ($requests as $requestBody) {
			$request = new $eventClass(self::GATEWAY_ID, $requestBody, AppIdentity::APP_ID);
			$this->dispatcher->dispatchTyped($request);
			$this->report(request: $request, caseId: $caseId, reference: $requestBody['propertyReference']);
		}
	}//end handOver()

	/**
	 * Log what integriq did with one request.
	 *
	 * @param object $request   The dispatched gateway command.
	 * @param string $caseId    The case uuid.
	 * @param string $reference The property reference.
	 *
	 * @return void
	 */
	private function report(object $request, string $caseId, string $reference): void {
		$delivery = null;
		if (method_exists($request, 'getDelivery') === true) {
			$delivery = $request->getDelivery();
		}

		$context = ['case' => $caseId, 'property' => $reference];
		if (is_array($delivery) === true && ($delivery['delivered'] ?? false) === true) {
			$this->logger->info(
				'Dossiq: integriq registered a public-law restriction',
				$context + ['identifier' => (string)($delivery['identifier'] ?? '')]
			);
			return;
		}

		$refusal = null;
		if (method_exists($request, 'getRefusal') === true) {
			$refusal = $request->getRefusal();
		}

		$reason = (string)(($delivery['reason'] ?? null) ?? ($refusal['reason'] ?? 'integriq did not answer'));
		$this->logger->warning('Dossiq: a public-law restriction was not registered', $context + ['reason' => $reason]);
	}//end report()
}//end class
