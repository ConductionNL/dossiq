<?php

/**
 * Unit tests for CaseHandlerGate.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseHandlerGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests who may act on a case's intake.
 */
final class CaseHandlerGateTest extends TestCase {

	/**
	 * The gate over a session holding the given user.
	 *
	 * @param IUser|null $user    Who is signed in.
	 * @param bool       $mayEdit Whether the guard lets them change the case.
	 *
	 * @return CaseHandlerGate
	 */
	private function gate(?IUser $user, bool $mayEdit): CaseHandlerGate {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		if ($mayEdit === false) {
			$guard->method('assertAllowsHandle')->willThrowException(new OCSForbiddenException('nope'));
		}

		return new CaseHandlerGate(userSession: $session, caseAccessGuard: $guard);
	}//end gate()

	/**
	 * Nobody signed in is a 401, a caller who may not change the case a 403, and an allowed one is the user.
	 *
	 * @return void
	 */
	public function testTheGateAnswersEachCaller(): void {
		$user = $this->createMock(originalClassName: IUser::class);

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->gate(user: null, mayEdit: true)->handlerOf(caseId: 'c-1')->getStatus());
		self::assertSame(
			expected: ['message' => 'You may not refuse this case.', 'error' => 'not-authorized'],
			actual: $this->gate(user: $user, mayEdit: false)->handlerOf(caseId: 'c-1')->getData()
		);
		self::assertSame(expected: $user, actual: $this->gate(user: $user, mayEdit: true)->handlerOf(caseId: 'c-1'));
	}//end testTheGateAnswersEachCaller()
}//end class
