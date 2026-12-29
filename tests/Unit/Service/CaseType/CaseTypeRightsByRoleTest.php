<?php

/**
 * Case type rights by role tests
 *
 * Board DqCaseTypeOverview's Rechten card: one row per role, with what the
 * role may do read off the rights matrix (department x role x
 * confidentiality x verbs).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseType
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Access\OrganisationRoles;
use OCA\Dossiq\Service\CaseType\CaseTypeRightsByRole;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseType\RoleMandateCeilings;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\RoleHolders;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The rights matrix projected per role.
 *
 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\CaseTypeRightsByRole::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\OrganisationRoles::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\RoleMandateCeilings::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseTypeRightsByRoleTest extends TestCase {

	/**
	 * Build the service over a case type with this matrix.
	 *
	 * @param array<int, array<string, mixed>>|null $matrix The rights matrix, null for no case type.
	 *
	 * @return CaseTypeRightsByRole
	 */
	private function service(?array $matrix, array $mandates = [], bool $registerUnreadable = false, array $acts = []): CaseTypeRightsByRole {
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn(
			$matrix === null ? [] : ['id' => 'ct-1', 'slug' => 'omgevingsvergunning', 'rightsMatrix' => $matrix, 'decisionActs' => $acts]
		);
		$resolver->method('statusTypesFor')->willReturn([['id' => 'st-1', 'name' => 'Fase 1'], ['id' => 'st-2', 'name' => ['nl' => 'Fase 2', 'en' => 'Phase 2']]]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$roles = $this->getMockBuilder(OrganisationRoles::class)->disableOriginalConstructor()->onlyMethods(['all'])->getMock();
		$roles->method('all')->willReturn([['id' => 'r-vv', 'roleName' => 'Vergunningverlener'], ['id' => 'r-intake', 'roleName' => 'Intaker']]);

		return new CaseTypeRightsByRole(resolver: $resolver, l10n: $l10n, ceilings: $this->ceilings(mandates: $mandates, unreadable: $registerUnreadable, roles: $roles, l10n: $l10n));
	}//end service()

	/**
	 * The Decide cells over a fake decidiq: each role key has one holder, `acct-<key>`,
	 * who holds the mandates naming that key, as decidiq authorities.
	 *
	 * @param array<int, array<string, mixed>> $mandates   Rows `{ mandateeRole, terms: { plafondCents, acts } }`.
	 * @param bool                             $unreadable Whether decidiq cannot answer.
	 * @param OrganisationRoles                $roles      The roles.
	 * @param IL10N                            $l10n       The words.
	 *
	 * @return RoleMandateCeilings
	 */
	private function ceilings(array $mandates, bool $unreadable, OrganisationRoles $roles, IL10N $l10n): RoleMandateCeilings {
		$held = [];
		foreach ($mandates as $mandate) {
			$authority = ['allocation' => 'd-' . count($held), 'acts' => (array)($mandate['terms']['acts'] ?? ['any-act'])];
			if (array_key_exists('plafondCents', (array)($mandate['terms'] ?? [])) === true) {
				$authority['ceilingCents'] = $mandate['terms']['plafondCents'];
			}

			$held['acct-' . (string)($mandate['mandateeRole'] ?? '')][] = $authority;
		}

		$holders = $this->createMock(RoleHolders::class);
		$holders->method('holdersOf')->willReturnCallback(
			static fn (array $keys): array => array_map(static fn (string $key): string => 'acct-' . $key, $keys)
		);
		$decidiq = $this->createMock(DecidiqMandates::class);
		$decidiq->method('heldBy')->willReturnCallback(static fn (string $account): ?array => $unreadable === true ? null : ($held[$account] ?? []));

		return new RoleMandateCeilings(mandates: $decidiq, holders: $holders, roles: $roles, l10n: $l10n);
	}//end ceilings()


	/**
	 * One row per role, in the order the roles first appear.
	 *
	 * @return void
	 */
	public function testOneRowPerRole(): void {
		$rows = $this->service(
			[
				['department' => 'Vergunningen', 'role' => 'Vergunningverlener', 'confidentiality' => 'openbaar', 'actions' => ['read', 'list', 'update', 'create', 'delete']],
				['department' => 'Vergunningen', 'role' => 'Intaker', 'confidentiality' => 'openbaar', 'actions' => ['read', 'create']],
				['department' => 'Toezicht', 'role' => 'Vergunningverlener', 'confidentiality' => 'vertrouwelijk', 'actions' => ['read']],
			]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame(['Vergunningverlener', 'Intaker'], array_column($rows, 'role'));
	}//end testOneRowPerRole()

	/**
	 * See cases names the departments the role reads in; handle, decide and
	 * documents follow the verbs granted in any of the role's rows.
	 *
	 * @return void
	 */
	public function testColumnsFromTheVerbs(): void {
		$rows = $this->service(
			[
				['department' => 'Vergunningen', 'role' => 'Vergunningverlener', 'confidentiality' => 'openbaar', 'actions' => ['read', 'update', 'decide', 'delete']],
				['department' => 'Toezicht', 'role' => 'Vergunningverlener', 'confidentiality' => 'openbaar', 'actions' => ['list']],
				['department' => 'Vergunningen', 'role' => 'Intaker', 'confidentiality' => 'openbaar', 'actions' => ['read', 'create']],
				['department' => '*', 'role' => 'Toezichthouder', 'confidentiality' => 'openbaar', 'actions' => ['read']],
				['department' => 'Vergunningen', 'role' => 'Archivaris', 'confidentiality' => 'openbaar', 'actions' => ['export']],
			]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame(
			['role' => 'Vergunningverlener', 'seeCases' => 'Vergunningen, Toezicht', 'handle' => 'All phases', 'decide' => 'No', 'documents' => 'All'],
			$rows[0]
		);
		$this->assertSame(
			['role' => 'Intaker', 'seeCases' => 'Vergunningen', 'handle' => 'All phases', 'decide' => 'No', 'documents' => 'Add'],
			$rows[1]
		);
		$this->assertSame(
			['role' => 'Toezichthouder', 'seeCases' => 'All (cases)', 'handle' => 'No', 'decide' => 'No', 'documents' => 'Read'],
			$rows[2]
		);
		$this->assertSame(
			['role' => 'Archivaris', 'seeCases' => 'No', 'handle' => 'No', 'decide' => 'No', 'documents' => 'No'],
			$rows[3]
		);
	}//end testColumnsFromTheVerbs()

	/**
	 * A role limited to statuses names them, a language-map name read as text
	 * (r31 DqCaseTypeOverview printed "Array").
	 *
	 * @return void
	 */
	public function testHandleNamesItsStatusesAsText(): void {
		$rows = $this->service(
			[['department' => 'Vergunningen', 'role' => 'Intaker', 'confidentiality' => 'openbaar', 'actions' => ['read', 'update'], 'statuses' => ['st-1', 'st-2']]]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame('Fase 1, Fase 2', $rows[0]['handle']);
	}//end testHandleNamesItsStatusesAsText()

	/**
	 * A row past its end date grants nothing any more.
	 *
	 * @return void
	 */
	public function testAnExpiredRowGrantsNothing(): void {
		$rows = $this->service(
			[
				['department' => 'Vergunningen', 'role' => 'Intaker', 'confidentiality' => 'openbaar', 'actions' => ['read'], 'until' => '2000-01-01'],
			]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame([], $rows);
	}//end testAnExpiredRowGrantsNothing()

	/**
	 * No case type answers null; a type without a matrix answers no rows.
	 *
	 * @return void
	 */
	public function testNoCaseTypeAndNoMatrix(): void {
		$this->assertNull($this->service(null)->rowsFor(caseTypeId: 'ct-x'));
		$this->assertSame([], $this->service([])->rowsFor(caseTypeId: 'ct-1'));
	}//end testNoCaseTypeAndNoMatrix()

	/**
	 * The board's Rights card: own team, a phase, a mandate ceiling, document rights.
	 *
	 * @return void
	 */
	public function testTheBoardsRightsCard(): void {
		$rows = $this->service(
			[
				['department' => '$ownTeam', 'role' => 'Intaker', 'confidentiality' => 'intern', 'actions' => ['read', 'update'], 'statuses' => ['st-1'], 'documentActions' => ['read', 'add']],
				['department' => '*', 'role' => 'r-vv', 'confidentiality' => 'geheim', 'actions' => ['read', 'update'], 'documentActions' => ['read', 'add', 'delete']],
				['department' => '*', 'role' => 'Toezichthouder', 'confidentiality' => 'intern', 'actions' => ['read'], 'documentActions' => ['read']],
			],
			[
				['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 5000000]],
				['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 1000000]],
			]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame(
			[
				['role' => 'Intaker', 'seeCases' => 'Own team', 'handle' => 'Fase 1', 'decide' => 'No', 'documents' => 'Add'],
				['role' => 'r-vv', 'seeCases' => 'All (cases)', 'handle' => 'All phases', 'decide' => 'Up to € 50.000', 'documents' => 'All'],
				['role' => 'Toezichthouder', 'seeCases' => 'All (cases)', 'handle' => 'No', 'decide' => 'No', 'documents' => 'Read'],
			],
			$rows
		);
	}//end testTheBoardsRightsCard()

	/**
	 * A mandate without a ceiling is Unlimited; a role named by name finds a mandate on its id.
	 *
	 * @return void
	 */
	public function testAMandateWithoutACeilingIsUnlimited(): void {
		$rows = $this->service(
			[['department' => '*', 'role' => 'Vergunningverlener', 'confidentiality' => 'intern', 'actions' => ['read']]],
			[['mandateeRole' => 'r-vv', 'terms' => []]]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame('Unlimited', $rows[0]['decide']);
	}//end testAMandateWithoutACeilingIsUnlimited()

	/**
	 * An unreadable mandate register says Unknown, not No.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsUnknown(): void {
		$rows = $this->service(
			[['department' => '*', 'role' => 'Intaker', 'confidentiality' => 'intern', 'actions' => ['read']]],
			[],
			true
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame('Unknown', $rows[0]['decide']);
	}//end testAnUnreadableRegisterIsUnknown()
	/**
	 * A stored matrix that is not a list grants nothing, and so does a row
	 * that names no role: neither becomes a row of the card.
	 *
	 * @return void
	 */
	public function testAMalformedMatrixGrantsNothing(): void {
		$this->assertSame([], $this->serviceOverRow(row: ['id' => 'ct-1', 'rightsMatrix' => 'read everything'])->rowsFor(caseTypeId: 'ct-1'));

		$rows = $this->serviceOverRow(
			row: ['id' => 'ct-1', 'rightsMatrix' => [
				'not a row',
				['department' => 'Vergunningen', 'role' => '', 'actions' => ['read']],
				['department' => 'Vergunningen', 'role' => ['Intaker'], 'actions' => ['read']],
				['department' => 'Vergunningen', 'role' => 'Intaker', 'actions' => ['read']],
			]]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame(['Intaker'], array_column($rows, 'role'));
	}//end testAMalformedMatrixGrantsNothing()

	/**
	 * A status with no name in any language is named by its id, never by "".
	 *
	 * @return void
	 */
	public function testAnUnnamedStatusIsNamedByItsId(): void {
		$rows = $this->serviceOverRow(
			row: ['id' => 'ct-1', 'rightsMatrix' => [['department' => 'Vergunningen', 'role' => 'Intaker', 'actions' => ['update'], 'statuses' => ['st-9', 'st-1']]]],
			statuses: [['id' => 'st-1', 'name' => 'Fase 1'], ['@self' => ['id' => 'st-9'], 'name' => '  ']]
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame('st-9, Fase 1', $rows[0]['handle']);
	}//end testAnUnnamedStatusIsNamedByItsId()

	/**
	 * Only authorities for an act the case type declares count; a case type that
	 * declares no act counts every authority.
	 *
	 * @return void
	 */
	public function testOnlyAuthoritiesForTheCaseTypesActsCount(): void {
		$matrix = [['department' => '*', 'role' => 'r-vv', 'confidentiality' => 'intern', 'actions' => ['read']]];

		$cell = fn (array $acts, array $declared): string => $this->service(
			$matrix,
			[['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 100000, 'acts' => $acts]]],
			false,
			$declared
		)->rowsFor(caseTypeId: 'ct-1')[0]['decide'];

		$declared = ['toekenning' => 'ov-toekennen', 'rejection' => 'ov-weigeren', 'amendment' => ''];
		$this->assertSame('Up to € 1.000', $cell(['ov-toekennen'], $declared));
		$this->assertSame('Up to € 1.000', $cell(['kap-toekennen', 'ov-weigeren'], $declared));
		$this->assertSame('No', $cell(['kap-toekennen'], $declared));
		$this->assertSame('No', $cell([], $declared));
		$this->assertSame('Up to € 1.000', $cell(['kap-toekennen'], []));
	}//end testOnlyAuthoritiesForTheCaseTypesActsCount()

	/**
	 * A role's holders are asked by the role's id and name, and an unreadable
	 * assignment store says Unknown.
	 *
	 * @return void
	 */
	public function testHoldersAreAskedByTheRolesKeys(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$roles = $this->getMockBuilder(OrganisationRoles::class)->disableOriginalConstructor()->onlyMethods(['all'])->getMock();
		$roles->method('all')->willReturn([['id' => 'r-vv', 'roleName' => 'Vergunningverlener']]);
		$holders = $this->createMock(RoleHolders::class);
		$holders->expects($this->exactly(2))->method('holdersOf')
			->with($this->callback(static fn (array $keys): bool => in_array('r-vv', $keys, true) && in_array('Vergunningverlener', $keys, true)))
			->willReturnOnConsecutiveCalls(['pieter'], $this->throwException(new RefusedException(rule: 'role-assignments-unreadable', sentence: 'x', status: RefusedException::STATUS_INDETERMINATE)));
		$decidiq = $this->createMock(DecidiqMandates::class);
		$decidiq->expects($this->once())->method('heldBy')->with('pieter')->willReturn([['acts' => ['x'], 'ceilingCents' => 250000]]);

		$ceilings = new RoleMandateCeilings(mandates: $decidiq, holders: $holders, roles: $roles, l10n: $l10n);

		$this->assertSame(['Vergunningverlener' => 'Up to € 2.500'], $ceilings->byRole(caseType: [], roles: ['Vergunningverlener']));
		$this->assertSame(['r-vv' => 'Unknown'], $ceilings->byRole(caseType: [], roles: ['r-vv']));
	}//end testHoldersAreAskedByTheRolesKeys()

	/**
	 * One mandate without a whole-cent ceiling makes the role Unlimited, and
	 * the highest ceiling is shown in whole euros with dot thousands.
	 *
	 * @return void
	 */
	public function testTheCeilingCell(): void {
		$matrix = [['department' => '*', 'role' => 'r-vv', 'confidentiality' => 'intern', 'actions' => ['read']]];
		$cell   = fn (array $mandates): string => $this->service($matrix, $mandates)->rowsFor(caseTypeId: 'ct-1')[0]['decide'];

		$this->assertSame('Up to € 1.234.567', $cell([['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 123456789]], ['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 99]]]));
		$this->assertSame('Unlimited', $cell([['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 500]], ['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => '9000']]]));
		$this->assertSame('No', $cell([['mandateeRole' => 'r-intake', 'terms' => ['plafondCents' => 500]], ['terms' => ['plafondCents' => 500]]]));
		$this->assertSame('Up to € 0', $cell([['mandateeRole' => 'r-vv', 'terms' => ['plafondCents' => 0]]]));
	}//end testTheCeilingCell()

	/**
	 * An unreadable register makes every role Unknown, whatever its grants.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterMakesEveryRoleUnknown(): void {
		$rows = $this->service(
			[
				['department' => '*', 'role' => 'Intaker', 'actions' => ['read']],
				['department' => '*', 'role' => 'r-vv', 'actions' => ['update']],
			],
			[],
			true
		)->rowsFor(caseTypeId: 'ct-1');

		$this->assertSame(['Unknown', 'Unknown'], array_column($rows, 'decide'));
	}//end testAnUnreadableRegisterMakesEveryRoleUnknown()

	/**
	 * The service over a raw case type row and its statuses, no mandates.
	 *
	 * @param array<string, mixed>             $row      The effective case type.
	 * @param array<int, array<string, mixed>> $statuses The statuses.
	 *
	 * @return CaseTypeRightsByRole
	 */
	private function serviceOverRow(array $row, array $statuses=[]): CaseTypeRightsByRole {
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn($row);
		$resolver->method('statusTypesFor')->willReturn($statuses);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$roles = $this->getMockBuilder(OrganisationRoles::class)->disableOriginalConstructor()->onlyMethods(['all'])->getMock();
		$roles->method('all')->willReturn([]);

		return new CaseTypeRightsByRole(resolver: $resolver, l10n: $l10n, ceilings: $this->ceilings(mandates: [], unreadable: false, roles: $roles, l10n: $l10n));
	}//end serviceOverRow()
}//end class
