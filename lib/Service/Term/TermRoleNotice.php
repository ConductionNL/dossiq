<?php

/**
 * Dossiq Term Role Notice.
 *
 * When a case's term runs out, tells the people who hold the role its case type
 * names for an overdue case (the complaints coordinator), and records on the case
 * when that happened, so the case page can say so.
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
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTime;
use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FindsInConfiguredSchema;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Escalates an overdue case to the role its case type names (`overdueEscalation`).
 *
 * The case type declares `overdueEscalation: { genericRole }`; on the rung where the
 * term runs out, every Nextcloud user holding a role of that generic kind on the case
 * is told, and the case records `overdueEscalatedAt`, `overdueEscalatedTo` and the
 * role's name in `overdueEscalatedRole` (the notice under Verlopen names it). A case
 * type without the declaration, or a case nobody holds that role on, is left alone.
 * A case already escalated is not escalated again.
 *
 * @spec openspec/specs/complaint-management/spec.md
 */
class TermRoleNotice {
	use SearchesObjects;
	use FindsInConfiguredSchema;

	/**
	 * How many roles of one case are read.
	 */
	private const ROLE_WINDOW = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settingsService Reaches OpenRegister and the configured schemas.
	 * @param CaseFieldWriter      $writer          Patches the case.
	 * @param INotificationManager $notifications   Sends the notifications.
	 * @param IUserManager         $users           Tells a Nextcloud user from a contact reference.
	 * @param LoggerInterface      $logger          The logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseFieldWriter $writer,
		private readonly INotificationManager $notifications,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Escalate the instance's case when this rung is the one where its term runs out.
	 *
	 * @param array<string, mixed> $instance  The TermijnInstance.
	 * @param int                  $threshold The rung, in days before the deadline.
	 *
	 * @return bool Whether anybody was told.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function tell(array $instance, int $threshold): bool {
		if ($threshold !== 0) {
			return false;
		}

		$caseId = (string)($instance['case'] ?? '');
		try {
			return $this->escalate(caseId: $caseId);
		} catch (Throwable $e) {
			// The rung is already recorded by the caller; an escalation that could not go out is for an operator.
			$this->logger->error(
				'Dossiq termijn: the overdue escalation failed: '.$e->getMessage(),
				['case' => $caseId]
			);

			return false;
		}
	}//end tell()

	/**
	 * Tell the case's holders of the declared role, and record it on the case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return bool Whether anybody was told.
	 */
	private function escalate(string $caseId): bool {
		[$case, $genericRole] = $this->escalationTarget(caseId: $caseId);
		if ($genericRole === '') {
			return false;
		}

		[$users, $roleName] = $this->reachableHolders(caseId: $caseId, genericRole: $genericRole);
		if ($users === []) {
			return false;
		}

		$this->notifyAll(users: $users, overdue: ['caseId' => $caseId, 'deadline' => (string)($case['deadline'] ?? '')]);
		$this->record(case: $case, users: $users, roleName: $roleName);

		return true;
	}//end escalate()

	/**
	 * The case and the role it escalates to; no role for an unknown case, a
	 * case already escalated, or a case type that declares none.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array{0: array<string, mixed>, 1: string} The case and the generic role.
	 */
	private function escalationTarget(string $caseId): array {
		$case = ($this->findInConfiguredSchema(schemaKey: 'case_schema', id: $caseId) ?? []);
		if ($case === [] || (string)($case['overdueEscalatedAt'] ?? '') !== '') {
			return [[], ''];
		}

		return [$case, $this->escalationRole(case: $case)];
	}//end escalationTarget()

	/**
	 * The holders of the role on the case, logged when there are none.
	 *
	 * @param string $caseId      The case.
	 * @param string $genericRole The generic role kind.
	 *
	 * @return array{0: array<int, string>, 1: string} The user ids and the role's name.
	 */
	private function reachableHolders(string $caseId, string $genericRole): array {
		$holders = $this->holders(caseId: $caseId, genericRole: $genericRole);
		if ($holders[0] === []) {
			$this->logger->info('Dossiq termijn: an overdue case has nobody in the role to escalate to', ['case' => $caseId, 'role' => $genericRole]);
		}

		return $holders;
	}//end reachableHolders()

	/**
	 * The generic role the case's type escalates an overdue case to.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The role, or '' when the case type declares none.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	private function escalationRole(array $case): string {
		$type = ($this->findInConfiguredSchema(schemaKey: 'case_type_schema', id: (string)($case['caseType'] ?? '')) ?? []);

		return self::declaredRole(caseType: $type);
	}//end escalationRole()

	/**
	 * Tell every holder of the role that the case is overdue.
	 *
	 * @param array<int, string>                      $users   The holders' user ids.
	 * @param array{caseId: string, deadline: string} $overdue The case uuid, and the deadline that passed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	private function notifyAll(array $users, array $overdue): void {
		foreach ($users as $user) {
			$this->send(...$overdue, userId: $user);
		}
	}//end notifyAll()

	/**
	 * The generic role a case type escalates an overdue case to, or ''.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return string The generic role.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public static function declaredRole(array $caseType): string {
		$declared = ($caseType['overdueEscalation'] ?? null);
		if (is_array($declared) === false || is_string($declared['genericRole'] ?? null) === false) {
			return '';
		}

		return trim($declared['genericRole']);
	}//end declaredRole()

	/**
	 * The Nextcloud users who hold a role of the generic kind on the case, each once,
	 * and the name of the role type they hold it under (the first one's).
	 *
	 * @param string $caseId      The case.
	 * @param string $genericRole The generic role kind.
	 *
	 * @return array{0: array<int, string>, 1: string} The user ids and the role's name.
	 */
	private function holders(string $caseId, string $genericRole): array {
		$roles = $this->roleRows(caseId: $caseId);
		$types = $this->typesOf(roles: $roles);
		$held = array_filter(
			$roles,
			fn (array $role): bool => $this->heldByUser(role: $role, wanted: ['types' => $types, 'genericRole' => $genericRole])
		);
		$users = array_unique(array_map(static fn (array $role): string => (string)($role['participant'] ?? ''), $held));

		return [array_values($users), self::firstRoleName(held: $held, types: $types)];
	}//end holders()

	/**
	 * Whether a role row is of the generic kind and held by a Nextcloud user.
	 *
	 * @param array<string, mixed>                                                     $role   The role row.
	 * @param array{types: array<string, array<string, mixed>>, genericRole: string} $wanted The role types by id, and the generic role kind.
	 *
	 * @return bool
	 */
	private function heldByUser(array $role, array $wanted): bool {
		$type = $wanted['types'][(string)($role['roleType'] ?? '')];
		return (string)($type['genericRole'] ?? '') === $wanted['genericRole']
			&& $this->isUser(participant: (string)($role['participant'] ?? '')) === true;
	}//end heldByUser()

	/**
	 * The first non-empty name among the role types of the held roles.
	 *
	 * @param array<int, array<string, mixed>>    $held  The held role rows, in order.
	 * @param array<string, array<string, mixed>> $types The role types by id.
	 *
	 * @return string
	 */
	private static function firstRoleName(array $held, array $types): string {
		foreach ($held as $role) {
			$name = trim((string)($types[(string)($role['roleType'] ?? '')]['name'] ?? ''));
			if ($name !== '') {
				return $name;
			}
		}

		return '';
	}//end firstRoleName()

	/**
	 * The role rows of a case; none when OpenRegister or the role schema is not configured.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function roleRows(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('role_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['case' => $caseId, '_limit' => self::ROLE_WINDOW],
		);
	}//end roleRows()

	/**
	 * The role type of each role row, keyed by the type id; an unreadable type is empty.
	 *
	 * @param array<int, array<string, mixed>> $roles The role rows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function typesOf(array $roles): array {
		$types = [];
		foreach ($roles as $role) {
			$typeId = (string)($role['roleType'] ?? '');
			$types[$typeId] ??= ($this->findInConfiguredSchema(schemaKey: 'role_type_schema', id: $typeId) ?? []);
		}

		return $types;
	}//end typesOf()

	/**
	 * Whether the participant is an existing Nextcloud user.
	 *
	 * @param string $participant The participant's id.
	 *
	 * @return bool
	 */
	private function isUser(string $participant): bool {
		return $participant !== '' && $this->users->userExists($participant) === true;
	}//end isUser()

	/**
	 * Tell one user that a case they hold the role on has run out of its term.
	 *
	 * @param string $userId   The user.
	 * @param string $caseId   The case.
	 * @param string $deadline The deadline that passed.
	 *
	 * @return void
	 */
	private function send(string $userId, string $caseId, string $deadline): void {
		$notification = $this->notifications->createNotification();
		$notification
			->setApp(AppIdentity::APP_ID)
			->setUser($userId)
			->setDateTime(new DateTime())
			->setObject('case', $caseId)
			->setSubject(NotifierInterface::SUBJECT_TERM_EXCEEDED, ['caseId' => $caseId, 'daysRemaining' => 0, 'deadline' => $deadline]);
		$this->notifications->notify($notification);
	}//end send()

	/**
	 * Record on the case when it was escalated, to whom, and under which role.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param array<int, string>   $users    The users told.
	 * @param string               $roleName The role type's name ('' when it has none).
	 *
	 * @return void
	 */
	private function record(array $case, array $users, string $roleName): void {
		$this->writer->write(
			target: [
				'objectService' => $this->settingsService->getObjectService(),
				'register'      => (string)$this->settingsService->getConfigValue('register'),
				'schema'        => (string)$this->settingsService->getConfigValue('case_schema'),
				'case'          => $case,
			],
			changes: [
				'overdueEscalatedAt' => (new DateTimeImmutable())->format('c'),
				'overdueEscalatedTo' => $users,
				'overdueEscalatedRole' => $roleName,
			],
		);
	}//end record()
}//end class
