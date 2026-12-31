<?php

/**
 * Dossiq acknowledgement-on-create listener.
 *
 * The trigger the ontvangstbevestiging never had. It observes the same
 * OpenRegister `ObjectCreatedEvent` on the `case` schema that
 * {@see DeadlineCaseCreatedListener} already watches, and queues the
 * acknowledgement of receipt for a case that owes one.
 *
 * WHY A LISTENER AND NOT A WORKFLOW STEP. Awb 4:3a owes a confirmation to every
 * electronically submitted message. Drawn as a step in a process, every case
 * type has to remember it, and a case type that forgets breaks a statutory duty
 * with nothing to say so. Hung off creation, the duty is a property of
 * receiving something, which is what it is.
 *
 * WHY IT QUEUES AND SENDS NOTHING ITSELF. Creating a case must not fail because
 * a mail server is down. A duty deferred by four minutes is met; a case that
 * failed to be created is not. So this decides only that a case was created and
 * hands the rest to {@see AcknowledgementDispatchJob}, which runs off the
 * request and records both outcomes on the case.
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
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Service\Intake\ReceiptMoment;
use OCA\Dossiq\Listener\Support\QuietWrite;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Queues the acknowledgement of receipt for a freshly created case.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */
class AcknowledgementOnCreateListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IJobList                 $jobList      The background job list.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Schema id-to-slug resolver.
	 * @param LoggerInterface          $logger       The logger.
	 * @param ReceiptMoment            $receipt      Tells a receipt from a draft save.
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly LoggerInterface $logger,
		private readonly ReceiptMoment $receipt = new ReceiptMoment(),
	) {
	}//end __construct()

	/**
	 * Handle a case-created event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	#[Override]
	public function handle(Event $event): void {
		$payload = $this->receivedCase(event: $event);
		if ($payload === null) {
			return;
		}

		$caseId = (string)($payload['id'] ?? ($payload['uuid'] ?? ''));
		if ($caseId === '') {
			$this->logger->warning(
				'Dossiq acknowledgement: a case was created without an id, so receipt cannot be confirmed'
			);

			return;
		}

		$this->jobList->add(AcknowledgementDispatchJob::class, ['caseId' => $caseId, 'attempt' => 1]);
	}//end handle()

	/**
	 * The created or sent case this event confirms receipt of, or null when it owes no confirmation.
	 *
	 * @param Event $event The event.
	 *
	 * @return array<string, mixed>|null The case payload.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	private function receivedCase(Event $event): ?array {
		// A case a resync re-imports was received long ago; it owes nobody a confirmation now.
		if ((new QuietWrite())->silences(event: $event) === true) {
			return null;
		}

		// A receipt is the create of a case that is not a draft, or the moment
		// a draft is sent (decision 180). A draft owes nobody a confirmation.
		$payload = $this->receipt->receivedObject(event: $event, for: self::class);
		if ($payload === null) {
			return null;
		}

		// 🔴 THE SCHEMA GUARD RESOLVES, IT DOES NOT READ. The payload carries
		// the schema as an ID and `@self` has no `schemaSlug` key, so reading
		// either straight off the payload short-circuits this guard on EVERY
		// object. That is precisely how the sibling deadline listener bound no
		// term for months, quietly. Resolution goes through the shared
		// resolver, which is also what the unit tests drive.
		if ($this->slugResolver->resolveFromPayload(payload: $payload) !== 'case') {
			return null;
		}

		return $payload;
	}//end receivedCase()
}//end class
