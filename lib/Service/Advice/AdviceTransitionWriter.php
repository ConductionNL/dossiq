<?php

/**
 * Dossiq AdviceTransitionWriter
 *
 * Writes an advice request's move once its guards have passed: a plain patch,
 * or, for a terminal state, the chair's signature on the request's trail first.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Audit\StatutoryEntryTags;
use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\Dossiq\Service\Support\SearchesObjects;
use RuntimeException;

/**
 * The write of an advice request's transition (REQ-BAT-003).
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class AdviceTransitionWriter {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param RecordEntryTrail   $auditTrail     Records the chair's signature on the request's trail
	 * @param InternalWriteMarker $internalWrites Marks the transition's own save for DeliberationStartGuard
	 */
	public function __construct(
		private readonly RecordEntryTrail $auditTrail,
		private readonly InternalWriteMarker $internalWrites,
	) {
	}//end __construct()

	/**
	 * Write a transition's patch, recording the chair's signature first on a terminal state.
	 *
	 * A terminal state carries the chair's signature, with the chair from the
	 * session. It is recorded before the status moves; a status write that
	 * then fails leaves an `advice-signed-by-chair-not-applied` row
	 * (REQ-BAT-003).
	 *
	 * @param array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} $request The stored request.
	 * @param array<string, mixed> $update The patch.
	 *
	 * @return array<string, mixed> The updated advice request record.
	 *
	 * @throws RuntimeException When the signature cannot be recorded; nothing is changed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
	 */
	public function apply(array $request, array $update): array {
		if (isset($update['adviceIssuedAt']) === false) {
			return $this->transitionWrite(request: $request, update: $update)();
		}

		return $this->signThenApply(request: $request, update: $update);
	}//end apply()

	/**
	 * The write of a transition's patch, marked as internal.
	 *
	 * @param array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} $request The stored request.
	 * @param array<string, mixed>                                                                                       $update  The patch.
	 *
	 * @return callable(): array<string, mixed> The write.
	 *
	 * @spec exclude one step of apply(), which carries the requirement
	 */
	private function transitionWrite(array $request, array $update): callable {
		// Marked so DeliberationStartGuard lets this save reach an outcome status.
		return fn (): array => $this->internalWrites->runInternal(
			objectId: $request['id'],
			write: fn (): array => ($this->patchObjectAsArray(
				objectService: $request['objectService'],
				register: $request['register'],
				schema: $request['schema'],
				id: $request['id'],
				changes: $update
			) ?? array_merge($request['current'], $update))
		);
	}//end transitionWrite()

	/**
	 * Record the chair's signature, then apply the terminal transition.
	 *
	 * @param array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} $request The stored request.
	 * @param array<string, mixed>                                                                                       $update  The patch.
	 *
	 * @return array<string, mixed> The updated advice request record.
	 *
	 * @throws RuntimeException When the signature cannot be recorded; nothing is changed.
	 *
	 * @spec exclude one step of apply(), which carries the requirement
	 */
	private function signThenApply(array $request, array $update): array {
		return $this->auditTrail->recordThenApply(
			entry: $this->signatureEntry(request: $request, update: $update),
			apply: $this->transitionWrite(request: $request, update: $update),
		);
	}//end signThenApply()

	/**
	 * The audit-trail entry that records the chair's signature on the advice request.
	 *
	 * @param array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} $request The stored request.
	 * @param array<string, mixed>                                                                                       $update  The patch.
	 *
	 * @return array<string, mixed> The entry: the request, the event, the chair, the evidence and the conclusion.
	 *
	 * @spec exclude one step of apply(), which carries the requirement
	 */
	private function signatureEntry(array $request, array $update): array {
		return [
			'register' => $request['register'],
			'schema' => $request['schema'],
			'objectUuid' => $request['id'],
			'event' => 'advice-signed-by-chair',
			'payload' => [
				'chair' => $this->auditTrail->resolveActor(),
				'signatureEvidence' => $update['signatureEvidence'] ?? ($request['current']['signatureEvidence'] ?? null),
				'conclusion' => $update['conclusion'] ?? ($request['current']['conclusion'] ?? null),
			],
			'tag' => '',
		];
	}//end signatureEntry()

	/**
	 * Write the council-deviation entry on the advice request's audit trail.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The advice-request store.
	 * @param array{request: string, decision: string, motivatie: string}     $entry The advice request, the besluit op bezwaar
	 *                                                                               and the motivation reference.
	 *
	 * @return void
	 *
	 * @throws RuntimeException A EntryNotWrittenException when the entry could not be written.
	 *
	 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
	 */
	public function recordDeviation(array $store, array $entry): void {
		$this->auditTrail->record(
			target: ['register' => $store['register'], 'schema' => $store['schema'], 'objectUuid' => $entry['request']],
			event: 'council-deviation-recorded',
			payload: [
				'decision' => $entry['decision'],
				'motivatie' => $entry['motivatie'],
			],
			tag: StatutoryEntryTags::TAG_BAC_REFERRAL,
		);
	}//end recordDeviation()
}//end class
