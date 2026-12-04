<?php

/**
 * Queues the grants of a case after a private record of it was written.
 *
 * A case type that keeps records private to the case (reviewerAccess) relies on
 * per-object read grants: the assignee and the reviewers read a record because
 * CaseReviewerAccess shared it with them. dossiq's own writers reconcile those
 * grants right after they create a record. A record written any other way, an
 * example set or an import through OpenRegister, got no grants, so the case's
 * own handler could not read it: the Zuiddrecht set's Woo assessments were
 * invisible to the handler and the Woo decision counted none of them.
 *
 * This listener closes that path for every writer. It is cheap on purpose: it
 * looks only at an object whose schema is private and that names a case it did
 * not name before (created, or its case filled in or changed by an update, which
 * is how an example set fills its references), and queues one reconcile job per
 * case, which is idempotent.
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
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\CaseRecordGrantsJob;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues one grants reconcile per case for private case records created outside dossiq's writers.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */
class CaseRecordGrantsListener implements IEventListener {

	/**
	 * The fields a case type's reviewerAccess names as the record's case.
	 *
	 * @var array<int, string>
	 */
	public const CASE_FIELDS = ['case', 'caseRef'];

	/**
	 * The scope a schema declares when its objects answer to their owner and grants.
	 *
	 * @var string
	 */
	private const PRIVATE_SCOPE = 'private';

	/**
	 * Whether a schema id is private, memoised for this process.
	 *
	 * @var array<string, bool>
	 */
	private array $privateSchemas = [];

	/**
	 * Constructor.
	 *
	 * @param IJobList           $jobList   Queues the reconcile.
	 * @param ContainerInterface $container Reaches OpenRegister's schema mapper.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the case's reconcile when a private record came to name it.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
	 */
	public function handle(Event $event): void {
		try {
			if (($event instanceof ObjectCreatedEvent) === true) {
				$this->consider(new: $event->getObject(), old: null);
				return;
			}

			if (($event instanceof ObjectUpdatedEvent) === true) {
				$this->consider(new: $event->getNewObject(), old: $event->getOldObject());
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq reviewer access: the grants of a written record could not be queued; the record is saved',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Queue the reconcile when the record names a case it did not name before.
	 *
	 * @param ObjectEntity|null $new The record as saved.
	 * @param ObjectEntity|null $old The record before the save, or null for a create.
	 *
	 * @return void
	 */
	private function consider(?ObjectEntity $new, ?ObjectEntity $old): void {
		if ($new === null) {
			return;
		}

		$caseId = $this->caseOf(data: (array)$new->getObject());
		if ($caseId === '') {
			return;
		}

		if ($old !== null && $this->caseOf(data: (array)$old->getObject()) === $caseId) {
			return;
		}

		if ($this->isPrivate(schemaId: (string)$new->getSchema()) === false) {
			return;
		}

		$argument = ['caseId' => $caseId];
		if ($this->jobList->has(CaseRecordGrantsJob::class, $argument) === false) {
			$this->jobList->add(CaseRecordGrantsJob::class, $argument);
		}
	}//end consider()

	/**
	 * The case a record names, or ''.
	 *
	 * @param array<string, mixed> $data The record's data.
	 *
	 * @return string The case id, or ''.
	 */
	private function caseOf(array $data): string {
		foreach (self::CASE_FIELDS as $field) {
			$caseId = (new ReferenceId())->idOf(value: ($data[$field] ?? ''));
			if ($caseId !== '') {
				return $caseId;
			}
		}

		return '';
	}//end caseOf()

	/**
	 * Whether the schema keeps its objects private.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return bool True when the schema's authorization declares the private scope.
	 */
	private function isPrivate(string $schemaId): bool {
		if ($schemaId === '') {
			return false;
		}

		if (array_key_exists($schemaId, $this->privateSchemas) === false) {
			// RBAC and multi-tenancy off: this is schema metadata read inside an
			// event handler that may have no active organisation.
			$schema = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->find($schemaId, [], false, false);
			$authorization = (array)($schema->getAuthorization() ?? []);
			$this->privateSchemas[$schemaId] = (($authorization['scope'] ?? '') === self::PRIVATE_SCOPE);
		}

		return $this->privateSchemas[$schemaId];
	}//end isPrivate()
}//end class
