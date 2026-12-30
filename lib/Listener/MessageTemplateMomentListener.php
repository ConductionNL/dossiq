<?php

/**
 * Queues the message templates of the moments a case save reached.
 *
 * After a case is saved (ObjectUpdatedEvent), {@see MessageMoments} says which
 * message moments the save reached (a status change, a decision, the close),
 * and each is handed to {@see MessageMomentJob}, which sends the case type's
 * templates on that moment. Listening after the save and sending from a job
 * means a mail can never hold up or roll back the case; every failure here is
 * a log line.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\MessageMomentJob;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Service\Notification\MessageMoments;
use OCA\Dossiq\Listener\Support\QuietWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Hands each message moment a case save reached to the job that sends it.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */
class MessageTemplateMomentListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells a case from any other object.
	 * @param CaseTypeReaderInterface           $caseTypes    Whether a status closes the case.
	 * @param IJobList                          $jobList      Queues the sending.
	 * @param LoggerInterface                   $logger       The logger.
	 * @param MessageMoments                    $moments      Reads the moments a save reached.
	 */
	public function __construct(
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly CaseTypeReaderInterface $caseTypes,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly MessageMoments $moments = new MessageMoments(),
	) {
	}//end __construct()

	/**
	 * Queue the moments this case save reached.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	#[Override]
	public function handle(Event $event): void {
		// A resync replays moments that were reached elsewhere; nobody is written to about them.
		if (($event instanceof ObjectUpdatedEvent) === false || (new QuietWrite())->silences(event: $event) === true) {
			return;
		}

		try {
			$this->queue(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the messages of a case save could not be queued; the case itself is saved', ['error' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * Queue one job per reached moment.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return void
	 */
	private function queue(ObjectUpdatedEvent $event): void {
		$case = $this->payload(entity: $event->getNewObject());
		if ($case === null || $this->slugResolver->resolveFromPayload(payload: $case) !== 'case') {
			return;
		}

		$caseId = (string)($case['id'] ?? ($case['uuid'] ?? ''));
		$old = $event->getOldObject();
		$before = [];
		if ($old !== null) {
			$before = ($this->payload(entity: $old) ?? []);
		}

		if ($caseId === '' || $before === []) {
			return;
		}

		$isFinal = fn (string $statusTypeId): bool => $this->caseTypes->isFinalStatus(statusTypeId: $statusTypeId);
		foreach ($this->moments->reached(after: $case, before: $before, isFinal: $isFinal) as $reached) {
			$this->jobList->add(
				MessageMomentJob::class,
				['caseId' => $caseId, 'moment' => $reached['moment'], 'occurrence' => $reached['occurrence']]
			);
		}
	}//end queue()

	/**
	 * An object as an array, or null when it cannot be read.
	 *
	 * @param ObjectEntity $entity The object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function payload(ObjectEntity $entity): ?array {
		try {
			return $entity->jsonSerialize();
		} catch (Throwable $e) {
			return null;
		}
	}//end payload()
}//end class
