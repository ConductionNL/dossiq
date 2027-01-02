<?php

/**
 * Dossiq case timeline writer.
 *
 * The one seam in this app that writes a timeline entry. Every writer that
 * records a communication on a case calls this class, and nothing else in
 * dossiq knows how an entry is stored, because it is not stored here:
 * OpenRegister owns the record (`timeline-entries-are-records`, #3762) and
 * dossiq consumes it (ADR-022).
 *
 * IN PROCESS, NEVER OVER HTTP. ADR-080 D2/D3 forbids an app addressing its
 * own instance over HTTP, so the write goes through OpenRegister's
 * `TimelineWriteService` resolved from the container, the same lazy resolve
 * `SettingsService::getObjectService()` already uses. OpenRegister is an
 * optional runtime dependency and an instance carrying an older one has no
 * such class; asking the container at call time is what keeps that instance
 * sending mail instead of fatalling.
 *
 * IT NEVER THROWS AT ITS CALLERS. An entry records something that has
 * already happened: the mail went out, the call was taken, the statutory
 * acknowledgement was sent. Refusing the act because the log could not be
 * written would trade a missing line for a broken duty. So every path
 * answers the entry id or the empty string and logs its own failure at
 * warning, naming the case and the kind, so a timeline that silently stops
 * being written is visible in the log rather than only on the page.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Timeline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-history-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Timeline;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes one timeline entry per recorded communication.
 *
 * @spec openspec/specs/case-history-surface/spec.md
 */
class CaseTimeline implements CaseTimelineInterface {

	use SearchesObjects;

	/**
	 * OpenRegister's timeline writer, as a class name so this app never
	 * imports a class an older OpenRegister does not ship.
	 *
	 * @var string
	 */
	public const WRITE_SERVICE = 'OCA\\OpenRegister\\Notifications\\Service\\Timeline\\TimelineWriteService';

	/**
	 * OpenRegister's timeline reader, named the same way and for the same reason.
	 *
	 * @var string
	 */
	public const READ_SERVICE = 'OCA\\OpenRegister\\Notifications\\Service\\Timeline\\TimelineEntryService';

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settings  Resolves the register, the case schema and the object service.
	 * @param ContainerInterface $container The DI container, for the lazy resolve.
	 * @param LoggerInterface    $logger    Logger for the failures that stay soft.
	 * @param IUserSession|null  $userSession Who is signed in; nobody means a background
	 *                                        run, which writes as the system.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Whether this instance can carry a timeline at all.
	 *
	 * Asked before a caller bothers building a payload, and asked again
	 * inside {@see self::record()} because the answer can change between the
	 * two: an admin can disable OpenRegister while a batch is running.
	 *
	 * @return boolean True when an entry can be written.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public function isAvailable(): bool {
		if ($this->settings->isOpenRegisterAvailable() === false) {
			return false;
		}

		return $this->container->has(self::WRITE_SERVICE);
	}//end isAvailable()

	/**
	 * Record one entry on a case, and optionally on its related cases.
	 *
	 * @param string               $caseId  The case the entry hangs on.
	 * @param string               $kind    The declared kind, e.g. `contactmoment`.
	 * @param string               $message The text a handler reads.
	 * @param array<string, mixed> $options Optional: `fields` (the values the kind declares; anything else is
	 *                                      dropped by OpenRegister), `visibility` (`internal` or `public`, default
	 *                                      internal), `relatedCaseIds` (further cases the entry belongs on) and
	 *                                      `audienceGroups` (the groups the entry is for alone; none for every
	 *                                      reader of its visibility. An OpenRegister that cannot restrict an entry
	 *                                      to groups gets no entry at all, never an unrestricted one).
	 *
	 * @return string The entry uuid, or '' when nothing was written.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public function record(string $caseId, string $kind, string $message, array $options = []): string {
		if ($this->canRecord(caseId: $caseId, kind: $kind) === false) {
			return '';
		}

		$fields         = (array)($options['fields'] ?? []);
		$visibility     = (string)($options['visibility'] ?? self::INTERNAL);
		$relatedCaseIds = (array)($options['relatedCaseIds'] ?? []);
		$audienceGroups = (array)($options['audienceGroups'] ?? []);

		$data = (new TimelineAudiencePayload())->withGroups(
			data: ['message' => $message, 'kind' => $kind, 'fields' => $fields, 'visibility' => $visibility],
			groups: $audienceGroups
		);
		if ($data === null) {
			$this->soften(
				context: ['kind' => $kind, 'case' => $caseId, 'reason' => 'OpenRegister cannot keep an entry for named groups, so none was written']
			);
			return '';
		}

		return $this->recordEntry(
			entry: [
				'caseId' => $caseId,
				'data' => $data,
				'relatedCaseIds' => $relatedCaseIds,
			]
		);
	}//end record()

	/**
	 * Whether an entry can be written at all: it names a case and a kind, and the timeline is there.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $kind   The entry kind.
	 *
	 * @return bool
	 */
	private function canRecord(string $caseId, string $kind): bool {
		return trim($caseId) !== ''
			&& trim($kind) !== ''
			&& $this->isAvailable() === true;
	}//end canRecord()

	/**
	 * Record one entry where the register is configured, as the system when nobody is signed in.
	 *
	 * @param array{caseId: string, data: array<string, mixed>, relatedCaseIds: array<int, string>} $entry The case,
	 *        the entry's message, kind, fields and visibility, and the further cases it belongs on.
	 *
	 * @return string The entry uuid, or '' when nothing was written.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private function recordEntry(array $entry): string {
		$kind = (string)$entry['data']['kind'];
		$coordinates = $this->coordinates();
		if ($coordinates === null) {
			$this->soften(context: ['kind' => $kind, 'case' => $entry['caseId'], 'reason' => 'the register or the case schema is not configured']);
			return '';
		}

		$entry['data']['register'] = (string)$coordinates->register;
		$entry['data']['schema'] = (string)$coordinates->schema;

		try {
			// An entry written during an install, an import or a cron run has
			// nobody signed in, and OpenRegister refuses the case read to
			// "Anonymous"; a signed-in caller keeps their own rights.
			return (string)$this->asSystemWithoutUser(
				objectService: $coordinates->objectService,
				userSession: $this->userSession,
				operation: fn (): string => $this->writeEntry(coordinates: $coordinates, entry: $entry),
			);
		} catch (Throwable $e) {
			$this->soften(context: ['kind' => $kind, 'case' => $entry['caseId'], 'reason' => $e->getMessage()]);
			return '';
		}//end try
	}//end recordEntry()

	/**
	 * Write one entry on a case and its related cases.
	 *
	 * @param TimelineCoordinates                                                                    $coordinates The
	 *        object service, register and case schema.
	 * @param array{caseId: string, data: array<string, mixed>, relatedCaseIds: array<int, string>} $entry       The
	 *        case the entry hangs on, the entry, and further cases the same entry belongs on.
	 *
	 * @return string The entry uuid, or '' when nothing was written.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private function writeEntry(TimelineCoordinates $coordinates, array $entry): string {
		$caseId = $entry['caseId'];
		$data = $entry['data'];
		$writer = $this->writer();

		$object = $this->caseToWriteOn(coordinates: $coordinates, entry: $entry);
		if ($object === null) {
			$this->soften(context: ['kind' => (string)$data['kind'], 'case' => $caseId, 'reason' => 'the case could not be read']);
			return '';
		}

		$related = $this->relatedObjects(coordinates: $coordinates, entry: $entry);

		if ($related === []) {
			return (string)$writer->write(object: $object, data: $data)->getUuid();
		}

		$written = $writer->writeToMany(objects: array_merge([$object], $related), data: $data);
		if ($written === []) {
			return '';
		}

		return (string)$written[0]->getUuid();
	}//end writeEntry()

	/**
	 * The case an entry hangs on, read with the caller's rights or, with nobody
	 * signed in, as the app.
	 *
	 * A write with nobody signed in already runs in OpenRegister's system scope
	 * ({@see recordEntry()}), but a portal request (a resident's reply, written
	 * by portaliq for its organisation) still read the case under RBAC and
	 * multitenancy and found nothing: "not found in any magic table", so the
	 * reply never reached the timeline or the contact tab (found live
	 * 29 Nov 2026, portal-conversation-live-pass 1.3). The listener only runs
	 * after OpenRegister admitted the write, and the read is only used to hang
	 * the entry on its case, as {@see \OCA\Dossiq\Portal\ApplicantPortalActs}
	 * does. A signed-in caller keeps their own rights, except for an entry for
	 * named groups: that is the app's record of a fact for those groups (a reveal
	 * a custodian allowed), its writer need not read the case, and its groups,
	 * not the writer's rights, decide who reads it (found live 3 Dec 2026,
	 * a-report-without-an-account-is-a-case-type T07).
	 *
	 * @param TimelineCoordinates                               $coordinates The object service, register and case schema.
	 * @param array{caseId: string, data: array<string, mixed>} $entry       The case and the entry.
	 *
	 * @return mixed The case object, or null when it is not there.
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/specs/portal-contribution/spec.md
	 */
	private function caseToWriteOn(TimelineCoordinates $coordinates, array $entry): mixed {
		$caseId = $entry['caseId'];
		$signedIn = $this->userSession === null || $this->userSession->getUser() !== null;
		if ($signedIn === true && ($entry['data']['audienceGroups'] ?? []) === []) {
			return $coordinates->objectService->find($caseId, new ObjectFindOptions(register: $coordinates->register, schema: $coordinates->schema));
		}

		return $this->unscopedCase(coordinates: $coordinates, caseId: $caseId);
	}//end caseToWriteOn()

	/**
	 * The entries on a case that the applicant may read.
	 *
	 * ONE READER FOR BOTH OUTSIDE SURFACES. The portal contribution and the
	 * public status page ask the same question, and a second reader beside
	 * this one is how the two would come to disagree: the disagreement would
	 * be an internal note on a citizen's screen, and it would look like a
	 * working page right up until someone read it.
	 *
	 * THE FILTER IS THE READER'S, NOT THE CALLER'S. `publicEntries()` takes no
	 * visibility argument, so no caller can ask it for the internal ones. A
	 * surface that wants the whole feed reads OpenRegister's own endpoint with
	 * a signed-in user behind it, which is where the access check belongs.
	 *
	 * THE READ RUNS UNSCOPED, AND THE CALLER IS WHAT MAKES THAT SAFE. A portal
	 * request carries no Nextcloud user, so a scoped read of the case found
	 * nothing and every resident saw an empty timeline. The public status page
	 * reads OpenRegister's case-token endpoint and does not call this method
	 * today, so the one caller is
	 * {@see \OCA\Dossiq\Portal\PortalContributionProvider::caseTimeline()},
	 * which portaliq calls only after its scoped read proved the case is the
	 * resident's (`mijnZaken`, scope `portalSubject`); a foreign or absent case
	 * is a 404 there and this method is never asked. The read is pinned to the
	 * configured register and case schema, and answers only the public entries
	 * of that one case, the same posture as
	 * {@see \OCA\Dossiq\Portal\PortalCaseDocuments::forCase()}. A new caller
	 * must prove the case is its reader's before it asks.
	 *
	 * THE AUTHOR DOES NOT TRAVEL. A handler's user id is not part of what
	 * happened on the case as far as the applicant is concerned, and a public
	 * projection is the last place to hand one out.
	 *
	 * IT ANSWERS THE EMPTY LIST ONLY WHEN IT KNOWS THE LIST IS EMPTY: no case
	 * was asked for, OpenRegister or its reader is absent, the register is
	 * unconfigured, or the case is not there. Each of those is a fact the
	 * method establishes, not a failure it hides. A read that THROWS is a
	 * different fact, so it is logged at warning naming the case and then
	 * travels on. Unlike {@see self::record()}, which softens because an entry
	 * records something that already happened, a reader has nothing to protect
	 * by lying about what it found.
	 *
	 * @param string  $caseId The case to read.
	 * @param integer $limit  How many entries at most, newest first.
	 *
	 * @return array<int, array<string, mixed>> The public entries.
	 *
	 * @throws Throwable When the timeline could not be read at all.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function publicEntries(string $caseId, int $limit = 50): array {
		if (trim($caseId) === '') {
			return [];
		}

		if ($this->isUnreadable() === true) {
			return [];
		}

		$coordinates = $this->coordinates();
		if ($coordinates === null) {
			return [];
		}

		$entries = $this->readPublic(coordinates: $coordinates, caseId: $caseId, limit: $limit);

		return $this->projectAll(entries: $entries);
	}//end publicEntries()

	/**
	 * Read the public timeline entries of a case, logging and rethrowing a failure.
	 *
	 * @param TimelineCoordinates $coordinates The object service, register and case schema.
	 * @param string              $caseId      The case id.
	 * @param int                 $limit       The most entries to read.
	 *
	 * @return mixed The entries as OpenRegister answered them; an empty array when the case is not there.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function readPublic(TimelineCoordinates $coordinates, string $caseId, int $limit): mixed {
		try {
			$entries = [];
			$object = $this->unscopedCase(coordinates: $coordinates, caseId: $caseId);
			if ($object !== null) {
				$entries = $this->container->get(self::READ_SERVICE)->listForObject(
					object: $object,
					query: new ListQuery(limit: $limit, filters: ['visibility' => self::PUBLIC_ENTRY]),
				);
			}
		} catch (Throwable $e) {
			// LOGGED AND RETHROWN, NOT SWALLOWED. "I could not read" and
			// "there are nothing public here" are different facts, and a
			// reader that answered the empty list for both would report the
			// second while meaning the first. That is the conflation ADR-105
			// and `ServiceCatchReturnsNullTest` exist to stop, and on this
			// method it would be a citizen told nothing has happened on their
			// case because an optional dependency threw. The caller that owns
			// the consequence decides; see
			// `PortalContributionProvider::caseTimeline()`.
			$this->soften(context: ['kind' => 'public read', 'case' => $caseId, 'reason' => $e->getMessage()]);
			throw $e;
		}

		return $entries;
	}//end readPublic()

	/**
	 * Whether OpenRegister or its timeline reader is absent.
	 *
	 * @return bool True when the timeline cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function isUnreadable(): bool {
		return ($this->settings->isOpenRegisterAvailable() === false || $this->container->has(self::READ_SERVICE) === false);
	}//end isUnreadable()

	/**
	 * Read one case, unscoped, so its public entries can be listed.
	 *
	 * @param TimelineCoordinates $coordinates The object service, register and case schema.
	 * @param string              $caseId      The case to read.
	 *
	 * @return mixed The case object, or null when the case is not there.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function unscopedCase(TimelineCoordinates $coordinates, string $caseId): mixed {
		// UNSCOPED, FOR THIS ONE CASE. The portal asks with no Nextcloud
		// user, so OpenRegister's RBAC answered nothing and the resident's
		// timeline was always empty. The caller proves the case is the
		// reader's before asking (see the docblock), and only the public
		// entries of the case asked for come back.
		return $coordinates->objectService->find(
			$caseId,
			new ObjectFindOptions(register: $coordinates->register, schema: $coordinates->schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end unscopedCase()

	/**
	 * Project every entry.
	 *
	 * @param mixed $entries The entries as OpenRegister answered them.
	 *
	 * @return array<int, array<string, mixed>> The public entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function projectAll(mixed $entries): array {
		$projected = [];
		foreach ((array)$entries as $entry) {
			$projected[] = $this->project(entry: $entry);
		}

		return $projected;
	}//end projectAll()

	/**
	 * One entry, cut down to what an applicant may be shown.
	 *
	 * @param mixed $entry The entry as OpenRegister answered it.
	 *
	 * @return array<string, mixed> The projection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function project(mixed $entry): array {
		$row = $entry;
		if (is_object($entry) === true && method_exists($entry, 'jsonSerialize') === true) {
			$row = $entry->jsonSerialize();
		}

		$row = (array)$row;

		return [
			'id' => (string)($row['uuid'] ?? ($row['id'] ?? '')),
			'kind' => (string)($row['kind'] ?? ''),
			'message' => (string)($row['message'] ?? ''),
			'fields' => (array)($row['fields'] ?? []),
			'occurredAt' => $this->moment(value: ($row['created'] ?? null)),
		];
	}//end project()

	/**
	 * A timestamp as a string, whichever shape it arrived in.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string The moment, or '' when there is none.
	 */
	private function moment(mixed $value): string {
		if ($value instanceof \DateTimeInterface === true) {
			return $value->format(\DateTimeInterface::ATOM);
		}

		return (string)($value ?? '');
	}//end moment()

	/**
	 * Resolve the further cases an entry also belongs on.
	 *
	 * A case that cannot be read is LEFT OUT rather than written as null:
	 * `writeToMany` takes resolved objects, and handing it a hole would write
	 * the note on some of the cases and fail on the rest, which is the exact
	 * half-write the endpoint's own contract refuses.
	 *
	 * @param TimelineCoordinates                               $coordinates The object service, register and case schema.
	 * @param array{caseId: string, relatedCaseIds: array<int, string>} $entry       The case already resolved, never
	 *                                                                               repeated, and the further cases.
	 *
	 * @return array<int, object> The resolved objects.
	 */
	private function relatedObjects(TimelineCoordinates $coordinates, array $entry): array {
		$resolved = [];
		$seen = [$entry['caseId'] => true];

		foreach ($entry['relatedCaseIds'] as $relatedId) {
			$relatedId = trim((string)$relatedId);
			if ($relatedId === '' || isset($seen[$relatedId]) === true) {
				continue;
			}

			$seen[$relatedId] = true;

			$object = $this->readRelated(coordinates: $coordinates, relatedId: $relatedId);
			if ($object === null) {
				continue;
			}

			$resolved[] = $object;
		}//end foreach

		return $resolved;
	}//end relatedObjects()

	/**
	 * Read one further case, or log and answer null when it cannot be read.
	 *
	 * @param TimelineCoordinates $coordinates The object service, register and case schema.
	 * @param string              $relatedId   The further case.
	 *
	 * @return mixed The case object, or null.
	 */
	private function readRelated(TimelineCoordinates $coordinates, string $relatedId): mixed {
		try {
			$object = $coordinates->objectService->find(
				$relatedId,
				new ObjectFindOptions(register: $coordinates->register, schema: $coordinates->schema)
			);
		} catch (Throwable $e) {
			$object = null;
		}

		if ($object === null) {
			$this->logger->warning(
				'Dossiq timeline: related case {case} could not be read, so the entry was not written on it',
				['app' => AppIdentity::APP_ID, 'case' => $relatedId],
			);
		}

		return $object;
	}//end readRelated()

	/**
	 * OpenRegister's timeline writer.
	 *
	 * DELIBERATELY NOT WRAPPED IN A TRY. A catch here that answered null would
	 * be a swallowing catch in `lib/Service`, which `ServiceCatchReturnsNullTest`
	 * counts against a ceiling that only goes down, and it would put a SECOND
	 * place in this class that decides an entry is not going to be written.
	 * {@see self::record()} already has that place, and it logs what happened.
	 * So the absence is asked about with `has()`, which answers rather than
	 * throws, and anything that still goes wrong inside `get()` travels to the
	 * one catch that reports it.
	 *
	 * @return object The writer.
	 *
	 * @throws \Throwable When the container cannot build it.
	 */
	private function writer(): object {
		return $this->container->get(self::WRITE_SERVICE);
	}//end writer()

	/**
	 * The object service, register and case schema, or null when unconfigured.
	 *
	 * @return TimelineCoordinates|null The three, or null.
	 */
	private function coordinates(): ?TimelineCoordinates {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settings->getConfigValue('register');
		$schema = $this->settings->getConfigValue('case_schema');
		if ((string)$register === '' || (string)$schema === '') {
			return null;
		}

		return new TimelineCoordinates(objectService: $objectService, register: $register, schema: $schema);
	}//end coordinates()

	/**
	 * Log a write that did not happen, without failing the act it recorded.
	 *
	 * @param array{kind: string, case: string, reason: string} $context The kind that was not written, the case and why.
	 *
	 * @return void
	 */
	private function soften(array $context): void {
		$this->logger->warning(
			'Dossiq timeline: no {kind} entry was written on case {case}, {reason}',
			(['app' => AppIdentity::APP_ID] + $context),
		);
	}//end soften()
}//end class
