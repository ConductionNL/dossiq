<?php

/**
 * Dossiq Woo start-from listener
 *
 * A new Woo case that names an earlier one in `wooStartFrom` starts from that
 * request's configuration: its custodians, systems and terms land in a draft
 * search plan the handler completes and records (woo-request-corpus-collection,
 * REQ-WRC-005). It listens on OpenRegister's case creation, which is the one
 * path every case takes, whether the case page made it or WooRequestIntake
 * did, so there is no second create path.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/woo-request-corpus-collection/specs/woo-case-type/spec.md#requirement-a-new-request-starts-from-the-configuration-of-an-earlier-one-req-wrc-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\WooSearchPlansInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies an earlier Woo request's configuration into a new case.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/woo-request-corpus-collection/specs/woo-case-type/spec.md#requirement-a-new-request-starts-from-the-configuration-of-an-earlier-one-req-wrc-005
 */
class WooStartFromListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param WooSearchPlansInterface           $plans        Copies the configuration and writes the draft plan.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells a case from any other object.
	 * @param LoggerInterface          $logger       Logs a copy that could not be made.
	 */
	public function __construct(
		private readonly WooSearchPlansInterface $plans,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy the configuration when a new case names an earlier request.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/woo-request-corpus-collection/specs/woo-case-type/spec.md#requirement-a-new-request-starts-from-the-configuration-of-an-earlier-one-req-wrc-005
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$object = $this->payload(event: $event);
		if ($object === null) {
			return;
		}

		$from = trim((string)($object['wooStartFrom'] ?? ''));
		$self = (array)($object['@self'] ?? []);
		$caseId = trim((string)($object['id'] ?? ($object['uuid'] ?? ($self['id'] ?? ''))));
		if ($from === '' || $caseId === '' || $this->slugResolver->resolveFromPayload(payload: $object) !== 'case') {
			return;
		}

		try {
			if ($this->plans->startFrom(caseId: $caseId, from: $from) === null) {
				$this->logger->warning('Dossiq Woo: the earlier request has no configuration to start from', ['case' => $caseId, 'from' => $from]);
			}
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq Woo: the earlier request could not be copied', ['case' => $caseId, 'from' => $from, 'error' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The created object as an array, or null.
	 *
	 * @param ObjectCreatedEvent $event The event.
	 *
	 * @return array<string, mixed>|null The object.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EventObjectPayload is a stateless reader.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function payload(ObjectCreatedEvent $event): ?array {
		return (new EventObjectPayload())->fromValue(object: $event->getObject());
	}//end payload()
}//end class
