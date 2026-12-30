<?php

/**
 * A role holder uid comes from a participant, with or without the user: prefix, only for an existing user.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\RoleHolderUid;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class RoleHolderUidTest extends TestCase {

	private function resolver(array $existing): RoleHolderUid {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $existing, true));

		return new RoleHolderUid($users);
	}

	public function testABareUidAndAPrefixedUidResolveToTheSameExistingUser(): void {
		$resolver = $this->resolver(['alice']);

		$this->assertSame('alice', $resolver->forParticipant('alice'));
		$this->assertSame('alice', $resolver->forParticipant(' user: alice '));
	}

	public function testAnUnknownOrEmptyParticipantResolvesToNull(): void {
		$resolver = $this->resolver(['alice']);

		$this->assertNull($resolver->forParticipant('bob'));
		$this->assertNull($resolver->forParticipant('user:'));
		$this->assertNull($resolver->forParticipant('   '));
	}
}
