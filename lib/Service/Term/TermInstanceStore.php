<?php

/**
 * Dossiq term instance store.
 *
 * Where a term instance lives: the register and the schema it is written to,
 * the one row behind an id, the latest clock on a case, every clock on a case,
 * and the write itself. A read that fails and a row that is not there are the
 * same answer everywhere except on the whole-case read, which refuses rather
 * than answering an empty list, because a case with no clocks and a case whose
 * clocks could not be read are opposite facts.
 *
 * Split out of {@see \OCA\Dossiq\Service\TermService}, which was over its
 * complexity ceiling. What is left there is the lifecycle of a term: creating
 * one, completing one, recording what happened to it. What moved here is where
 * all of that is kept.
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ResolvesSchemaStore;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Where a term instance is read and written.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermInstanceStore {

	use SearchesObjects;
	use ResolvesSchemaStore;

	/**
	 * The status of a term another term took over from.
	 */
	private const WITHDRAWN = 'withdrawn';

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService Register and schema ids, and the object service.
	 * @param LoggerInterface   $logger          Logger.
	 * @param IUserSession|null $userSession     Whether anybody is signed in; nobody means a write runs as the system.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Get TermijnInstance by id.
	 *
	 * @param string $termInstanceId Instance id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	public function read(string $termInstanceId): ?array {
		$store = $this->schemaStore(schemaKey: 'termijn_instance_schema');
		if ($store === null) {
			return null;
		}

		try {
			return $this->findIn(store: $store, termInstanceId: $termInstanceId);
		} catch (\Throwable $e) {
			$context = ['id' => $termInstanceId, 'error' => $e->getMessage()];
			$this->logger->warning('TermInstanceStore.read failed', $context);
			return null;
		}
	}//end read()

	/**
	 * Fetch the active TermijnInstance bound to a zaak (latest by start).
	 *
	 * A withdrawn term is not the active one. A statutory term written for a
	 * case withdraws the one the engine started when the case was filed
	 * (OneStatutoryTermPerCaseListener), and that engine term starts the day
	 * after receipt, so by start date alone it can sort above the term that
	 * took it over. A withdrawn row is answered only when every row is.
	 *
	 * @param string $caseId Case id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 * @spec openspec/specs/related-case-linking/spec.md#requirement-a-moved-term-is-offered-to-its-dependents-req-rcl-11
	 */
	public function latestForCase(string $caseId): ?array {
		$store = $this->schemaStore(schemaKey: 'termijn_instance_schema');
		if ($store === null) {
			return null;
		}

		try {
			$rows = $this->instancesOn(store: $store, caseId: $caseId);
		} catch (\Throwable $e) {
			return null;
		}

		if (count($rows) === 0) {
			return null;
		}

		return self::latestOf(rows: $rows);
	}//end latestForCase()

	/**
	 * The newest instance that is not withdrawn, else the newest one.
	 *
	 * @param non-empty-array<int, array<string, mixed>> $rows The case's term instances.
	 *
	 * @return array<string, mixed> The instance.
	 *
	 * @spec openspec/specs/related-case-linking/spec.md#requirement-a-moved-term-is-offered-to-its-dependents-req-rcl-11
	 */
	private static function latestOf(array $rows): array {
		$rows = self::newestFirst(rows: $rows);
		foreach ($rows as $row) {
			if ((string)($row['status'] ?? '') !== self::WITHDRAWN) {
				return $row;
			}
		}

		return $rows[0];
	}//end latestOf()

	/**
	 * Every TermijnInstance bound to a case, newest first.
	 *
	 * {@see self::latestForCase()} answers the ONE latest instance, which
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
	public function allForCase(string $caseId): array {
		$store = $this->schemaStore(schemaKey: 'termijn_instance_schema');
		if ($store === null || $caseId === '') {
			return [];
		}

		try {
			$rows = $this->instancesOn(store: $store, caseId: $caseId);
		} catch (\Throwable $e) {
			// NOT an empty list. A case with no clocks and a case whose clocks
			// could not be read are opposite facts, and the second rendered as
			// the first tells a handler there is no deadline.
			throw $this->unreadable(caseId: $caseId, failure: $e);
		}

		return self::newestFirst(rows: $rows);
	}//end allForCase()

	/**
	 * Persist an object to a configured schema.
	 *
	 * A write with nobody signed in (an install, an example set, a cron job)
	 * runs as the system: OpenRegister refuses a create by "Anonymous", and
	 * every case such a run made got no term (rehearsal R3, twelve times
	 * "TermInstanceStore persist failed" during the example set install). A
	 * write by a signed-in user keeps that user's rights.
	 *
	 * @param string $schemaConfigKey The schema config key (e.g. 'termijn_instance_schema').
	 * @param array<string, mixed> $object The payload.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function save(string $schemaConfigKey, array $object): ?array {
		$store = $this->schemaStore(schemaKey: $schemaConfigKey);
		if ($store === null) {
			return null;
		}

		try {
			return $this->saveAsSystem(store: $store, object: $object);
		} catch (\Throwable $e) {
			$context = ['schemaConfigKey' => $schemaConfigKey, 'error' => $e->getMessage()];
			$this->logger->error('TermInstanceStore persist failed', $context);
			return null;
		}
	}//end save()

	/**
	 * One term instance by id.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store          The instance store.
	 * @param string                                                          $termInstanceId The instance.
	 *
	 * @return array<string, mixed>|null The instance, null when it does not exist.
	 */
	private function findIn(array $store, string $termInstanceId): ?array {
		return $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			id: $termInstanceId
		);
	}//end findIn()

	/**
	 * Save an object, as the system when nobody is signed in.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store  The target store.
	 * @param array<string, mixed>                                            $object The payload.
	 *
	 * @return array<string, mixed>|null The saved object.
	 */
	private function saveAsSystem(array $store, array $object): ?array {
		return $this->asSystemWithoutUser(
			objectService: $store['objectService'],
			userSession: $this->userSession,
			operation: fn (): ?array => $this->saveAsNobodyOrCaller(store: $store, object: $object)
		);
	}//end saveAsSystem()

	/**
	 * Save without RBAC when nobody is signed in, else with the caller's rights.
	 *
	 * With nobody signed in the save runs as the system (REQ-CM-83), but inside
	 * OpenRegister's anonymous evaluation scope, where a portal filing is saved,
	 * runAsSystem() does not elevate; only the bypass writes the term there.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store  Where to write.
	 * @param array<string, mixed>                                            $object The term object.
	 *
	 * @return array<string, mixed>|null The stored object.
	 */
	private function saveAsNobodyOrCaller(array $store, array $object): ?array {
		if ($this->userSession !== null && $this->userSession->getUser() === null) {
			return $this->saveObjectAsArrayUnscoped(
				objectService: $store['objectService'],
				write: new ObjectWrite(register: $store['register'], schema: $store['schema'], object: $object)
			);
		}

		return $this->saveObjectAsArray(
			objectService: $store['objectService'],
			write: new ObjectWrite(register: $store['register'], schema: $store['schema'], object: $object)
		);
	}//end saveAsNobodyOrCaller()

	/**
	 * Every term instance bound to a case, as stored.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store  The instance store.
	 * @param string                                                          $caseId The case.
	 *
	 * @return array<int, array<string, mixed>> The instances.
	 */
	private function instancesOn(array $store, string $caseId): array {
		return $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			filters: ['case' => $caseId]
		);
	}//end instancesOn()

	/**
	 * Instances ordered by start date, newest first.
	 *
	 * @param array<int, array<string, mixed>> $rows The instances.
	 *
	 * @return array<int, array<string, mixed>> The instances, newest start first.
	 */
	private static function newestFirst(array $rows): array {
		usort(
			$rows,
			static fn (array $a, array $b): int
				=> strcmp((string)($b['startDate'] ?? ''), (string)($a['startDate'] ?? ''))
		);

		return $rows;
	}//end newestFirst()

	/**
	 * Who a term event is recorded for: the signed-in user in place of the default 'system'.
	 *
	 * A pause, an extension or a completion a handler asks for is theirs. Only a
	 * run without a session (a background job, the engine's timer) stays 'system',
	 * and a role a caller names on purpose ('supervisor') is kept.
	 *
	 * @param string $actor The actor the caller passed.
	 *
	 * @return string The actor to record.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function actorFor(string $actor): string {
		$user = $this->userSession?->getUser();
		if ($actor !== 'system' || $user === null) {
			return $actor;
		}

		return $user->getUID();
	}//end actorFor()

	/**
	 * The refusal for a case whose terms could not be read, logged.
	 *
	 * @param string     $caseId  The case.
	 * @param \Throwable $failure What went wrong.
	 *
	 * @return RefusedException The refusal to throw.
	 */
	private function unreadable(string $caseId, \Throwable $failure): RefusedException {
		$this->logger->warning(
			'TermInstanceStore.allForCase lookup failed, so the read is refused',
			['case' => $caseId, 'error' => $failure->getMessage()]
		);

		return new RefusedException(
			rule: 'term-instances-unreadable',
			sentence: 'The terms on this case could not be read.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $failure,
		);
	}//end unreadable()
}//end class
