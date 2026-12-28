<?php

/**
 * CitizenLookupGuard fail-closed tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/security-hardening/spec.md#requirement-a-citizen-lookup-answers-only-the-fields-the-caller-may-read-req-sec-cl-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CitizenLookupGuard;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A caller without a uid, or whose group check fails, sees no sensitive fields; rows that are not records pass through.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CitizenLookupGuard::class)]
class CitizenLookupGuardCoverageTest extends TestCase {

	/**
	 * A user with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A user without a uid is never asked about and never sees the fields.
	 *
	 * @return void
	 */
	public function testAUserWithoutAUidSeesNothingSensitive(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');

		self::assertFalse(condition: (new CitizenLookupGuard(groupManager: $groups))->maySeeSensitiveFields(user: $this->user(uid: '')));
	}//end testAUserWithoutAUidSeesNothingSensitive()

	/**
	 * A failing group check is not an authorisation; the redaction keeps rows that are not records.
	 *
	 * @return void
	 */
	public function testAFailingGroupCheckRedacts(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willThrowException(new RuntimeException('LDAP down'));
		$guard = new CitizenLookupGuard(groupManager: $groups);

		self::assertFalse(condition: $guard->maySeeSensitiveFields(user: $this->user(uid: 'kcc1')));
		self::assertSame(
			expected: ['contactmomenten' => ['not a row', ['id' => 'cm-1']]],
			actual: $guard->redactForCaller(
				user: $this->user(uid: 'kcc1'),
				payload: ['contactmomenten' => ['not a row', ['id' => 'cm-1', 'summary' => 'x', 'transcript' => 'y']]]
			)
		);
	}//end testAFailingGroupCheckRedacts()
}//end class
