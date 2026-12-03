<?php

/**
 * Caller Gates Test
 *
 * Pins the controller support gates that decide who may call: the
 * signed-in check, the case reader and writer checks
 * and the reporting audience guard. Each one refuses with its own
 * status and body, and lets the caller through only when every check passes.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Controller\Support\ReportingAudienceGuard;
use OCA\Dossiq\Controller\Support\SignedIn;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Reporting\ReportingAudience;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the caller gates.
 */
#[CoversClass(SignedIn::class)]
#[CoversClass(CaseCaller::class)]
#[UsesClass(\OCA\Dossiq\Controller\DeadlineNoticesController::class)]
final class CallerGatesTest extends TestCase {
	/**
	 * A session with the given user, or none.
	 *
	 * @param IUser|null $user The user.
	 *
	 * @return IUserSession
	 */
	private function session(?IUser $user): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * Without a user the signed-in check refuses with 401; with one it passes.
	 *
	 * @return void
	 */
	public function testSignedInRefusesAnonymousCallers(): void {
		$refusal = (new SignedIn())->refusal(session: $this->session(user: null));

		self::assertInstanceOf(expected: JSONResponse::class, actual: $refusal);
		self::assertSame(expected: 401, actual: $refusal->getStatus());
		self::assertSame(expected: ['error' => 'Authentication required'], actual: $refusal->getData());
		self::assertNull(actual: (new SignedIn())->refusal(session: $this->session(user: $this->createMock(originalClassName: IUser::class))));
	}//end testSignedInRefusesAnonymousCallers()

	/**
	 * A reader is the signed-in user with read access; the mutation check is not used for it.
	 *
	 * @return void
	 */
	public function testReaderNeedsReadAccess(): void {
		$user  = $this->createMock(IUser::class);
		$guard = $this->createMock(CaseAccessGuard::class);
		$guard->expects(self::exactly(2))
			->method('hasCaseReadAccess')
			->willReturnCallback(static fn (string $caseId, IUser $who): bool => ($caseId === 'case-1' && $who === $user));
		$guard->expects(self::never())->method('hasCaseMutationAccess');
		$caller = new CaseCaller(userSession: $this->session(user: $user), accessGuard: $guard);

		self::assertSame(expected: $user, actual: $caller->reader(caseId: 'case-1'));
		self::assertNull(actual: $caller->reader(caseId: 'case-2'));
	}//end testReaderNeedsReadAccess()

	/**
	 * A writer is the signed-in user with mutation access; read access alone is not enough.
	 *
	 * @return void
	 */
	public function testWriterNeedsMutationAccess(): void {
		$user  = $this->createMock(IUser::class);
		$guard = $this->createMock(CaseAccessGuard::class);
		$guard->method('hasCaseReadAccess')->willReturn(true);
		$guard->expects(self::exactly(2))
			->method('hasCaseMutationAccess')
			->willReturnCallback(static fn (string $caseId, IUser $who): bool => ($caseId === 'case-1'));
		$caller = new CaseCaller(userSession: $this->session(user: $user), accessGuard: $guard);

		self::assertSame(expected: $user, actual: $caller->writer(caseId: 'case-1'));
		self::assertNull(actual: $caller->writer(caseId: 'case-2'));
	}//end testWriterNeedsMutationAccess()

	/**
	 * Without a signed-in user there is no reader or writer, and the guard is not asked.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsNeitherReaderNorWriter(): void {
		$guard = $this->createMock(CaseAccessGuard::class);
		$guard->expects(self::never())->method('hasCaseReadAccess');
		$guard->expects(self::never())->method('hasCaseMutationAccess');
		$caller = new CaseCaller(userSession: $this->session(user: null), accessGuard: $guard);

		self::assertNull(actual: $caller->reader(caseId: 'case-1'));
		self::assertNull(actual: $caller->writer(caseId: 'case-1'));
	}//end testAnonymousCallerIsNeitherReaderNorWriter()

	/**
	 * The refusal for a caller without access is a 403 naming the case access rule.
	 *
	 * @return void
	 */
	public function testNotYoursIsAForbiddenNamingTheRule(): void {
		$caller  = new CaseCaller(userSession: $this->session(user: null), accessGuard: $this->createMock(CaseAccessGuard::class));
		$refusal = $caller->notYours();

		self::assertSame(expected: 403, actual: $refusal->getStatus());
		self::assertSame(expected: ['message' => 'You cannot do that on this case.', 'error' => 'case-access-denied'], actual: $refusal->getData());
	}//end testNotYoursIsAForbiddenNamingTheRule()

	/**
	 * The reporting audience guard refuses anonymous callers and callers outside the audience with 403.
	 *
	 * @return void
	 */
	public function testReportingAudienceGuard(): void {
		$insider  = $this->createMock(IUser::class);
		$outsider = $this->createMock(IUser::class);
		$audience = $this->createMock(ReportingAudience::class);
		$audience->method('isInAudience')->willReturnCallback(static fn (?IUser $user): bool => ($user === $insider));
		$guarded = new class {
			use ReportingAudienceGuard;

			/**
			 * Expose the guard.
			 *
			 * @param IUserSession      $session  The session.
			 * @param ReportingAudience $audience The audience.
			 *
			 * @return JSONResponse|null
			 */
			public function check(IUserSession $session, ReportingAudience $audience): ?JSONResponse {
				return $this->refuseOutsideReportingAudience(userSession: $session, audience: $audience);
			}
		};

		$anonymous = $guarded->check(session: $this->session(user: null), audience: $audience);
		$outside   = $guarded->check(session: $this->session(user: $outsider), audience: $audience);

		self::assertSame(expected: [403, ['message' => 'Not authenticated']], actual: [$anonymous->getStatus(), $anonymous->getData()]);
		self::assertSame(expected: [403, ['message' => ReportingAudience::REFUSAL]], actual: [$outside->getStatus(), $outside->getData()]);
		self::assertNull(actual: $guarded->check(session: $this->session(user: $insider), audience: $audience));
	}//end testReportingAudienceGuard()
}//end class
