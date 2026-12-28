<?php

/**
 * The case caller hands back the signed-in user only when the case's access guard lets them read or handle it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class CaseCallerTest extends TestCase {

	private function caller(?IUser $user, bool $mayRead, bool $mayHandle): CaseCaller {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn($mayRead);
		$guard->method('allowsHandle')->willReturn($mayHandle);

		return new CaseCaller($session, $guard);
	}

	public function testAUserWhoMayReadIsTheReader(): void {
		$user = $this->createMock(IUser::class);

		$this->assertSame($user, $this->caller($user, true, false)->reader('case-1'));
		$this->assertNull($this->caller($user, false, true)->reader('case-1'));
	}

	public function testAUserWhoMayHandleIsTheWriter(): void {
		$user = $this->createMock(IUser::class);

		$this->assertSame($user, $this->caller($user, false, true)->writer('case-1'));
		$this->assertNull($this->caller($user, true, false)->writer('case-1'));
	}

	public function testNobodySignedInIsNeitherReaderNorWriter(): void {
		$caller = $this->caller(null, true, true);

		$this->assertNull($caller->reader('case-1'));
		$this->assertNull($caller->writer('case-1'));
	}

	public function testTheRefusalIsAForbiddenResponseWithItsErrorCode(): void {
		$response = $this->caller(null, false, false)->notYours();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('case-access-denied', $response->getData()['error']);
	}
}
