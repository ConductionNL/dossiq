<?php

/**
 * Dossiq TermService.
 *
 * Server-authoritative service for the AWB termijnbewaking engine. Owns
 * the TermijnInstance lifecycle: create, get, update, complete. Resolves
 * the active TermijnDefinitie for a zaaktype (version-aware) and binds it
 * to a zaak on creation. Writes immutable TermijnGebeurtenis events for
 * every state change.
 *
 * Money / day amounts: all *daily impact* values are integers (days);
 * money values live on DwangsomBerekening / DwangsomUitbetaling and use
 * integer EUR cents (ADR-031).
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Exception\NoTermDefinitionException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\Term\TermStarts;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\Timeline\TermEventEntry;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Server-authoritative TermijnInstance lifecycle.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermService implements TermServiceInterface {

	/**
	 * The fields of an event that say who it is told to, and what it tells them.
	 *
	 * @var array<int, string>
	 */
	public const NOTICE_FIELDS = ['notify', 'caseTitle', 'endDate'];

	/**
	 * What a case type's term definitions say.
	 *
	 * @var TermDefinitions
	 */
	private readonly TermDefinitions $definitions;

	/**
	 * Where a term instance is read and written.
	 *
	 * @var TermInstanceStore
	 */
	private readonly TermInstanceStore $store;

	/**
	 * How a statutory term starts, and its first stored instance.
	 *
	 * @var TermStarts
	 */
	private readonly TermStarts $starts;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings + ObjectService access.
	 * @param LoggerInterface $logger Logger.
	 * @param TermTimerService|null $timerService Engine timer mapping (optional while the engine rolls out).
	 * @param TermEventEntry|null $termEntry The timeline entry a term event writes.
	 * @param TermDefinitions|null $definitions What a case type's term definitions say, and the end
	 *        date their duration implies. It took the `roll` parameter's place: counting a term in
	 *        working days is what a definition's counting mode asks for, so the calendar is reached
	 *        from there rather than from here, and no caller passed a sixth argument. Left out it is
	 *        built over the settings, the logger and the TIMER this service was given, because the
	 *        Awt roll moved into it and a default built without the timer would answer an unrolled
	 *        end date to a caller that used to get a rolled one.
	 * @param TermInstanceStore|null $store Where a term instance is read and written. Left out it is
	 *        built over the same settings and logger this service was given, because those are its
	 *        only two dependencies and a default built from them is the same store the container
	 *        wires: fifteen test builds keep working without naming a collaborator they never chose.
	 * @param CaseDeadlineMirror|null $mirror Writes a statutory term's end date onto its case after
	 *        every save of that term, so the case list and the case page read one date (REQ-OTE-01).
	 *        Optional so a test build that never chose it saves terms exactly as before.
	 * @param IL10N|null $l10n Writes the start event's sentence in Nextcloud's language; left out it is the
	 *        Dutch sentence the case history keys on.
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly TermTimerService|null $timerService = null,
		private readonly TermEventEntry|null $termEntry = null,
		TermDefinitions|null $definitions = null,
		TermInstanceStore|null $store = null,
		private readonly CaseDeadlineMirror|null $mirror = null,
		private readonly IL10N|null $l10n = null,
	) {
		$this->definitions = $this->definitionsOrDefault(definitions: $definitions);
		$this->store = $this->storeOrDefault(store: $store);
		$this->starts = new TermStarts(definitions: $this->definitions, store: $this->store);
	}//end __construct()

	/**
	 * The definitions the service was given, or the ones built over its own settings, logger and timer.
	 *
	 * @param TermDefinitions|null $definitions The injected definitions, if any.
	 *
	 * @return TermDefinitions
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function definitionsOrDefault(?TermDefinitions $definitions): TermDefinitions {
		if ($definitions !== null) {
			return $definitions;
		}

		return new TermDefinitions(
			settingsService: $this->settingsService,
			logger: $this->logger,
			roll: null,
			timer: $this->timerService,
		);
	}//end definitionsOrDefault()

	/**
	 * The store the service was given, or the one built over its own settings and logger.
	 *
	 * @param TermInstanceStore|null $store The injected store, if any.
	 *
	 * @return TermInstanceStore
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function storeOrDefault(?TermInstanceStore $store): TermInstanceStore {
		if ($store !== null) {
			return $store;
		}

		return new TermInstanceStore(settingsService: $this->settingsService, logger: $this->logger);
	}//end storeOrDefault()

	/**
	 * Create a new TermijnInstance for a zaak.
	 *
	 * Resolves the active TermijnDefinitie for the zaaktype, computes
	 * einddatumBerekend = startDatum + standaardDuurDagen, persists the
	 * instance, and writes a `start` TermijnGebeurtenis. Throws if no
	 * matching definition exists (REQ-TERM-001-A).
	 *
	 * @param string $caseId The case id.
	 * @param string $caseType The zaaktype SLUG. A `case` object carries its
	 *        case type as a uuid, so a caller holding one must convert it
	 *        through {@see CaseTypeSlugResolver} first — a uuid matches no
	 *        definition and the term silently never starts.
	 * @param DateTimeImmutable|null $startDate Optional start (defaults to now).
	 * @param array<string, mixed>|null $resolution The resolution a caller already
	 *        made, as {@see \OCA\Dossiq\Service\Term\TermResolution::resolve()}
	 *        answers it. Passed in rather than made here because resolving needs
	 *        the case's organisation, service and priority, which this method is
	 *        never given; absent, the case type's own term is used exactly as
	 *        before, which is what every caller written before this did.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws NoTermDefinitionException When no TermijnDefinitie matches the zaaktype.
	 * @throws RuntimeException When the instance cannot be persisted.
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createTermijnInstance(
		string $caseId,
		string $caseType,
		?DateTimeImmutable $startDate = null,
		?array $resolution = null,
	): array {
		$start = $this->starts->begin(caseId: $caseId, start: ['caseType' => $caseType, 'startDate' => $startDate, 'resolution' => $resolution]);

		$instance = $this->armedAtStart(instance: $this->starts->instance(start: $start), definitie: $start->definitie);
		try {
			$saved = $this->starts->store(start: $start, instance: $instance);
		} catch (RuntimeException $e) {
			$this->cancelUnstored(instance: $instance);
			throw $e;
		}

		$this->recordStart(
			saved: $saved,
			start: ['definitie' => $start->definitie, 'durationDays' => $start->durationDays, 'startDate' => $start->startDate]
		);

		$this->followCase(instance: $saved);

		return $saved;
	}//end createTermijnInstance()

	/**
	 * The new instance with its engine timer armed, before it is stored.
	 *
	 * ONE WRITE, NOT TWO. The timer needs the instance's uuid and the instance
	 * keeps the timer's uuid. The instance used to be created first and then
	 * saved again to carry `engineTimerId`, which ran every save listener and
	 * OpenRegister's update path a second time on each new case. The uuid is
	 * now chosen here, so the timer is armed first and the instance is created
	 * once, carrying it. OpenRegister creates an object under the uuid a save
	 * names when none exists yet, and the engine does not look the subject up
	 * when it arms, so nothing else changes.
	 *
	 * Without an engine the instance is left as it was and gets its uuid from
	 * the store, as before.
	 *
	 * @param array<string, mixed> $instance  The instance as it will be stored.
	 * @param array<string, mixed> $definitie The definition it starts under.
	 *
	 * @return array<string, mixed> The instance, with its uuid and, when armed, its timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 */
	private function armedAtStart(array $instance, array $definitie): array {
		if ($this->timerService === null) {
			return $instance;
		}

		$instance['id'] = self::newUuid();
		$timerId = $this->timerService->armBeslistermijn(instance: $instance, definitie: $definitie);
		if ($timerId !== null) {
			$instance['engineTimerId'] = $timerId;
			$instance['timerBreachesAfterLastDay'] = true;
		}

		return $instance;
	}//end armedAtStart()

	/**
	 * Cancel the timer armed for an instance that could not be stored.
	 *
	 * The timer was armed before the instance existed, so a failed store would
	 * otherwise leave a timer running for a term that was never written.
	 *
	 * @param array<string, mixed> $instance The instance, as armedAtStart() answered it.
	 *
	 * @return void
	 */
	private function cancelUnstored(array $instance): void {
		if ((string)($instance['engineTimerId'] ?? '') === '' || $this->timerService === null) {
			return;
		}

		$this->timerService->cancelForInstance(instanceId: (string)$instance['id'], reason: 'The term instance could not be stored');
	}//end cancelUnstored()

	/**
	 * A random (version 4) uuid.
	 *
	 * @return string The uuid.
	 */
	private static function newUuid(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()


	/**
	 * Record the start event of a stored instance.
	 *
	 * @param array<string, mixed>                                                                  $saved The stored instance.
	 * @param array{definitie: array<string, mixed>, durationDays: int, startDate: DateTimeImmutable} $start The start it was stored from:
	 *                                                                                                       its definition, duration and
	 *                                                                                                       start date.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function recordStart(array $saved, array $start): void {
		$this->recordEvent(
			event: [
				'termInstanceId' => (string)($saved['id'] ?? ''),
				'type' => 'start',
				'basis' => (string)($start['definitie']['legalBasis'] ?? 'AWB 4:13'),
				'rationale' => $this->startRationale(),
				'daysImpact' => $start['durationDays'],
				'moment' => $start['startDate'],
			]
		);
	}//end recordStart()

	/**
	 * Why a term starts when its case is created, in the language Nextcloud writes the case's notes in.
	 *
	 * Without a translator the stored sentence is the Dutch one the case history keys on.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function startRationale(): string {
		if ($this->l10n === null) {
			return 'Termijn gestart bij zaak-aanmaak';
		}

		return $this->l10n->t('Deadline started when the case was created');
	}//end startRationale()

	/**
	 * Get TermijnInstance by id.
	 *
	 * @param string $termInstanceId Instance id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	public function getTermijnInstance(string $termInstanceId): ?array {
		return $this->store->read(termInstanceId: $termInstanceId);
	}//end getTermijnInstance()

	/**
	 * Fetch the active TermijnInstance bound to a zaak (latest by start).
	 *
	 * @param string $caseId Case id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	public function getTermijnInstanceForZaak(string $caseId): ?array {
		return $this->store->latestForCase(caseId: $caseId);
	}//end getTermijnInstanceForZaak()

	/**
	 * Every TermijnInstance bound to a case, newest first.
	 *
	 * {@see getTermijnInstanceForZaak()} answers the ONE latest instance, which
	 * was the right answer while a case had one clock. A case now carries a
	 * statutory term, a planned end, an internal target and a phase term, and a
	 * caller that wants all four cannot get them by asking for the latest four
	 * times. This is the same query without the `[0]`.
	 *
	 * @param string $caseId Case id.
	 *
	 * @return array<int, array<string, mixed>> The instances, newest start first.
	 *
	 * @throws RefusedException When the store could not be asked.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function instancesForCase(string $caseId): array {
		return $this->store->allForCase(caseId: $caseId);
	}//end instancesForCase()

	/**
	 * The case's statutory term that is not completed, or null.
	 *
	 * The term POST /api/deadlines/instances starts is the statutory one, and
	 * a case has one: the created-case listener usually opened it already.
	 * A completed term and the other kinds do not count.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The running statutory term, or null (also when the read fails).
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function runningStatutoryTerm(string $caseId): ?array {
		try {
			$instances = $this->instancesForCase(caseId: $caseId);
		} catch (RuntimeException) {
			return null;
		}

		foreach ($instances as $instance) {
			if ($this->isRunningStatutory(instance: $instance) === true) {
				return $instance;
			}
		}

		return null;
	}//end runningStatutoryTerm()

	/**
	 * Whether an instance is a statutory term that is not completed.
	 *
	 * An instance without a kind predates the kinds and is statutory (TermKind::ofInstance).
	 *
	 * @param array<string, mixed> $instance The term instance row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function isRunningStatutory(array $instance): bool {
		$kind = (string)($instance['kind'] ?? 'statutory');
		return ($kind === 'statutory' || $kind === '') && ($instance['status'] ?? null) !== 'completed';
	}//end isRunningStatutory()

	/**
	 * Persist a term instance of any kind.
	 *
	 * The ONE writer of a TermijnInstance row. A planned end, an internal
	 * target and a phase term are computed elsewhere, because their end dates
	 * reach the working calendar and this file's statutory path does not yet;
	 * they are written here, so there is still one place that knows which
	 * register and which schema a term instance lives in.
	 *
	 * @param array<string, mixed> $instance The finished row.
	 *
	 * @return array<string, mixed>|null The stored instance, or null when the store refused.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function saveTermInstance(array $instance): ?array {
		$saved = $this->store->save(schemaConfigKey: 'termijn_instance_schema', object: $instance);

		// A REWRITE IS NOT A START. `bindStatutory()` re-binds a term that is
		// already running when the case type's fixed end date moves, and a
		// timeline announcing a start each time would report clocks that never
		// started. The row as it was handed in tells the two apart, so the
		// writer is given the fact rather than a verdict and this method keeps
		// no branch of its own.
		$this->termEntry?->recordStart(instance: (array)$saved, requested: $instance);
		$this->followCase(instance: $saved);

		return $saved;
	}//end saveTermInstance()

	/**
	 * Update a TermijnInstance (partial; merged on top of existing).
	 *
	 * @param string $termInstanceId Instance id.
	 * @param array<string, mixed> $patch Partial patch.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function updateTermijnInstance(string $termInstanceId, array $patch): ?array {
		$current = $this->getTermijnInstance(termInstanceId: $termInstanceId);
		if ($current === null) {
			return null;
		}

		$merged = array_merge($current, $patch);
		$merged['id'] = $termInstanceId;
		$saved = $this->store->save(schemaConfigKey: 'termijn_instance_schema', object: $merged);
		$this->followCase(instance: $saved);

		return $saved;
	}//end updateTermijnInstance()

	/**
	 * Bring the case's deadline in line after a statutory term was saved.
	 *
	 * THE ONE WRITE PATH IS WHY THIS LIVES HERE. Creating, pausing, resuming,
	 * extending, re-binding and rolling a term all end in one of the three
	 * writers above, so asking the mirror from them is what makes "every act
	 * that moves the term moves the case" true without a call in each of
	 * those services. A planned, internal or phase term never decides the
	 * case's deadline, so it costs nothing here.
	 *
	 * @param array<string, mixed>|null $instance The instance as stored, or null when the store refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	private function followCase(?array $instance): void {
		$this->mirror?->followInstance(instance: $instance);
	}//end followCase()

	/**
	 * Resolve the active TermijnDefinitie for a zaaktype.
	 *
	 * Version-aware: returns the definition with the latest validFrom that
	 * is <= today, where validUntil is null or > today.
	 *
	 * @param string $caseType Zaaktype slug.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	public function getTermijnDefinitie(string $caseType): ?array {
		return $this->definitions->activeFor(caseType: $caseType);
	}//end getTermijnDefinitie()

	/**
	 * EVERY active TermijnDefinitie for a zaaktype, newest validFrom first.
	 *
	 * {@see getTermijnDefinitie()} answers the ONE a case type falls back to.
	 * A case type can carry several: one per participating organisation, per
	 * service and per priority, which is what lets one shared case type serve
	 * five municipalities with five agreed norms and no duplication. Choosing
	 * between them is {@see \OCA\Dossiq\Service\Term\TermResolution}'s
	 * job, because the order is a policy and this is the store.
	 *
	 * @param string $caseType The zaaktype slug.
	 *
	 * @return array<int, array<string, mixed>> The active definitions.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function definitionsFor(string $caseType): array {
		return $this->definitions->allActiveFor(caseType: $caseType);
	}//end definitionsFor()

	/**
	 * Mark a TermijnInstance as completed.
	 *
	 * @param string $termInstanceId Instance id.
	 * @param DateTimeImmutable|null $voltooiDatum When completed (default now).
	 * @param string $documentLink Optional document ref.
	 * @param string $rationale Why the term ended, as the timeline will read it.
	 *        Left empty it reads "Termijn voltooid door beschikking", which is
	 *        what closed every term before another act could. A rebind and a
	 *        merge close one too, and a timeline that calls either a
	 *        beschikking says the case was decided when it was not.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-06-dwangsom-calculation/tasks.md
	 */
	public function markTermijnCompleted(
		string $termInstanceId,
		?DateTimeImmutable $voltooiDatum = null,
		string $documentLink = '',
		string $rationale = '',
	): ?array {
		return $this->complete(
			termInstanceId: $termInstanceId,
			completion: ['voltooiDatum' => ($voltooiDatum ?? new DateTimeImmutable()), 'documentLink' => $documentLink, 'rationale' => $rationale]
		);
	}//end markTermijnCompleted()

	/**
	 * Set the instance completed and, once written, record the completion.
	 *
	 * @param string               $termInstanceId Instance id.
	 * @param array<string, mixed> $completion     When completed (`voltooiDatum`, a DateTimeImmutable), the optional
	 *                                             document ref (`documentLink`) and why the term ended (`rationale`).
	 *
	 * @return array<string, mixed>|null
	 */
	private function complete(string $termInstanceId, array $completion): ?array {
		$patch = ['status' => 'completed', 'voltooiDatum' => $completion['voltooiDatum']->format('Y-m-d')];
		$updated = $this->updateTermijnInstance(termInstanceId: $termInstanceId, patch: $patch);

		if ($updated !== null) {
			$this->recordCompletion(termInstanceId: $termInstanceId, completion: $completion);
		}

		return $updated;
	}//end complete()

	/**
	 * Record the completion event and cancel every open timer of the instance.
	 *
	 * @param string               $termInstanceId Instance id.
	 * @param array<string, mixed> $completion     When completed (`voltooiDatum`, a DateTimeImmutable), the optional
	 *                                             document ref (`documentLink`) and why the term ended (`rationale`).
	 *
	 * @return void
	 */
	private function recordCompletion(string $termInstanceId, array $completion): void {
		$why = $this->completionReason(rationale: $completion['rationale']);

		$this->recordEvent(
			event: [
				'termInstanceId' => $termInstanceId,
				'type' => 'voltooi',
				'basis' => 'AWB 4:13',
				// WHY A TERM ENDED IS NOT ALWAYS "door beschikking". A rebind
				// closes a running term to re-arm it against the new case
				// type's definition, and recording that as a decision would put
				// a beschikking in the audit trail of a case that never got
				// one. The default is the old sentence, so every existing
				// caller reads exactly as it did.
				'rationale' => $why,
				'daysImpact' => 0,
				'moment' => $completion['voltooiDatum'],
				'documentLink' => $completion['documentLink'],
			]
		);

		// Completion cancels every open timer of the instance, in the
		// same operation that made the term terminal (REQ-TOT-001).
		$this->timerService?->cancelForInstance(instanceId: $termInstanceId, reason: $why);
	}//end recordCompletion()

	/**
	 * Why the term ended: the caller's reason, or the decision sentence by default.
	 *
	 * @param string $rationale The caller's reason, possibly empty.
	 *
	 * @return string
	 */
	private function completionReason(string $rationale): string {
		$why = trim($rationale);
		if ($why === '') {
			return 'Termijn voltooid door beschikking';
		}

		return $why;
	}//end completionReason()

	/**
	 * Append an immutable TermijnGebeurtenis row.
	 *
	 * @param array<string, mixed> $event The event: `termInstanceId`, `type`, `basis` (legal basis), `rationale`,
	 *                                    `daysImpact` (int), and optionally `moment` (DateTimeImmutable, default
	 *                                    now), `documentLink`, `actor` (default 'system'), `items` (what was asked
	 *                                    for, or what came in: Awb 4:5 joins asking to suspending, so the record
	 *                                    that carries the suspension carries what was asked in the same row) and
	 *                                    `notice` (who the event is told to and what it tells them: `notify`, a
	 *                                    Nextcloud user id, `caseTitle` and `endDate`; only those three keys are
	 *                                    kept, and only when not empty. A notification rule on the event schema
	 *                                    fires on a row that carries `notify`, so an event without a notice tells
	 *                                    nobody).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 * @spec openspec/changes/archive/2026-11-16-expired-pause-resumes-the-term/tasks.md
	 */
	public function recordEvent(array $event): ?array {
		$moment = ($event['moment'] ?? new DateTimeImmutable());
		$row = [
			'deadlineInstance' => $event['termInstanceId'],
			'type' => $event['type'],
			'moment' => $moment->format('Y-m-d\TH:i:sP'),
			'actor' => $this->store->actorFor(actor: ($event['actor'] ?? 'system')),
			'basis' => $event['basis'],
			'rationale' => $event['rationale'],
			'daysImpact' => $event['daysImpact'],
			'documentLink' => ($event['documentLink'] ?? ''),
		];

		return $this->storeEvent(event: $row, extras: ['moment' => $moment, 'items' => ($event['items'] ?? []), 'notice' => ($event['notice'] ?? [])]);
	}//end recordEvent()

	/**
	 * Store the event row with its items and notice, and mirror it on the case.
	 *
	 * @param array<string, mixed> $event  The base row; `documentLink` is kept only when not empty.
	 * @param array<string, mixed> $extras When it happened (`moment`), the `items` and the `notice`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storeEvent(array $event, array $extras): ?array {
		if ($event['documentLink'] === '') {
			unset($event['documentLink']);
		}

		$event = $this->withItems(event: $event, items: $extras['items']);
		$event = $this->withNotice(event: $event, notice: $extras['notice']);

		$saved = $this->store->save(schemaConfigKey: 'termijn_gebeurtenis_schema', object: $event);

		$this->mirrorEvent(event: $event, moment: $extras['moment']);

		return $saved;
	}//end storeEvent()

	/**
	 * The event with the notice it carries, when there is one.
	 *
	 * Only the declared notice fields are kept, and an empty one is left off,
	 * so the notification rule's `notify` filter reads an absent field rather
	 * than an empty string, and the base fields can never be overwritten.
	 *
	 * @param array<string, mixed>  $event  The event row.
	 * @param array<string, string> $notice The notice fields.
	 *
	 * @return array<string, mixed> The event row.
	 *
	 * @spec openspec/changes/archive/2026-11-16-expired-pause-resumes-the-term/tasks.md
	 */
	private function withNotice(array $event, array $notice): array {
		foreach (self::NOTICE_FIELDS as $field) {
			$value = trim((string)($notice[$field] ?? ''));
			if ($value !== '') {
				$event[$field] = $value;
			}
		}

		return $event;
	}//end withNotice()

	/**
	 * Mirror a recorded event as an entry on the case.
	 *
	 * The event row names its instance, and the instance names the case.
	 * That read belongs here: this is the only class that knows how to
	 * reach a term instance, and the entry writer asking for it would
	 * depend on the class that depends on it. An instance that cannot be
	 * read arrives as an empty array and the writer declines it, which is
	 * a guard there rather than a branch this class has to carry.
	 *
	 * @param array<string, mixed> $event  The event row as stored.
	 * @param DateTimeImmutable    $moment When the event happened.
	 *
	 * @return void
	 */
	private function mirrorEvent(array $event, DateTimeImmutable $moment): void {
		$this->termEntry?->recordEvent(
			instance: (array)$this->getTermijnInstance(termInstanceId: $event['deadlineInstance']),
			event: [
				'type' => $event['type'],
				'basis' => $event['basis'],
				'rationale' => $event['rationale'],
				'moment' => $moment,
			],
		);
	}//end mirrorEvent()

	/**
	 * The event with the items it is about, when there are any.
	 *
	 * @param array<string, mixed> $event The event row.
	 * @param array<int, mixed>    $items The items, possibly none.
	 *
	 * @return array<string, mixed>
	 */
	private function withItems(array $event, array $items): array {
		if (count($items) > 0) {
			$event['items'] = array_values($items);
		}

		return $event;
	}//end withItems()

}//end class
