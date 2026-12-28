<?php

/**
 * SignedInCaller Unit Tests
 *
 * The signed-in caller of the DSO endpoints, and the dashboard narrowed to the
 * cases that caller may read: an error answer passes as is, and without a
 * case-access question no case is readable.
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\SignedInCaller;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who calls the DSO endpoints, and which dashboard cases they may read.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\SignedInCaller::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\KeepsReadableCaseRows::class)]
final class SignedInCallerTest extends TestCase {

	/**
	 * The caller is whoever the session holds, or nobody.
	 *
	 * @return void
	 */
	public function testTheCallerIsTheSessionUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$caller = new SignedInCaller(userSession: $session);

		$this->assertSame(expected: $user, actual: $caller->user());
		$this->assertNull(actual: $caller->user());
	}//end testTheCallerIsTheSessionUser()

	/**
	 * Only the cases the reader may read are kept; a row without a case id is left out.
	 *
	 * @return void
	 */
	public function testTheDashboardKeepsTheReadableCases(): void {
		$access = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$access->method('allowsRead')->willReturnCallback(static fn (string $caseId): bool => ($caseId === 'zaak-1'));
		$caller = new SignedInCaller(userSession: $this->createMock(originalClassName: IUserSession::class), caseAccess: $access);

		$outcome = $caller->readableDashboard(
			outcome: ['error' => null, 'results' => [['id' => 'zaak-1'], ['id' => 'zaak-2'], ['id' => ''], 'not a row']],
			reader: $this->createMock(originalClassName: IUser::class)
		);

		$this->assertSame(expected: ['error' => null, 'results' => [['id' => 'zaak-1']]], actual: $outcome);
	}//end testTheDashboardKeepsTheReadableCases()

	/**
	 * An error answer is returned as is, and without anyone to ask nothing is readable.
	 *
	 * @return void
	 */
	public function testAnErrorPassesAndNoQuestionReadsNothing(): void {
		$caller = new SignedInCaller(userSession: $this->createMock(originalClassName: IUserSession::class));
		$reader = $this->createMock(originalClassName: IUser::class);

		$failed = ['error' => 'OpenRegister is unavailable', 'results' => [['id' => 'zaak-1']]];
		$this->assertSame(expected: $failed, actual: $caller->readableDashboard(outcome: $failed, reader: $reader));
		$this->assertSame(
			expected: ['error' => null, 'results' => []],
			actual: $caller->readableDashboard(outcome: ['error' => null, 'results' => [['id' => 'zaak-1']]], reader: $reader)
		);
	}//end testAnErrorPassesAndNoQuestionReadsNothing()
}//end class
