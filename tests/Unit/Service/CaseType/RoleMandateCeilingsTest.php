<?php

/**
 * Role mandate ceilings tests
 *
 * The Decide column of a case type's rights by role, read off decidiq through
 * each role's current holders.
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
use OCA\Dossiq\Service\CaseType\RoleMandateCeilings;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\RoleHolders;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * One Decide cell per role.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\RoleMandateCeilings::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\OrganisationRoles::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class RoleMandateCeilingsTest extends TestCase {

	/**
	 * The ceilings over a fake decidiq and assignment store.
	 *
	 * @param array<string, array<int, string>|null>                    $holders  Role key to its holders; null for an unreadable store.
	 * @param array<string, array<int, array<string, mixed>>|null>      $held     Account to its authorities; null when decidiq cannot answer.
	 * @param bool                                                      $rolesFail Whether the roles cannot be read.
	 *
	 * @return RoleMandateCeilings
	 */
	private function ceilings(array $holders, array $held, bool $rolesFail = false): RoleMandateCeilings {
		$roles = $this->getMockBuilder(OrganisationRoles::class)->disableOriginalConstructor()->onlyMethods(['all'])->getMock();
		if ($rolesFail === true) {
			$roles->method('all')->willThrowException(new RefusedException(rule: 'roles-unreadable', sentence: 'x', status: RefusedException::STATUS_INDETERMINATE));
		} else {
			$roles->method('all')->willReturn([['id' => 'r-vv', 'roleName' => 'Vergunningverlener'], ['id' => 'r-intake', 'roleName' => 'Intaker']]);
		}

		$store = $this->createMock(RoleHolders::class);
		$store->method('holdersOf')->willReturnCallback(
			static function (array $keys) use ($holders): array {
				$found = [];
				foreach ($keys as $key) {
					if (array_key_exists($key, $holders) === true && $holders[$key] === null) {
						throw new RefusedException(rule: 'role-assignments-unreadable', sentence: 'x', status: RefusedException::STATUS_INDETERMINATE);
					}

					$found = array_merge($found, ($holders[$key] ?? []));
				}

				return $found;
			}
		);
		$decidiq = $this->createMock(DecidiqMandates::class);
		$decidiq->method('heldBy')->willReturnCallback(static fn (string $account): ?array => (array_key_exists($account, $held) === true ? $held[$account] : []));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new RoleMandateCeilings(mandates: $decidiq, holders: $store, roles: $roles, l10n: $l10n);
	}//end ceilings()

	/**
	 * Each role gets the highest ceiling its holders hold; a role without holders or authorities gets No.
	 *
	 * @return void
	 */
	public function testOneCellPerRole(): void {
		$cells = $this->ceilings(
			holders: ['r-vv' => ['pieter', 'anna'], 'Toezichthouder' => ['kees']],
			held: [
				'pieter' => [['acts' => ['a'], 'ceilingCents' => 1000000]],
				'anna'   => [['acts' => ['a'], 'ceilingCents' => 5000000]],
			]
		)->byRole(caseType: [], roles: ['Vergunningverlener', 'Intaker', 'Toezichthouder']);

		$this->assertSame(['Vergunningverlener' => 'Up to € 50.000', 'Intaker' => 'No', 'Toezichthouder' => 'No'], $cells);
	}//end testOneCellPerRole()

	/**
	 * Only authorities for the case type's declared acts count; none declared counts every one.
	 *
	 * @return void
	 */
	public function testTheCaseTypesActsNarrowTheAuthorities(): void {
		$ceilings = $this->ceilings(
			holders: ['r-vv' => ['pieter']],
			held: ['pieter' => [['acts' => ['kap'], 'ceilingCents' => 900000], ['acts' => ['ov'], 'ceilingCents' => 100000]]]
		);

		$this->assertSame(['r-vv' => 'Up to € 1.000'], $ceilings->byRole(caseType: ['decisionActs' => ['toekenning' => 'ov', 'rejection' => ['x']]], roles: ['r-vv']));
		$this->assertSame(['r-vv' => 'Up to € 9.000'], $ceilings->byRole(caseType: ['decisionActs' => []], roles: ['r-vv']));
		$this->assertSame(['r-vv' => 'No'], $ceilings->byRole(caseType: ['decisionActs' => ['toekenning' => 'woo']], roles: ['r-vv']));
	}//end testTheCaseTypesActsNarrowTheAuthorities()

	/**
	 * An authority without a whole-cent ceiling is Unlimited.
	 *
	 * @return void
	 */
	public function testAnAuthorityWithoutACeilingIsUnlimited(): void {
		$cells = $this->ceilings(
			holders: ['r-vv' => ['pieter']],
			held: ['pieter' => [['acts' => ['a'], 'ceilingCents' => 500], ['acts' => ['a'], 'ceilingCents' => null]]]
		)->byRole(caseType: [], roles: ['r-vv']);

		$this->assertSame(['r-vv' => 'Unlimited'], $cells);
	}//end testAnAuthorityWithoutACeilingIsUnlimited()

	/**
	 * Decidiq, the assignments or the roles that cannot be read say Unknown, not No.
	 *
	 * @return void
	 */
	public function testAnUnreadableSourceIsUnknown(): void {
		$unknown = ['r-vv' => 'Unknown'];

		$this->assertSame($unknown, $this->ceilings(holders: ['r-vv' => ['pieter']], held: ['pieter' => null])->byRole(caseType: [], roles: ['r-vv']));
		$this->assertSame($unknown, $this->ceilings(holders: ['r-vv' => null], held: [])->byRole(caseType: [], roles: ['r-vv']));
		$this->assertSame($unknown, $this->ceilings(holders: ['r-vv' => ['pieter']], held: [], rolesFail: true)->byRole(caseType: [], roles: ['r-vv']));
	}//end testAnUnreadableSourceIsUnknown()
}//end class
