<?php

/**
 * The acting user is the explicit uid when given, else the signed-in user, else nobody.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\ActingUser;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ActingUserTest extends TestCase {

	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	public function testAnExplicitUidWinsOverTheSession(): void {
		$this->assertSame('system', (new ActingUser($this->session('alice')))->uid('system'));
	}

	public function testAnEmptyOrMissingUidFallsBackToTheSignedInUser(): void {
		$acting = new ActingUser($this->session('alice'));

		$this->assertSame('alice', $acting->uid(null));
		$this->assertSame('alice', $acting->uid(''));
	}

	public function testWithoutAnyoneSignedInTheUidIsEmpty(): void {
		$this->assertSame('', (new ActingUser($this->session(null)))->uid(null));
	}
}
