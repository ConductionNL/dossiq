<?php

/**
 * Dossiq case deadline mirror.
 *
 * The one rule that decides a case's `deadline` while the case has a
 * statutory term: it is that term's current end date. The list, the cards,
 * the week strip and every count read `deadline`; the case page reads the
 * term. Before this class they were computed apart and disagreed (one term
 * engine, Ruben 2026-10-09).
 *
 * Two callers. {@see \OCA\Dossiq\Service\TermService} calls `follow()`
 * after it saves a statutory instance, which writes the date onto the case.
 * {@see \OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener} calls
 * `deadlineFor()` inside every save of a case, which keeps that date against
 * the OpenRegister calculation and against a stale payload.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\TermKind;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Which statutory term decides a case's deadline, and the write that applies it.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class CaseDeadlineMirror implements CaseDeadlineMirrorInterface {

	use SearchesObjects;

	/**
	 * The deadline an instance being saved decides, per case uuid, while its case is written.
	 *
	 * @var array<string, string>
	 */
	private array $incoming = [];

	/**
	 * Per case uuid, the statutory instance the case was last found or made to agree with.
	 *
	 * One save of a term instance is followed twice: by
	 * TermInstanceMovesCaseDeadlineListener inside the save, and by
	 * TermService right after it (which has to, because the after-save event
	 * is withheld inside a system operation). The second follow would read the
	 * terms and the case again to find what the first one just settled. An
	 * entry is dropped as soon as anything saves the case (its save asks
	 * deadlineFor()) or a term instance is followed before it is stored, so a
	 * skipped follow never hides a change.
	 *
	 * @var array<string, string>
	 */
	private array $settled = [];

	/**
	 * Per case uuid, the two fields follow() compares, as the case was created in this request.
	 *
	 * A new case's first term instance is followed onto it straight after the
	 * case is stored, and that follow read the whole case back only to compare
	 * `deadline` and its mirror, which the case was stored with a moment
	 * earlier. The created case is kept here instead (ObjectCreatedEvent,
	 * through TermInstanceMovesCaseDeadlineListener) and the read is skipped
	 * when it agrees. ONE USE: the first follow of the case consumes it.
	 * NEVER STALE: anything that saves the case or moves a term of it in this
	 * request drops it, and once that happened a created case is no longer
	 * taken for that uuid ($touched), so an event that arrives after a later
	 * save cannot put an old copy back. A copy that disagrees is never
	 * trusted: the case is read, exactly as before.
	 *
	 * @var array<string, array{deadline: string, mirrored: string}>
	 */
	private array $created = [];

	/**
	 * Case uuids that were saved, written or had a term followed before it was stored, in this request.
	 *
	 * @var array<string, true>
	 */
	private array $touched = [];

	/**
	 * Whether the last follow() left the case agreeing with its statutory term.
	 *
	 * @var boolean
	 */
	private bool $lastFollowSettled = false;

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService Register and schema ids, and the object service.
	 * @param TermInstanceStore $store           Where the term instances are read.
	 * @param LoggerInterface   $logger          Where a write that could not be made is noted.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermInstanceStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The statutory instance that decides, out of a case's instances.
	 *
	 * The newest statutory instance that is not completed. When every one is
	 * completed, the newest: its date is the date the case was decided
	 * against, and a list that dropped it would show the calculated date
	 * instead, which is the disagreement this class exists to end. Planned,
	 * internal and phase instances never decide.
	 *
	 * @param array<int, array<string, mixed>> $instances The case's instances, newest start first.
	 *
	 * @return array<string, mixed>|null The deciding instance, or null when there is no statutory one.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public static function decidingInstance(array $instances): ?array {
		$newest = null;
		foreach ($instances as $instance) {
			if (self::kindIsStatutory(instance: $instance) === false) {
				continue;
			}

			if (self::endOf(instance: $instance) === '') {
				continue;
			}

			if ((string)($instance['status'] ?? '') !== 'completed') {
				return $instance;
			}

			$newest = ($newest ?? $instance);
		}

		return $newest;
	}//end decidingInstance()

	/**
	 * Whether an instance is the kind that decides a case's deadline.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return bool True for a statutory term, including one written before kinds existed.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function isStatutory(array $instance): bool {
		return self::kindIsStatutory(instance: $instance);
	}//end isStatutory()

	/**
	 * The rule {@see TermKind::ofInstance()} applies, read off its constants: an
	 * instance is statutory unless it names another known kind, so one written
	 * before kinds existed is statutory too.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return bool True for a statutory term.
	 */
	private static function kindIsStatutory(array $instance): bool {
		$kind = (string)($instance['kind'] ?? '');

		return $kind === TermKind::STATUTORY || in_array($kind, TermKind::ALL, true) === false;
	}//end kindIsStatutory()

	/**
	 * Remember a case as it was just created, so the first follow of it need not read it back.
	 *
	 * Only `deadline` and its mirror are kept. Ignored for a case already
	 * saved, written or followed in this request: the created copy could be
	 * older than what is stored.
	 *
	 * @param string               $caseId The case uuid.
	 * @param array<string, mixed> $case   The case as stored by its create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function caseCreated(string $caseId, array $case): void {
		$caseId = trim($caseId);
		if ($caseId === '' || isset($this->touched[$caseId]) === true) {
			return;
		}

		$this->created[$caseId] = [
			'deadline' => (string)($case['deadline'] ?? ''),
			'mirrored' => (string)($case[self::FIELD] ?? ''),
		];
	}//end caseCreated()

	/**
	 * Drop what this request remembers of a case: it is changing.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return void
	 */
	private function touch(string $caseId): void {
		$caseId = trim($caseId);
		unset($this->settled[$caseId], $this->created[$caseId]);
		$this->touched[$caseId] = true;
	}//end touch()

	/**
	 * Bring the case in line after this instance was saved, when it is statutory.
	 *
	 * The term engine's one call: a planned, internal or phase term never
	 * decides the case's deadline, so it costs nothing.
	 *
	 * @param array<string, mixed>|null $instance The instance as stored, or null when the store refused.
	 *
	 * @return bool True when the case was written.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function followInstance(?array $instance): bool {
		if ($instance === null || $this->isStatutory(instance: $instance) === false) {
			return false;
		}

		$caseId = trim((string)($instance['case'] ?? ''));
		$mark = self::settledMark(instance: $instance);
		if ($caseId !== '' && $mark !== null && ($this->settled[$caseId] ?? null) === $mark) {
			// Followed for this very instance, and the case was not saved since.
			return false;
		}

		$written = $this->follow(caseId: $caseId);
		if ($this->lastFollowSettled === true && $caseId !== '' && $mark !== null) {
			$this->settled[$caseId] = $mark;
		}

		return $written;
	}//end followInstance()

	/**
	 * What identifies an instance as saved, for the settled memo: its uuid and every field that decides.
	 *
	 * @param array<string, mixed> $instance The instance as stored.
	 *
	 * @return string|null The mark, or null when the instance carries no uuid.
	 */
	private static function settledMark(array $instance): ?string {
		$uuid = trim((string)($instance['id'] ?? ($instance['uuid'] ?? '')));
		if ($uuid === '') {
			return null;
		}

		return implode(
			"\n",
			[
				$uuid,
				(string)($instance['kind'] ?? ''),
				(string)($instance['status'] ?? ''),
				(string)($instance['startDate'] ?? ''),
				self::endOf(instance: $instance),
			]
		);
	}//end settledMark()

	/**
	 * Bring the case in line with an instance that is being saved, before it is stored.
	 *
	 * OpenRegister withholds the after-save events inside a system operation
	 * (an example set install), so TermInstanceMovesCaseDeadlineListener never
	 * hears of such a term. Its before-save event still comes: the instance is
	 * counted with the case's stored terms, and the case takes the deadline
	 * that decides, through the same write as follow().
	 *
	 * @param array<string, mixed> $instance The instance as it is being saved.
	 * @param string               $uuid     Its uuid, '' when it has none yet.
	 *
	 * @return bool True when the case was written.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function followIncoming(array $instance, string $uuid): bool {
		$caseId = trim((string)($instance['case'] ?? ''));
		if ($caseId === '' || $this->isStatutory(instance: $instance) === false) {
			return false;
		}

		// A term of this case is changing outside the after-save path: what was settled no longer holds.
		$this->touch(caseId: $caseId);

		try {
			$deciding = self::decidingInstance(instances: $this->withIncoming(caseId: $caseId, instance: $instance, uuid: $uuid));
			$deadline = self::endOf(instance: ($deciding ?? []));
			$case = $this->storedCase(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq termijn: the case or its terms could not be read to follow its statutory term',
				['case' => $caseId, 'error' => $e->getMessage()]
			);

			return false;
		}

		if ($deadline === '' || $case === null || $this->agrees(case: $case, deadline: $deadline) === true) {
			return false;
		}

		// The case's save asks deadlineFor() (CaseDeadlineFollowsTermListener)
		// while this instance is not stored yet: it answers this deadline then.
		$this->incoming[$caseId] = $deadline;
		try {
			return $this->write(caseId: $caseId, deadline: $deadline);
		} finally {
			unset($this->incoming[$caseId]);
		}
	}//end followIncoming()

	/**
	 * The case's stored terms with the instance being saved in place of its stored version, newest start first.
	 *
	 * @param string               $caseId   The case uuid.
	 * @param array<string, mixed> $instance The instance as it is being saved.
	 * @param string               $uuid     Its uuid, '' when it has none yet.
	 *
	 * @return array<int, array<string, mixed>> The instances.
	 *
	 * @throws RefusedException When the store could not be asked.
	 */
	private function withIncoming(string $caseId, array $instance, string $uuid): array {
		$instances = [$instance];
		foreach ($this->store->allForCase(caseId: $caseId) as $stored) {
			$storedUuid = (string)($stored['id'] ?? ($stored['uuid'] ?? ''));
			if ($uuid === '' || $storedUuid !== $uuid) {
				$instances[] = $stored;
			}
		}

		usort($instances, static fn (array $a, array $b): int => strcmp((string)($b['startDate'] ?? ''), (string)($a['startDate'] ?? '')));

		return $instances;
	}//end withIncoming()

	/**
	 * The end date of an instance as `Y-m-d`, or the empty string.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return string The current end date.
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public static function endOf(array $instance): string {
		$end = trim((string)($instance['endDateCurrent'] ?? ($instance['endDateCalculated'] ?? '')));

		return substr($end, 0, 10);
	}//end endOf()

	/**
	 * The deadline a case's statutory term decides, or null.
	 *
	 * Null means there is no statutory term, and the case keeps its
	 * fallback. Terms that could not be read are a refusal, not a null.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return string|null The `Y-m-d` deadline, or null.
	 *
	 * @throws RefusedException When the terms of the case could not be read.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function deadlineFor(string $caseId): ?string {
		// Asked from inside a save of the case: the case is changing, so what was settled no longer holds.
		$this->touch(caseId: $caseId);

		return $this->decidedDeadline(caseId: $caseId);
	}//end deadlineFor()

	/**
	 * The deadline a case's statutory term decides, or null, without touching the settled memo.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return string|null The `Y-m-d` deadline, or null.
	 *
	 * @throws RefusedException When the terms of the case could not be read.
	 */
	private function decidedDeadline(string $caseId): ?string {
		if (trim($caseId) === '') {
			return null;
		}

		// The case is being written for an instance that is not stored yet
		// (followIncoming()): that instance decides, as it will once stored.
		if (isset($this->incoming[$caseId]) === true) {
			return $this->incoming[$caseId];
		}

		// An unreadable store REFUSES (TermInstanceStore::allForCase()); it is
		// not read as "no statutory term". The caller decides what a refusal
		// means for the save it is in.
		$deciding = self::decidingInstance(instances: $this->store->allForCase(caseId: $caseId));
		if ($deciding === null) {
			return null;
		}

		return self::endOf(instance: $deciding);
	}//end decidedDeadline()

	/**
	 * Bring the stored case in line with its statutory term.
	 *
	 * Reads the case and writes only when it disagrees, so calling this after
	 * every save of an instance costs one read when nothing moved.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return bool True when the case was written.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[Override]
	public function follow(string $caseId): bool {
		$this->lastFollowSettled = false;
		try {
			$look = $this->lookFor(caseId: $caseId);
		} catch (Throwable $e) {
			// The term itself is saved, and it is the source. A case whose copy
			// lags is put right by its next save and by the repair step.
			$this->noteUnreadable(caseId: $caseId, error: $e);
			return false;
		}

		return $this->settle(caseId: $caseId, look: $look);
	}//end follow()

	/**
	 * Write the case when what follow() read disagrees with its term.
	 *
	 * @param string                                                             $caseId The case uuid.
	 * @param array{known: bool, deadline?: string, case?: array<string, mixed>}|null $look   What lookFor() read.
	 *
	 * @return bool True when the case was written.
	 */
	private function settle(string $caseId, array|null $look): bool {
		if ($look === null) {
			return false;
		}

		if ($look['known'] === true || $this->agrees(case: $look['case'], deadline: $look['deadline']) === true) {
			$this->lastFollowSettled = true;
			return false;
		}

		$this->lastFollowSettled = $this->write(caseId: $caseId, deadline: $look['deadline']);

		return $this->lastFollowSettled;
	}//end settle()

	/**
	 * What follow() needs to know of a case: whether it was just created agreeing with its term, else its deadline and the stored case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{known: bool, deadline?: string, case?: array<string, mixed>}|null Null when there is nothing to follow.
	 *
	 * @throws Throwable When the case or its terms cannot be read.
	 */
	private function lookFor(string $caseId): array|null {
		$created  = $this->takeCreated(caseId: $caseId);
		$deadline = $this->decidedDeadline(caseId: $caseId);
		if (self::createdAgrees(created: $created, deadline: $deadline) === true) {
			// The case was stored agreeing with its term a moment ago, and nothing saved it since.
			return ['known' => true];
		}

		return self::lookOf(deadline: $deadline, case: $this->storedCase(caseId: $caseId));
	}//end lookFor()

	/**
	 * What follow() works from when the case was read: the deadline its term decides and the stored case.
	 *
	 * @param string|null               $deadline The `Y-m-d` deadline, or null when no term decides.
	 * @param array<string, mixed>|null $case     The stored case, or null when it is not there.
	 *
	 * @return array{known: bool, deadline: string, case: array<string, mixed>}|null Null when there is nothing to follow.
	 */
	private static function lookOf(string|null $deadline, array|null $case): array|null {
		if ($deadline === null || $deadline === '' || $case === null) {
			return null;
		}

		return ['known' => false, 'deadline' => $deadline, 'case' => $case];
	}//end lookOf()

	/**
	 * Whether the case as it was created already agrees with the deadline its term decides.
	 *
	 * @param array<string, string>|null $created  The created case's two fields, or null when not known.
	 * @param string|null                $deadline The `Y-m-d` deadline, or null.
	 *
	 * @return bool True when nothing needs reading or writing.
	 */
	private function createdAgrees(?array $created, ?string $deadline): bool {
		return $created !== null && $deadline !== null && $this->agrees(case: $created, deadline: $deadline) === true;
	}//end createdAgrees()

	/**
	 * Note that the case or its terms could not be read to follow its statutory term.
	 *
	 * @param string    $caseId The case uuid.
	 * @param Throwable $error  Why they could not be read.
	 *
	 * @return void
	 */
	private function noteUnreadable(string $caseId, Throwable $error): void {
		$this->logger->warning(
			'Dossiq termijn: the case or its terms could not be read to follow its statutory term',
			['case' => $caseId, 'error' => $error->getMessage()]
		);
	}//end noteUnreadable()

	/**
	 * The case as it was created in this request, once, as the two fields agrees() reads; null when not known.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, string>|null The case's `deadline` and mirror, or null.
	 */
	private function takeCreated(string $caseId): ?array {
		$caseId = trim($caseId);
		$created = ($this->created[$caseId] ?? null);
		unset($this->created[$caseId]);
		if ($created === null) {
			return null;
		}

		return ['deadline' => $created['deadline'], self::FIELD => $created['mirrored']];
	}//end takeCreated()

	/**
	 * Whether a stored case already carries this deadline, as `deadline` and as its mirror.
	 *
	 * @param array<string, mixed> $case     The stored case.
	 * @param string               $deadline The `Y-m-d` deadline.
	 *
	 * @return bool True when nothing needs writing.
	 */
	private function agrees(array $case, string $deadline): bool {
		$stored = substr(trim((string)($case['deadline'] ?? '')), 0, 10);
		$mirrored = substr(trim((string)($case[self::FIELD] ?? '')), 0, 10);

		return $stored === $deadline && $mirrored === $deadline;
	}//end agrees()

	/**
	 * The stored case, or null when it is not there. A failed read throws.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The case.
	 */
	private function storedCase(string $caseId): ?array {
		[$objectService, $register, $schema] = $this->caseStore();
		if ($objectService === null) {
			return null;
		}

		return $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			id: $caseId
		);
	}//end storedCase()

	/**
	 * Write the statutory end date onto the case.
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $deadline The `Y-m-d` date.
	 *
	 * @return bool True when the write went through.
	 */
	private function write(string $caseId, string $deadline): bool {
		$this->touch(caseId: $caseId);
		[$objectService, $register, $schema] = $this->caseStore();
		if ($objectService === null) {
			return false;
		}

		try {
			$this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseId,
				changes: [self::FIELD => $deadline]
			);
		} catch (Throwable $e) {
			// The term itself is saved, and it is the source. A case whose copy
			// lags is repaired on its next save by the listener and by the
			// repair step, so this is a warning rather than a failure of the
			// act a handler just took.
			$this->logger->warning(
				'Dossiq termijn: the case deadline could not follow its statutory term',
				['case' => $caseId, 'deadline' => $deadline, 'error' => $e->getMessage()]
			);

			return false;
		}

		return true;
	}//end write()

	/**
	 * The object service, register and case schema, or a null service when unconfigured.
	 *
	 * @return array{0: object|null, 1: string, 2: string} The three.
	 */
	private function caseStore(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($register === '' || $schema === '') {
			$objectService = null;
		}

		return [$objectService, $register, $schema];
	}//end caseStore()
}//end class
