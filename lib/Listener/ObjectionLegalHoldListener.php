<?php

/**
 * Dossiq Bezwaar/Beroep Legal-Hold Listener.
 *
 * Places an OpenRegister legal hold on a case when an Awb bezwaar/beroep
 * proceeding is registered against it, and releases the hold when the
 * proceeding reaches its final outcome. This replaces the retired
 * ArchivalTriggerService `opgeschort-juridische-procedure` trigger status:
 * dossiq owns only the Awb domain signal (a proceeding opened/closed); the
 * hold storage and its enforcement (OR's retention evaluator and destruction
 * jobs skip held objects) belong to OpenRegister per ADR-022.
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
use OCA\Dossiq\Support\OptionalService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\HoldOrder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Translates Awb bezwaar/beroep lifecycle events into OpenRegister legal holds.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/archief-edepot-handover/spec.md
 */
class ObjectionLegalHoldListener implements IEventListener {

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
	 * Schemas whose creation opens an Awb proceeding (places a hold).
	 *
	 * `beroep` (appeal, Awb hoofdstuk 8) opens a proceeding exactly as
	 * `bezwaar`/`objection` do, and its terminal artefact `appealDecision` is
	 * already listed in {@see PROCEEDING_CLOSED_SCHEMAS}. It was missing here,
	 * so a case under appeal was never held and stayed destruction-eligible
	 * while the appeal was still running — the release side was wired up and
	 * the place side was not.
	 *
	 * @var array<int, string>
	 */
	private const PROCEEDING_OPENED_SCHEMAS = ['objection', 'objectionProceeding', 'beroep'];

	/**
	 * Schemas whose creation ends an Awb proceeding (releases a hold).
	 *
	 * `bezwaarDecision` (beslissing op bezwaar) and `appealDecision`
	 * (beroepsbeslissing) are the Awb-specific terminal artefacts.
	 *
	 * @var array<int, string>
	 */
	private const PROCEEDING_CLOSED_SCHEMAS = ['bezwaarDecision', 'appealDecision'];

	/**
	 * The proceeding schema whose own status can end it.
	 *
	 * @var string
	 */
	private const PROCEEDING_SCHEMA = 'objectionProceeding';

	/**
	 * Statuses of an objection proceeding that end it.
	 *
	 * A proceeding that is withdrawn, or found inadmissible without a decision
	 * record, never produces a `bezwaarDecision`; releasing only on that record
	 * kept such a case on legal hold forever, so it could never be destroyed at
	 * the end of its retention (decision 29 Nov 2026: release on any final
	 * status, as this listener always promised).
	 *
	 * @var array<int, string>
	 */
	private const PROCEEDING_FINAL_STATUSES = ['Handled', 'Inadmissible', 'Withdrawn'];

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
	#[\Override]
	public function handle(Event $event): void {
		$created = ($event instanceof ObjectCreatedEvent);
		if ($created === false && ($event instanceof ObjectUpdatedEvent) === false) {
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
		if ($schemaSlug === self::PROCEEDING_SCHEMA
			&& in_array((string)($payload['status'] ?? ''), self::PROCEEDING_FINAL_STATUSES, true) === true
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
		if (in_array($schemaSlug, self::PROCEEDING_OPENED_SCHEMAS, true) === true) {
			return true;
		}

		if (in_array($schemaSlug, self::PROCEEDING_CLOSED_SCHEMAS, true) === true) {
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
			return 'Awb-procedure (' . $schemaSlug . ') geregistreerd — archivering opgeschort';
		}

		return 'Awb-procedure (' . $schemaSlug . ') afgehandeld — archivering hervat';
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
		// the \Throwable catch in resolveCaseObject() swallowed on EVERY invocation, so no Awb
		// legal hold was ever placed. RBAC and multitenancy are disabled because
		// this runs inside an event handler where there is no session user or
		// active organisation to filter by — an organisation-scoped read would
		// find nothing and silently reopen the same hole.
		$caseObject = $objectMapper->find(
			identifier: $caseId,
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
	 * Resolve the case UUID a proceeding object relates to.
	 *
	 * `objection`/`appealDecision` carry the case directly; `bezwaarDecision`
	 * links to its `bezwaar` (objection), whose `case` is resolved via the
	 * object mapper.
	 *
	 * @param string $schemaSlug The proceeding schema slug.
	 * @param array<string, mixed> $payload The proceeding object payload.
	 *
	 * @return string The case UUID, or '' when it cannot be resolved.
	 */
	private function resolveCaseId(string $schemaSlug, array $payload): string {
		if ($schemaSlug === 'bezwaarDecision') {
			// The decision names its proceeding in `bezwaar` (the schema's
			// required `$ref` to objectionProceeding). Only `objectionProceeding`
			// was read, which no decision carries, so a decided objection never
			// released its hold and the case could never be removed (found live
			// 29 Nov 2026). The old key stays as a fallback.
			$objectionId = (string)($payload['bezwaar'] ?? $payload['objectionProceeding'] ?? '');
			if ($objectionId === '') {
				return '';
			}

			return $this->caseIdOfObjection(objectionId: $objectionId);
		}

		return (string)($payload['case'] ?? '');
	}//end resolveCaseId()

	/**
	 * Resolve the case UUID an objection belongs to via the OR object mapper.
	 *
	 * @param string $objectionId The objection (bezwaar) UUID.
	 *
	 * @return string The linked case UUID, or '' when unresolvable.
	 */
	private function caseIdOfObjection(string $objectionId): string {
		$objectMapper = $this->resolveOr(fqn: self::OBJECT_MAPPER);
		if ($objectMapper === null) {
			return '';
		}

		try {
			// See resolveCaseObject(): findByUuid() does not exist on MagicMapper.
			$objection = $objectMapper->find(
				identifier: $objectionId,
				_rbac: false,
				_multitenancy: false
			);

			return $this->caseIdIn(objection: $objection);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq legal-hold: could not resolve objection for case linkage',
				[
					'app' => AppIdentity::APP_ID,
					'bezwaarId' => $objectionId,
					'error' => $e->getMessage(),
				]
			);
			return '';
		}//end try
	}//end caseIdOfObjection()

	/**
	 * The case UUID an objection object carries, '' when it carries none.
	 *
	 * @param mixed $objection The objection as the object mapper found it.
	 *
	 * @return string
	 */
	private function caseIdIn(mixed $objection): string {
		if ($objection === null || method_exists($objection, 'getObject') === false) {
			return '';
		}

		$data = $objection->getObject();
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
	 * checks below never matched and no Awb legal hold has ever been placed.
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
