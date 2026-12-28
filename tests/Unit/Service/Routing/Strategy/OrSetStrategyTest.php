<?php

/**
 * The or-set routing strategy returns every distinct participant holding any of the rule's role types.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Routing\Strategy;

use OCA\Dossiq\Service\Routing\Strategy\OrSetStrategy;
use PHPUnit\Framework\TestCase;

class OrSetStrategyTest extends TestCase {

	public function testItIsNamedOrSet(): void {
		$this->assertSame('or-set', (new OrSetStrategy())->name());
	}

	public function testParticipantsOfAnyListedRoleTypeAreReturnedOnceInRoleOrder(): void {
		$roles = [
			['roleType' => 'behandelaar', 'participant' => 'user:alice'],
			['roleType' => 'adviseur', 'participant' => 'user:bob'],
			['roleType' => 'initiator', 'participant' => 'user:carol'],
			['roleType' => 'adviseur', 'participant' => 'user:alice'],
			['roleType' => 'behandelaar', 'participant' => 'user:dave'],
		];
		$rule = ['roleTypes' => ['behandelaar', 'adviseur']];

		$this->assertSame(['user:alice', 'user:bob', 'user:dave'], (new OrSetStrategy())->resolve($rule, [], $roles));
	}

	public function testRolesWithoutAParticipantAreSkipped(): void {
		$roles = [
			['roleType' => 'behandelaar', 'participant' => ''],
			['roleType' => 'behandelaar'],
			['roleType' => 'behandelaar', 'participant' => 'user:alice'],
		];

		$this->assertSame(['user:alice'], (new OrSetStrategy())->resolve(['roleTypes' => ['behandelaar']], [], $roles));
	}

	public function testNoUsableRoleTypeResolvesToNobody(): void {
		$roles = [['roleType' => 'behandelaar', 'participant' => 'user:alice']];
		$strategy = new OrSetStrategy();

		$this->assertSame([], $strategy->resolve([], [], $roles));
		$this->assertSame([], $strategy->resolve(['roleTypes' => 'behandelaar'], [], $roles));
		$this->assertSame([], $strategy->resolve(['roleTypes' => ['', null]], [], $roles));
	}

	public function testARoleWithoutATypeNeverMatches(): void {
		$roles = [['participant' => 'user:alice']];

		$this->assertSame([], (new OrSetStrategy())->resolve(['roleTypes' => ['behandelaar']], [], $roles));
		$this->assertSame([], (new OrSetStrategy())->resolve(['roleTypes' => ['']], [], $roles));
	}
}
