<?php

/**
 * The guard and the answer every act on a case goes through.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseActCalls;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActsInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The session check, the per-case guards and the answer of a case act.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\CaseActCalls::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseActCallsTest extends TestCase {

	/**
	 * Calls over a guard that answers as given.
	 *
	 * @param bool $signedIn Whether somebody is signed in.
	 * @param bool $reads    Whether the caller may read the case.
	 * @param bool $acts     Whether the caller may act on it.
	 *
	 * @return CaseActCalls
	 */
	private function calls(bool $signedIn, bool $reads, bool $acts): CaseActCalls {
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn($reads);
		$guard->method('allowsHandle')->willReturn($acts);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user    = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new CaseActCalls(
			acts: $this->createMock(originalClassName: CaseActsInterface::class),
			caseAccessGuard: $guard,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end calls()

	/**
	 * A caller who may only read the case never reaches the act; nobody signed in gets 401.
	 *
	 * @return void
	 */
	public function testTheGuardRunsBeforeTheAct(): void {
		$ran = 0;
		$run = static function () use (&$ran): array {
			$ran++;
			return ['done' => true];
		};

		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->calls(signedIn: true, reads: true, acts: false)->guarded(caseId: 'case-1', run: $run)->getStatus()
		);
		$this->assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->calls(signedIn: false, reads: true, acts: true)->guarded(caseId: 'case-1', run: $run)->getStatus()
		);
		$this->assertSame(expected: 0, actual: $ran);

		$response = $this->calls(signedIn: true, reads: true, acts: true)->guarded(caseId: 'case-1', run: $run);
		$this->assertSame(expected: ['done' => true], actual: $response->getData());
		$this->assertSame(expected: 1, actual: $ran);
	}//end testTheGuardRunsBeforeTheAct()

	/**
	 * A reader is the signed-in user; a non-reader and nobody signed in are refused.
	 *
	 * @return void
	 */
	public function testAReaderIsTheSignedInUser(): void {
		$this->assertInstanceOf(
			expected: IUser::class,
			actual: $this->calls(signedIn: true, reads: true, acts: false)->reader(caseId: 'case-1')
		);
		$this->assertSame(
			expected: 'not-authorized',
			actual: $this->calls(signedIn: true, reads: false, acts: false)->reader(caseId: 'case-1')->getData()['error']
		);
		$this->assertSame(
			expected: 'not-authenticated',
			actual: $this->calls(signedIn: false, reads: true, acts: true)->reader(caseId: 'case-1')->getData()['error']
		);
	}//end testAReaderIsTheSignedInUser()

	/**
	 * A refusal answers its status and rule; a failure a 500 that names nothing inside.
	 *
	 * @return void
	 */
	public function testARefusalAndAFailureAreAnswered(): void {
		$calls   = $this->calls(signedIn: true, reads: true, acts: true);
		$refused = $calls->answered(
			caseId: 'case-1',
			run: static fn (): array => throw new RefusedException(
				rule: 'case-not-ended',
				sentence: 'Finish or abort this case before archiving it.',
				status: RefusedException::STATUS_REFUSED,
			),
		);
		$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $refused->getStatus());
		$this->assertSame(expected: 'case-not-ended', actual: $refused->getData()['error']);

		$failed = $calls->answered(caseId: 'case-1', run: static fn (): array => throw new RuntimeException('db-01 is down'));
		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $failed->getStatus());
		$this->assertSame(expected: 'act-failed', actual: $failed->getData()['error']);
		$this->assertStringNotContainsString(needle: 'db-01', haystack: (string)json_encode($failed->getData()));
	}//end testARefusalAndAFailureAreAnswered()
}//end class
