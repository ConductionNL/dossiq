<?php

/**
 * Parity harness: CaseAccessGuard against the declared case authorization block.
 *
 * Runs the old guard and the OpenRegister question over the fixture matrix of
 * design D-1 of case-access-declared-not-guarded, and reports every row where
 * they differ. The OpenRegister side is the case schema's `authorization` block
 * as dossiq ships and projects it: the register fragments merged onto the
 * monolith, CaseTeamAccessRules' handling-team entries appended, and the
 * AssignedGroupReadRows matrix rows of the user. It is evaluated by a small
 * model of OpenRegister's rule grammar (administrator, group, `match` with
 * `$userId` and `$in`, matrix rows with `where`, a grant on read), because
 * OpenRegister itself is not loaded in dossiq's unit suite. The live check of
 * the same matrix against OpenRegister main is task 4.2.
 *
 * Read compares `hasCaseReadAccess` with `read`; mutation compares
 * `hasCaseMutationAccess` with the declared `handle` verb (Ruben, 5 December
 * 2026, option b). `update` is printed beside it to show the row the decision
 * keeps out: a handling team edits through the object API, it does not handle.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/case-access-declared-not-guarded/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Access;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Access\AssignedGroupReadRows;
use OCA\Dossiq\Service\Access\CaseTeamAccessRules;
use OCA\Dossiq\Service\Access\CaseTypeRightsMatrixRows;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The D-1 fixture matrix, guard against declaration.
 */
class CaseAccessParityTest extends TestCase {

	/**
	 * The case type of every fixture case, with one handling team.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE_TYPE = ['id' => 'ct-1', 'handling' => ['teams' => ['team-woo']]];

	/**
	 * Who is in which group.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const GROUPS = [
		'admin' => ['admin'],
		'alice' => ['dossiq-medewerkers'],
		'gina' => [],
		'tom' => ['team-woo'],
		'gerda' => ['afdeling-x'],
		'mallory' => ['dossiq-medewerkers'],
	];

	/**
	 * Who holds an OpenRegister grant on the case (directly or through its parent).
	 *
	 * @var array<int, string>
	 */
	private const GRANTED = ['gina'];

	/**
	 * The rows where the two may differ, each with the decision that changes it.
	 *
	 * @var array<string, string>
	 */
	private const ACCEPTED = [
		'administrator, OpenRegister absent / read' => 'D-2: an unanswerable question is no for everyone; the guard\'s admin shortcut answered without the case',
		'administrator, OpenRegister absent / handle' => 'D-2: same; an administrator cannot act on a case OpenRegister cannot load either',
	];

	/**
	 * Every row of the matrix: guard and declaration agree on read and on handle, except an accepted row.
	 *
	 * @return void
	 */
	public function testGuardAndDeclarationAgreeOnEveryRow(): void {
		$differences = [];
		foreach ($this->rows() as $label => [$uid, $case, $openRegister]) {
			$guard = $this->guard(case: $case, openRegister: $openRegister);
			$user = $this->user(uid: $uid);
			$pairs = [
				'read' => [$guard->hasCaseReadAccess('case-1', $user), $this->declared(action: 'read', uid: $uid, case: $openRegister ? $case : null)],
				CaseAccessQuestionInterface::HANDLE => [
					$guard->hasCaseMutationAccess('case-1', $user),
					$this->declared(action: CaseAccessQuestionInterface::HANDLE, uid: $uid, case: $openRegister ? $case : null),
				],
			];
			foreach ($pairs as $verb => [$old, $new]) {
				$row = $label . ' / ' . $verb;
				if ($old !== $new && isset(self::ACCEPTED[$row]) === false) {
					$differences[] = sprintf('%s: guard %s, declared %s', $row, var_export($old, true), var_export($new, true));
				}
			}
		}

		$this->assertSame([], $differences, "Rows where the guard and the declaration differ:\n" . implode("\n", $differences));
	}//end testGuardAndDeclarationAgreeOnEveryRow()

	/**
	 * The decision row: a handling team may update through the object API, and may not handle.
	 *
	 * @return void
	 */
	public function testHandlingTeamUpdatesButDoesNotHandle(): void {
		$case = $this->case(confidentiality: 'intern');

		$this->assertTrue($this->declared(action: 'update', uid: 'tom', case: $case));
		$this->assertFalse($this->declared(action: CaseAccessQuestionInterface::HANDLE, uid: 'tom', case: $case));
		$this->assertFalse($this->guard(case: $case, openRegister: true)->hasCaseMutationAccess('case-1', $this->user(uid: 'tom')));
	}//end testHandlingTeamUpdatesButDoesNotHandle()

	/**
	 * The shipped block declares the fail posture and a handle verb no team entry reaches.
	 *
	 * @return void
	 */
	public function testBlockDeclaresClosedPostureAndAssigneeOnlyHandle(): void {
		$block = $this->shippedBlock();

		$this->assertSame('closed', ($block['onUndecidable'] ?? null));
		$this->assertSame([['group' => 'authenticated', 'match' => ['assignee' => '$userId']]], $block[CaseAccessQuestionInterface::HANDLE]);
		$this->assertNotContains(CaseAccessQuestionInterface::HANDLE, CaseTeamAccessRules::TEAM_ACTIONS);
	}//end testBlockDeclaresClosedPostureAndAssigneeOnlyHandle()

	/**
	 * The matrix of design D-1.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}> Label to uid, case and whether OpenRegister answers.
	 */
	private function rows(): array {
		$rows = [
			'administrator' => ['admin', $this->case(confidentiality: 'intern'), true],
			'assignee' => ['alice', $this->case(confidentiality: 'intern'), true],
			'grant holder' => ['gina', $this->case(confidentiality: 'intern'), true],
			'handling team member' => ['tom', $this->case(confidentiality: 'intern'), true],
			'stranger' => ['mallory', $this->case(confidentiality: 'intern'), true],
			'assignee, OpenRegister absent' => ['alice', $this->case(confidentiality: 'intern'), false],
			'administrator, OpenRegister absent' => ['admin', $this->case(confidentiality: 'intern'), false],
		];
		foreach (CaseTypeRightsMatrixRows::LEVELS as $level) {
			$rows['assignedGroup member at ' . $level] = ['gerda', $this->case(confidentiality: $level), true];
		}

		return $rows;
	}//end rows()

	/**
	 * One fixture case.
	 *
	 * @param string $confidentiality Its confidentiality level.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function case(string $confidentiality): array {
		return [
			'id' => 'case-1',
			'caseType' => 'ct-1',
			'assignee' => 'alice',
			'assignedGroup' => 'afdeling-x',
			'confidentiality' => $confidentiality,
		];
	}//end case()

	/**
	 * The declared answer, as OpenRegister's grammar evaluates the block.
	 *
	 * An administrator passes on every verb, as OpenRegister's own admin rule.
	 * With OpenRegister absent there is no answer, and the posture is closed:
	 * no, also for the administrator (the guard's admin shortcut is checked
	 * against that row).
	 *
	 * @param string                    $action The verb.
	 * @param string                    $uid    The user.
	 * @param array<string, mixed>|null $case   The case, null when OpenRegister cannot answer.
	 *
	 * @return bool The answer.
	 */
	private function declared(string $action, string $uid, ?array $case): bool {
		if ($case === null) {
			return false;
		}

		$groups = (self::GROUPS[$uid] ?? []);
		if (in_array('admin', $groups, true) === true
			|| ($action === 'read' && in_array($uid, self::GRANTED, true) === true)
		) {
			return true;
		}

		foreach (($this->projectedBlock()[$action] ?? []) as $entry) {
			if ($this->entryAdmits(entry: $entry, uid: $uid, case: $case) === true) {
				return true;
			}
		}

		foreach ($this->matrixRows(uid: $uid) as $row) {
			if (in_array($action, $row['actions'], true) === true
				&& in_array(($case['assignedGroup'] ?? null), $row['values'], true) === true
				&& in_array(($case['confidentiality'] ?? null), $row['where']['confidentiality']['$in'], true) === true
			) {
				return true;
			}
		}

		return false;
	}//end declared()

	/**
	 * Whether one rule entry admits the user on the case.
	 *
	 * @param mixed                $entry The entry: a group name, or a group with a match.
	 * @param string               $uid   The user.
	 * @param array<string, mixed> $case  The case.
	 *
	 * @return bool True when it admits.
	 */
	private function entryAdmits(mixed $entry, string $uid, array $case): bool {
		if (is_string($entry) === true) {
			return $this->inGroup(uid: $uid, group: $entry);
		}

		if ($this->inGroup(uid: $uid, group: (string)($entry['group'] ?? '')) === false) {
			return false;
		}

		foreach (($entry['match'] ?? []) as $field => $condition) {
			$value = ($case[$field] ?? null);
			if ($condition === '$userId') {
				$condition = $uid;
			}

			$admits = is_array($condition) === true
				? in_array($value, ($condition['$in'] ?? []), true)
				: ($value === $condition);
			if ($admits === false) {
				return false;
			}
		}

		return true;
	}//end entryAdmits()

	/**
	 * Group membership, with `authenticated` holding every signed-in user.
	 *
	 * @param string $uid   The user.
	 * @param string $group The group.
	 *
	 * @return bool True when a member.
	 */
	private function inGroup(string $uid, string $group): bool {
		return ($group === 'authenticated' || in_array($group, (self::GROUPS[$uid] ?? []), true) === true);
	}//end inGroup()

	/**
	 * The shipped block: the register fragments merged onto the monolith.
	 *
	 * @return array<string, mixed> The case schema's authorization block.
	 */
	private function shippedBlock(): array {
		$settings = __DIR__ . '/../../../lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');

		return ($merged['components']['schemas']['case']['authorization'] ?? []);
	}//end shippedBlock()

	/**
	 * The block as the projector holds it: the shipped block plus the handling-team entries.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function projectedBlock(): array {
		return (new CaseTeamAccessRules())->block(
			shipped: $this->shippedBlock(),
			caseTypes: [['id' => self::CASE_TYPE['id'], 'teams' => self::CASE_TYPE['handling']['teams']]]
		);
	}//end projectedBlock()

	/**
	 * The assignedGroup read rows dossiq hands OpenRegister for this user.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function matrixRows(string $uid): array {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user(uid: $uid));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn((self::GROUPS[$uid] ?? []));

		return (new AssignedGroupReadRows(session: $session, groups: $groups))->rows();
	}//end matrixRows()

	/**
	 * The guard, over one case, with or without OpenRegister.
	 *
	 * @param array<string, mixed> $case         The case.
	 * @param bool                 $openRegister Whether OpenRegister answers.
	 *
	 * @return CaseAccessGuard The guard.
	 */
	private function guard(array $case, bool $openRegister): CaseAccessGuard {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', '14'],
				['case_schema', '', '24'],
				['case_type_schema', '', '25'],
			]
		);
		$settings->method('getObjectService')->willReturn($openRegister ? $this->objectService(case: $case) : null);
		$settings->method('getObjectGrantResolver')->willReturn($openRegister ? $this->grants() : null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array('admin', (self::GROUPS[$uid] ?? []), true));
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => in_array($group, (self::GROUPS[$uid] ?? []), true));

		return new CaseAccessGuard(settingsService: $settings, groupManager: $groups, logger: $this->createMock(LoggerInterface::class));
	}//end guard()

	/**
	 * An object service that finds the case and its case type.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return object The double.
	 */
	private function objectService(array $case): object {
		return new class($case, self::CASE_TYPE) {

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $case     The case.
			 * @param array<string, mixed> $caseType Its case type.
			 */
			public function __construct(
				private readonly array $case,
				private readonly array $caseType,
			) {
			}

			/**
			 * Find by id.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       Ignored.
			 * @param bool                   $_rbac         Ignored.
			 * @param bool                   $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>|null The object.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				return match ($id) {
					'case-1' => $this->case,
					'ct-1' => $this->caseType,
					default => null,
				};
			}
		};
	}//end objectService()

	/**
	 * A grant resolver that knows the grant holders.
	 *
	 * @return ObjectGrantResolverInterface The double.
	 */
	private function grants(): ObjectGrantResolverInterface {
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->method('isGranted')->willReturnCallback(
			static fn (GrantLookup $lookup, string $action = 'read'): bool => ($action === 'read' && in_array($lookup->userId, self::GRANTED, true) === true)
		);

		return $grants;
	}//end grants()

	/**
	 * A user double.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The double.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()
}//end class
