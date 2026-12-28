<?php

/**
 * ActingUser resolution tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\ActingUser;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The acting user: the named one, else the session's, else none.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\ActingUser::class)]
class ActingUserCoverageTest extends TestCase {

	/**
	 * A caller-named UID wins and the session is never asked.
	 *
	 * @return void
	 */
	public function testAnExplicitUidWinsWithoutAskingTheSession(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->expects($this->never())->method('getUser');

		$this->assertSame(expected: 'named', actual: (new ActingUser(session: $session))->uid(explicit: 'named'));
	}//end testAnExplicitUidWinsWithoutAskingTheSession()

	/**
	 * Without a named UID the session's user acts, for null and for the empty string alike.
	 *
	 * @return void
	 */
	public function testTheSessionUserActsWhenNoneIsNamed(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->expects($this->exactly(count: 2))->method('getUser')->willReturn($user);

		$acting = new ActingUser(session: $session);
		$this->assertSame(expected: 'behandelaar', actual: $acting->uid(explicit: null));
		$this->assertSame(expected: 'behandelaar', actual: $acting->uid(explicit: ''));
	}//end testTheSessionUserActsWhenNoneIsNamed()

	/**
	 * Signed out and unnamed, nobody acts.
	 *
	 * @return void
	 */
	public function testNobodyActsWithoutASessionUser(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$this->assertSame(expected: '', actual: (new ActingUser(session: $session))->uid(explicit: null));
	}//end testNobodyActsWithoutASessionUser()
}//end class
