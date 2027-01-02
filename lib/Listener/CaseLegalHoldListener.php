<?php

/**
 * Dossiq case legal-hold listener.
 *
 * Places an OpenRegister legal hold on a case when a proceeding is opened
 * against it, and releases the hold when the proceeding ends. Which records
 * open and close a proceeding is configuration ({@see HeldCaseRecords}, today
 * the objection and appeal procedure). This replaces the retired
 * ArchivalTriggerService `opgeschort-juridische-procedure` trigger status:
 * dossiq owns only the signal (a proceeding opened or closed); the hold
 * storage and its enforcement (OR's retention evaluator and destruction jobs
 * skip held objects) belong to OpenRegister per ADR-022.
 *
 * The OpenRegister LegalHoldService and object mapper are resolved lazily by
 * FQN so dossiq carries no compile-time dependency on the optional
 * OpenRegister app; when they are absent the listener is a safe no-op.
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
 * @spec openspec/specs/archief-edepot-handover/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\Dossiq\Service\Archival\HeldCaseRecords;
use OCA\Dossiq\Support\OptionalService;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Service\HoldOrder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Turns the records that open and close a proceeding against a case into OpenRegister legal holds.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/archief-edepot-handover/spec.md
 */
class CaseLegalHoldListener implements IEventListener {

	/**
	 * OpenRegister LegalHoldService FQN (resolved lazily).
	 *
	 * @var string
	 */
	private const LEGAL_HOLD_SERVICE = 'OCA\OpenRegister\Service\Archival\LegalHoldService';

	/**
	 * OpenRegister object mapper FQN (resolved lazily).
	 *
	 * @var string
	 */
	private const OBJECT_MAPPER = 'OCA\OpenRegister\Db\MagicMapper';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (OR services resolved lazily).
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Schema id-to-slug resolver.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OpenRegister object event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archief-edepot-handover/spec.md
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-finished-objection-releases-its-hold/tasks.md
	 */
	public function handle(Event $event): void {
		$created = (new EventObjectPayload())->createdOrUpdated(event: $event);
		if ($created === null) {
			return;
		}

		$payload = $this->extractObject(event: $event);
		if ($payload === null) {
			return;
		}

		$schemaSlug = $this->resolveSchemaSlug(payload: $payload);
		$place = $this->directionFor(schemaSlug: $schemaSlug, payload: $payload, created: $created);
		if ($place === null) {
			return;
		}

		$caseId = $this->resolveCaseId(schemaSlug: $schemaSlug, payload: $payload);
		if ($caseId === '') {
			return;
		}

		$this->applyHold(caseId: $caseId, hold: ['place' => $place, 'reason' => $this->holdReason(schemaSlug: $schemaSlug, place: $place)]);
	}//end handle()

	/**
	 * Whether this write places a hold (true), releases one (false), or concerns no hold (null).
	 *
	 * A proceeding whose status is final releases its case's hold, whether it is
	 * created or updated into that status. Otherwise only a creation counts: an
	 * update that leaves a proceeding running changes nothing.
	 *
	 * @param string               $schemaSlug The written object's schema slug.
	 * @param array<string, mixed> $payload    The written object.
	 * @param bool                 $created    Whether the object was created (else updated).
	 *
	 * @return bool|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-finished-objection-releases-its-hold/tasks.md
	 */
	private function directionFor(string $schemaSlug, array $payload, bool $created): ?bool {
		if ($schemaSlug === HeldCaseRecords::STATUS_SCHEMA
			&& in_array((string)($payload['status'] ?? ''), HeldCaseRecords::FINAL_STATUSES, true) === true
		) {
			return false;
		}

		if ($created === false) {
			return null;
		}

		return $this->holdDirection(schemaSlug: $schemaSlug);
	}//end directionFor()

	/**
	 * Whether a proceeding of this schema places a hold (true), releases one (false), or concerns no hold (null).
	 *
	 * @param string $schemaSlug The proceeding schema slug.
	 *
	 * @return bool|null
	 */
	private function holdDirection(string $schemaSlug): ?bool {
		if (in_array($schemaSlug, HeldCaseRecords::OPENING_SCHEMAS, true) === true) {
			return true;
		}

		if (in_array($schemaSlug, HeldCaseRecords::CLOSING_SCHEMAS, true) === true) {
			return false;
		}

		return null;
	}//end holdDirection()

	/**
	 * The reason recorded on the hold: archiving suspended while a procedure runs, resumed once it is decided.
	 *
	 * @param string $schemaSlug The proceeding schema slug.
	 * @param bool   $place      Whether the hold is placed.
	 *
	 * @return string
	 */
	private function holdReason(string $schemaSlug, bool $place): string {
		if ($place === true) {
			return sprintf(HeldCaseRecords::REASON_PLACED, $schemaSlug);
		}

		return sprintf(HeldCaseRecords::REASON_RELEASED, $schemaSlug);
	}//end holdReason()

	/**
	 * Place or release a legal hold on the case via OpenRegister.
	 *
	 * Idempotent: a hold is only placed when none is active, and only
	 * released when one is active. Fails safe — any resolution error leaves
	 * the case in its current hold state and is logged.
	 *
	 * @param string $caseId The case UUID to hold/release.
	 * @param array{place: bool, reason: string} $hold True to place a hold, false to release, and the
	 *                                                 human-readable reason recorded on the hold.
	 *
	 * @return void
	 */
	private function applyHold(string $caseId, array $hold): void {
		['place' => $place, 'reason' => $reason] = $hold;
		$target = $this->holdTarget(caseId: $caseId, place: $place);
		if ($target === []) {
			return;
		}

		try {
			$hasHold = (bool)$target['service']->hasActiveHold($target['case']);
			// Only a change is applied: a hold is placed when none is active, released when one is.
			if ($place !== $hasHold) {
				$this->changeHold(target: $target, reason: $reason);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq legal-hold: could not apply hold',
				[
					'app' => AppIdentity::APP_ID,
					'caseId' => $caseId,
					'place' => $place,
					'error' => $e->getMessage(),
				]
			);
		}//end try
	}//end applyHold()

	/**
	 * The hold service, the case object and the direction to apply, or nothing (logged) when either cannot be resolved.
	 *
	 * @param string $caseId The case UUID to hold/release.
	 * @param bool   $place  True to place a hold, false to release.
	 *
	 * @return array{service: object, case: object, place: bool}|array{}
	 */
	private function holdTarget(string $caseId, bool $place): array {
		$legalHoldService = $this->resolveOr(fqn: self::LEGAL_HOLD_SERVICE);
		$caseObject = $this->resolveCaseObject(caseId: $caseId);
		if ($legalHoldService === null || $caseObject === null) {
			// This early return used to be completely silent, which is how a dead
			// compliance control went unnoticed: no hold, no error, no log line.
			$this->logger->warning(
				'Dossiq legal-hold: NOT applied, collaborator or case unresolved',
				[
					'app' => AppIdentity::APP_ID,
					'caseId' => $caseId,
					'place' => $place,
					'haveService' => ($legalHoldService !== null),
					'haveCaseObject' => ($caseObject !== null),
				]
			);
			return [];
		}

		return ['service' => $legalHoldService, 'case' => $caseObject, 'place' => $place];
	}//end holdTarget()

	/**
	 * Place or release the hold on the target's case, with the reason recorded on it.
	 *
	 * @param array{service: object, case: object, place: bool} $target The resolved hold target.
	 * @param string                                             $reason Human-readable reason recorded on the hold.
	 *
	 * @return void
	 */
	private function changeHold(array $target, string $reason): void {
		if ($target['place'] === true) {
			$target['service']->placeHold(object: $target['case'], order: new HoldOrder(reason: $reason));
			return;
		}

		$target['service']->releaseHold(object: $target['case'], order: new HoldOrder(reason: $reason));
	}//end changeHold()

	/**
	 * Resolve the case ObjectEntity for a UUID via the OR object mapper.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return object|null The ObjectEntity, or null when unavailable.
	 */
	private function resolveCaseObject(string $caseId): ?object {
		$objectMapper = $this->resolveOr(fqn: self::OBJECT_MAPPER);
		if ($objectMapper === null) {
			return null;
		}

		try {
			return $this->findCaseObject(objectMapper: $objectMapper, caseId: $caseId);
		} catch (\Throwable $e) {
			// A legal hold is an archiving-law control: failing to resolve the case
			// means the hold is NOT applied, so it must never be silent again.
			$this->logUnresolvedCase(caseId: $caseId, error: $e);
			return null;
		}//end try
	}//end resolveCaseObject()

	/**
	 * Find the case ObjectEntity, without RBAC or multitenancy.
	 *
	 * @param object $objectMapper OpenRegister's object mapper.
	 * @param string $caseId The case UUID.
	 *
	 * @return object|null The ObjectEntity, or null when the mapper answers no object.
	 *
	 * @throws \Throwable When the mapper cannot find the case.
	 */
	private function findCaseObject(object $objectMapper, string $caseId): ?object {
		// MagicMapper has no findByUuid(); calling it raised a fatal Error that
		// the \Throwable catch in resolveCaseObject() swallowed on EVERY invocation, so no
		// legal hold was ever placed. RBAC and multitenancy are disabled because
		// this runs inside an event handler where there is no session user or
		// active organisation to filter by — an organisation-scoped read would
		// find nothing and silently reopen the same hole.
		$caseObject = $objectMapper->findObject(
			find: new MagicIdentifierFind(identifier: $caseId),
			_rbac: false,
			_multitenancy: false
		);
		if (is_object($caseObject) === true) {
			return $caseObject;
		}

		return null;
	}//end findCaseObject()

	/**
	 * Log a case object that could not be resolved, so the missing hold is not silent.
	 *
	 * @param string $caseId The case UUID.
	 * @param \Throwable $error Why it could not be resolved.
	 *
	 * @return void
	 */
	private function logUnresolvedCase(string $caseId, \Throwable $error): void {
		$this->logger->warning(
			'Dossiq legal-hold: could not resolve case object',
			[
				'app' => AppIdentity::APP_ID,
				'caseId' => $caseId,
				'error' => $error->getMessage(),
			]
		);
	}//end logUnresolvedCase()

	/**
	 * Resolve an OpenRegister collaborator by FQN, or null when unavailable.
	 *
	 * @param string $fqn Fully-qualified class name.
	 *
	 * @return object|null
	 */
	private function resolveOr(string $fqn): ?object {
		return (new OptionalService())->from(container: $this->container, fqn: $fqn);
	}//end resolveOr()

	/**
	 * Resolve the case UUID a proceeding record relates to.
	 *
	 * Most records name their case in `case`; a closing record listed in
	 * {@see HeldCaseRecords::CASE_VIA_PROCEEDING} names its proceeding instead,
	 * whose `case` is read through the object mapper. Reading only the older key
	 * once left every decided proceeding holding its case (found live 29 Nov 2026).
	 *
	 * @param string $schemaSlug The record's schema slug.
	 * @param array<string, mixed> $payload The record payload.
	 *
	 * @return string The case UUID, or '' when it cannot be resolved.
	 */
	private function resolveCaseId(string $schemaSlug, array $payload): string {
		$links = (HeldCaseRecords::CASE_VIA_PROCEEDING[$schemaSlug] ?? null);
		if ($links === null) {
			return (string)($payload['case'] ?? '');
		}

		$proceedingId = '';
		foreach ($links as $field) {
			$proceedingId = (string)($payload[$field] ?? '');
			if ($proceedingId !== '') {
				break;
			}
		}

		if ($proceedingId === '') {
			return '';
		}

		return $this->caseIdOfProceeding(proceedingId: $proceedingId);
	}//end resolveCaseId()

	/**
	 * Resolve the case UUID a proceeding belongs to via the OR object mapper.
	 *
	 * @param string $proceedingId The proceeding UUID.
	 *
	 * @return string The linked case UUID, or '' when unresolvable.
	 */
	private function caseIdOfProceeding(string $proceedingId): string {
		$objectMapper = $this->resolveOr(fqn: self::OBJECT_MAPPER);
		if ($objectMapper === null) {
			return '';
		}

		try {
			// See resolveCaseObject(): findByUuid() does not exist on MagicMapper.
			$proceeding = $objectMapper->findObject(
				find: new MagicIdentifierFind(identifier: $proceedingId),
				_rbac: false,
				_multitenancy: false
			);

			return $this->caseIdIn(proceeding: $proceeding);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq legal-hold: could not resolve proceeding for case linkage',
				[
					'app' => AppIdentity::APP_ID,
					'proceedingId' => $proceedingId,
					'error' => $e->getMessage(),
				]
			);
			return '';
		}//end try
	}//end caseIdOfProceeding()

	/**
	 * The case UUID a proceeding object carries, '' when it carries none.
	 *
	 * @param mixed $proceeding The proceeding as the object mapper found it.
	 *
	 * @return string The case UUID, or ''.
	 */
	private function caseIdIn(mixed $proceeding): string {
		if ($proceeding === null || method_exists($proceeding, 'getObject') === false) {
			return '';
		}

		$data = $proceeding->getObject();
		if (is_array($data) === false) {
			return '';
		}

		return (string)($data['case'] ?? '');
	}//end caseIdIn()

	/**
	 * Extract the OR object array from an event.
	 *
	 * @param Event $event Event instance.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-finished-objection-releases-its-hold/tasks.md
	 */
	private function extractObject(Event $event): ?array {
		// An update carries the written object on getNewObject(), a creation on getObject().
		return (new EventObjectPayload())->firstOf(event: $event, methods: ['getNewObject', 'getObject']);
	}//end extractObject()

	/**
	 * Resolve the schema slug for an OR object payload.
	 *
	 * The payload carries the schema as an ID (`@self.schema` is
	 * `ObjectEntity::$schema`, written as `(string) $schemaId`), and `@self`
	 * has no `schemaSlug` key. Reading those keys directly — as this method
	 * used to — returned an id or an empty string, so the strict `in_array()`
	 * checks below never matched and no legal hold has ever been placed.
	 * Resolution goes through the shared {@see ObjectSchemaSlugResolver}.
	 *
	 * @param array<string, mixed> $payload Object payload.
	 *
	 * @return string
	 */
	private function resolveSchemaSlug(array $payload): string {
		return $this->slugResolver->resolveFromPayload(payload: $payload);
	}//end resolveSchemaSlug()
}//end class
