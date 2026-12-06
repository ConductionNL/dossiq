<?php

/**
 * Dossiq Term Status Clock Listener.
 *
 * Keeps a term's engine timer matching the status the case is actually in.
 * It reconciles rather than reacting to a transition: the question is only
 * ever "is this case in a status its term runs in, and is the timer stopped",
 * and answering that from the case as it stands needs no old value and cannot
 * drift when a move arrives twice or not at all.
 *
 * Failures are swallowed and logged, because a clock that could not be
 * reconciled must not fail the save that changed the status.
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\TermStatusClockInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reconciles the term clock with the case's status.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-term-declares-the-statuses-its-clock-runs-in-with-thresholds-as-days-or-shares-req-tcf-03
 */
class TermStatusClockListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Schema ids.
	 * @param TermStatusClockInterface $clock           Suspends and resumes the timer.
	 * @param LoggerInterface $logger          Logger.
	 * @param CaseTypeSlugResolverInterface|null $caseTypeSlugs Case-type uuid-to-slug resolver.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly TermStatusClockInterface $clock,
		private readonly LoggerInterface $logger,
		private readonly ?CaseTypeSlugResolverInterface $caseTypeSlugs = null,
	) {
	}//end __construct()

	/**
	 * Reconcile the clock of the saved case.
	 *
	 * @param Event $event The dispatched OpenRegister event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-term-declares-the-statuses-its-clock-runs-in-with-thresholds-as-days-or-shares-req-tcf-03
	 */
	#[Override]
	public function handle(Event $event): void {
		try {
			$this->reconcileFrom(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a term clock could not be reconciled with the case status: ' . $e->getMessage()
			);
		}//end try
	}//end handle()

	/**
	 * Reconcile the clock of the case an event carries.
	 *
	 * @param Event $event The dispatched OpenRegister event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function reconcileFrom(Event $event): void {
		$caseData = (new EventObjectPayload())->firstOf(event: $event, methods: ['getNewObject', 'getObject']);
		if ($caseData === null || $this->isCaseSchema(object: $caseData) === false) {
			return;
		}

		$caseId = $this->caseIdOf(caseData: $caseData);
		if ($caseId === '') {
			return;
		}

		// The term definition is keyed on the case type SLUG, and a case
		// carries its case type as a uuid. Handed the uuid, the clock found no
		// definition, read "nothing declared" and let every term run in every
		// status: no clock ever stopped (found live, 30 Nov 2026).
		$caseType = $this->referenced(value: ($caseData['caseType'] ?? null));
		if ($this->caseTypeSlugs !== null) {
			$caseType = $this->caseTypeSlugs->toSlug(reference: $caseType);
		}

		$this->clock->reconcile(
			caseId: $caseId,
			statusId: $this->referenced(value: ($caseData['status'] ?? null)),
			caseType: $caseType
		);
	}//end reconcileFrom()

	/**
	 * The case's id, from the payload or its `@self` block.
	 *
	 * @param array<string, mixed> $caseData The case payload.
	 *
	 * @return string The id, empty when there is none.
	 */
	private function caseIdOf(array $caseData): string {
		$caseId = (string)($caseData['id'] ?? '');
		if ($caseId === '') {
			$caseId = (string)($caseData['@self']['id'] ?? '');
		}

		return $caseId;
	}//end caseIdOf()

	/**
	 * The uuid behind a reference, bare or extended.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The uuid, empty when there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function referenced(mixed $value): string {
		return (new ReferencedUuid())->inReference(value: $value);
	}//end referenced()

	/**
	 * Whether this object belongs to the `case` schema.
	 *
	 * @param array<string, mixed> $object The object payload.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function isCaseSchema(array $object): bool {
		return (new SchemaMembership())->belongsTo(object: $object, expected: (string)$this->settingsService->getConfigValue('case_schema'));
	}//end isCaseSchema()
}//end class
