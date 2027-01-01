<?php

/**
 * The single-role routing strategy returns the participants of one role type, oldest role first.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Routing\Strategy;

use OCA\Dossiq\Service\Routing\Strategy\SingleRoleStrategy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SingleRoleStrategy::class)]
class SingleRoleStrategyTest extends TestCase {

	public function testItIsNamedSingleRole(): void {
		$this->assertSame('single-role', (new SingleRoleStrategy())->name());
	}

	public function testOnlyTheNamedRoleTypeIsReturnedOldestFirst(): void {
		$roles = [
			['roleType' => 'behandelaar', 'participant' => 'user:late', 'created' => '2026-03-01T10:00:00Z'],
			['roleType' => 'adviseur', 'participant' => 'user:other', 'created' => '2026-01-01T10:00:00Z'],
			['roleType' => 'behandelaar', 'participant' => 'user:early', 'created' => '2026-02-01T10:00:00Z'],
		];

		$this->assertSame(['user:early', 'user:late'], (new SingleRoleStrategy())->resolve(['roleType' => 'behandelaar'], [], $roles));
	}

	public function testTheCreationMomentMayLiveInTheSelfBlock(): void {
		$roles = [
			['roleType' => 'behandelaar', 'participant' => 'user:late', '@self' => ['created' => '2026-03-01']],
			['roleType' => 'behandelaar', 'participant' => 'user:early', '@self' => ['created' => '2026-02-01']],
		];

		$this->assertSame(['user:early', 'user:late'], (new SingleRoleStrategy())->resolve(['roleType' => 'behandelaar'], [], $roles));
	}

	public function testRolesWithoutAParticipantAreSkipped(): void {
		$roles = [
			['roleType' => 'behandelaar', 'participant' => ''],
			['roleType' => 'behandelaar'],
		];

		$this->assertSame([], (new SingleRoleStrategy())->resolve(['roleType' => 'behandelaar'], [], $roles));
	}

	public function testARuleWithoutARoleTypeResolvesToNobody(): void {
		$roles = [['participant' => 'user:alice']];

		$this->assertSame([], (new SingleRoleStrategy())->resolve([], [], $roles));
		$this->assertSame([], (new SingleRoleStrategy())->resolve(['roleType' => ''], [], $roles));
	}

	/**
	 * A step tied to the Vergunningverlener role goes to the person holding it, not to the Behandelaar.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md#scenario-step-restricted-to-specific-role
	 */
	public function testAStepForOneRoleReachesOnlyItsHolder(): void {
		$roles = [
			['roleType' => 'Behandelaar', 'participant' => 'user:jan', 'created' => '2026-01-01T10:00:00Z'],
			['roleType' => 'Vergunningverlener', 'participant' => 'user:piet', 'created' => '2026-01-02T10:00:00Z'],
		];

		$holders = (new SingleRoleStrategy())->resolve(['roleType' => 'Vergunningverlener'], ['id' => 'ZK-2024-001'], $roles);

		$this->assertSame(expected: ['user:piet'], actual: $holders);
		$this->assertNotContains(needle: 'user:jan', haystack: $holders);
	}
}
