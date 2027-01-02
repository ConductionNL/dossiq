<?php

/**
 * DeniesCaseAccess and FindsCaseWriterThroughCaller characterisation.
 *
 * Pins the two small pieces the case controllers share: the 403 every denial
 * answers, with its own sentence, and the writer lookup through the case caller.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Controller\Support\DeniesCaseAccess;
use OCA\Dossiq\Controller\Support\FindsCaseWriterThroughCaller;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The shared case-access plumbing of the case controllers.
 *
 * @covers \OCA\Dossiq\Controller\Support\DeniesCaseAccess
 * @covers \OCA\Dossiq\Controller\Support\FindsCaseWriterThroughCaller
 * @uses \OCA\Dossiq\Controller\Support\CaseCaller
 */
class CaseAccessTraitsTest extends TestCase {

	/**
	 * A denial is a 403 that names what the caller may not do.
	 *
	 * @return void
	 */
	public function testADenialIsA403WithItsOwnSentence(): void {
		$response = $this->controller(user: null)->denied(message: 'You cannot split this case.');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['message' => 'You cannot split this case.', 'error' => 'case-access-denied'], $response->getData());
	}//end testADenialIsA403WithItsOwnSentence()

	/**
	 * Nobody signed in is no writer.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsNoWriter(): void {
		self::assertNull($this->controller(user: null)->writer(caseId: 'c1'));
	}//end testNobodySignedInIsNoWriter()

	/**
	 * A signed-in caller the guard lets write is the writer.
	 *
	 * @return void
	 */
	public function testACallerTheGuardAllowsIsTheWriter(): void {
		$user = $this->createMock(IUser::class);

		self::assertSame($user, $this->controller(user: $user)->writer(caseId: 'c1'));
	}//end testACallerTheGuardAllowsIsTheWriter()

	/**
	 * A signed-in caller the guard refuses is no writer.
	 *
	 * @return void
	 */
	public function testACallerTheGuardRefusesIsNoWriter(): void {
		$user = $this->createMock(IUser::class);

		self::assertNull($this->controller(user: $user, mayHandle: false)->writer(caseId: 'c1'));
	}//end testACallerTheGuardRefusesIsNoWriter()

	/**
	 * A class that uses the traits the way a case controller does.
	 *
	 * @param IUser|null $user      The signed-in user, or none.
	 * @param bool       $mayHandle Whether the guard lets the caller write the case.
	 *
	 * @return object
	 */
	private function controller(?IUser $user, bool $mayHandle = true): object {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(CaseAccessQuestionInterface::class);
		$guard->method('allowsHandle')->willReturn($mayHandle);
		$guard->method('allowsRead')->willReturn(true);

		return new class ($session, $guard) {
			use DeniesCaseAccess;
			use FindsCaseWriterThroughCaller;

			/**
			 * @param IUserSession                $userSession The session.
			 * @param CaseAccessQuestionInterface $accessGuard The guard.
			 */
			public function __construct(
				private readonly IUserSession $userSession,
				private readonly CaseAccessQuestionInterface $accessGuard,
			) {
			}

			/**
			 * @param string $message The sentence.
			 *
			 * @return JSONResponse
			 */
			public function denied(string $message): JSONResponse {
				return $this->caseAccessDenied(message: $message);
			}

			/**
			 * @param string $caseId The case.
			 *
			 * @return IUser|null
			 */
			public function writer(string $caseId): ?IUser {
				return $this->writerOf(caseId: $caseId);
			}
		};
	}//end controller()
}//end class
