<?php

/**
 * Dossiq: a created case adds a `case_created` billing event.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\Dossiq\Service\Support\AfterCommit;
use OCA\Dossiq\Service\TenantBillingService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Emits one `case_created` billing event for each case that was created.
 *
 * It listens to the post-persist create event, so a create that is refused or
 * fails never reaches it, and it writes once the case's own write has committed.
 *
 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
 *
 * @template-implements IEventListener<Event>
 */
class CaseCreatedBillingListener implements IEventListener {

	/**
	 * The billing event type a created case adds.
	 *
	 * @var string
	 */
	public const EVENT_TYPE = 'case_created';

	/**
	 * Constructor.
	 *
	 * @param TenantBillingService              $billing      Writes the billing event.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Schema id-to-slug resolver.
	 * @param LoggerInterface                   $logger       Records an event that could not be written.
	 * @param AfterCommit                       $afterCommit  Runs the write once the case's own write has committed.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	public function __construct(
		private readonly TenantBillingService $billing,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly LoggerInterface $logger,
		private readonly AfterCommit $afterCommit = new AfterCommit(),
	) {
	}//end __construct()

	/**
	 * Add the billing event for a newly created case; any other event is not this listener's.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	#[Override]
	public function handle(Event $event): void {
		$payload  = $this->createdPayload(event: $event);
		$tenantId = '';
		if ($payload !== null && $this->isCase(payload: $payload) === true) {
			$tenantId = $this->tenantOf(payload: $payload);
		}

		if ($tenantId !== '') {
			$this->afterCommit->run(fn () => $this->emit(tenantId: $tenantId));
		}
	}//end handle()

	/**
	 * The payload of a created object, or null for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	private function createdPayload(Event $event): ?array {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return null;
		}

		return (new EventObjectPayload())->payloadOf(event: $event);
	}//end createdPayload()

	/**
	 * Whether the created object is a case.
	 *
	 * @param array<string, mixed> $payload The created object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	private function isCase(array $payload): bool {
		return $this->slugResolver->resolveFromPayload(payload: $payload) === 'case';
	}//end isCase()

	/**
	 * The organisation a case belongs to, which is its tenant.
	 *
	 * @param array<string, mixed> $payload The case payload.
	 *
	 * @return string The tenant id, or an empty string when the case names none.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	private function tenantOf(array $payload): string {
		$self = ($payload['@self'] ?? []);
		if (is_array($self) === true && trim((string)($self['organisation'] ?? '')) !== '') {
			return trim((string)$self['organisation']);
		}

		return trim((string)($payload['organisation'] ?? ''));
	}//end tenantOf()

	/**
	 * Write the event; a failure is logged and never reaches the case's create.
	 *
	 * @param string $tenantId The tenant the case belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	private function emit(string $tenantId): void {
		try {
			$this->billing->emitEvent(tenantId: $tenantId, eventType: self::EVENT_TYPE);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq billing: a created case did not add its billing event',
				['tenant' => $tenantId, 'exception' => $e->getMessage()]
			);
		}
	}//end emit()
}//end class
