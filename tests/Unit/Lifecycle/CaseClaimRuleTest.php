<?php

/**
 * A reader who is not the case's handler sees its moves blocked: claim it first.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Lifecycle\CaseClaimRule;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The claim-first rule over the case type's transition buttons.
 *
 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */
class CaseClaimRuleTest extends TestCase {

	/**
	 * A team member on an unclaimed case: every move blocked, saying to claim it first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function testAReaderWhoIsNotTheHandlerIsToldToClaimTheCaseFirst(): void {
		$bob   = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with('bob')->willReturn($bob);
		$access = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$access->expects(self::once())->method('hasCaseMutationAccess')->with('case-1', $bob)->willReturn(false);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: '.$text);
		$rule = new CaseClaimRule(access: $access, users: $users, l10n: $l10n);

		$moves = [
			['action' => 'a', 'blocked' => false],
			['action' => 'b', 'blocked' => true, 'description' => 'guard'],
		];

		self::assertSame(
			expected: [
				['action' => 'a', 'blocked' => true, 'description' => 'NL: '.CaseClaimRule::CLAIM_FIRST],
				['action' => 'b', 'blocked' => true, 'description' => 'NL: '.CaseClaimRule::CLAIM_FIRST],
			],
			actual: $rule->blockUnlessHandler(actions: $moves, object: ['assignee' => ''], caseId: 'case-1', userId: 'bob')
		);
	}//end testAReaderWhoIsNotTheHandlerIsToldToClaimTheCaseFirst()

	/**
	 * The case's own handler keeps the moves, decided on the payload without asking the guard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function testTheHandlerKeepsTheMovesWithoutAnotherRead(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects(self::never())->method('get');
		$access = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$access->expects(self::never())->method('hasCaseMutationAccess');
		$rule  = new CaseClaimRule(access: $access, users: $users);
		$moves = [['action' => 'a', 'blocked' => false]];

		self::assertSame(
			expected: $moves,
			actual: $rule->blockUnlessHandler(actions: $moves, object: ['assignee' => 'bob'], caseId: 'case-1', userId: 'bob')
		);
	}//end testTheHandlerKeepsTheMovesWithoutAnotherRead()

	/**
	 * Whoever the guard lets act (an administrator) keeps the moves; no caller or no guard changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function testWhoeverMayActOrNoCallerLeavesTheMovesAlone(): void {
		$admin = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with('admin')->willReturn($admin);
		$access = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$access->method('hasCaseMutationAccess')->with('case-1', $admin)->willReturn(true);
		$rule  = new CaseClaimRule(access: $access, users: $users);
		$moves = [['action' => 'a', 'blocked' => false]];
		$case  = ['assignee' => 'bob'];

		self::assertSame(expected: $moves, actual: $rule->blockUnlessHandler(actions: $moves, object: $case, caseId: 'case-1', userId: 'admin'));
		self::assertSame(expected: $moves, actual: $rule->blockUnlessHandler(actions: $moves, object: $case, caseId: 'case-1', userId: null));
		self::assertSame(
			expected: $moves,
			actual: (new CaseClaimRule())->blockUnlessHandler(actions: $moves, object: $case, caseId: 'case-1', userId: 'carol')
		);
	}//end testWhoeverMayActOrNoCallerLeavesTheMovesAlone()

	/**
	 * A caller the user manager does not know is not the handler: claim it first, in English without a translator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function testAnUnknownCallerIsToldToClaimTheCaseFirst(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn(null);
		$access = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$access->expects(self::never())->method('hasCaseMutationAccess');
		$rule = new CaseClaimRule(access: $access, users: $users);

		self::assertSame(
			expected: [['action' => 'a', 'blocked' => true, 'description' => CaseClaimRule::CLAIM_FIRST]],
			actual: $rule->blockUnlessHandler(actions: [['action' => 'a']], object: [], caseId: 'case-1', userId: 'ghost')
		);
	}//end testAnUnknownCallerIsToldToClaimTheCaseFirst()
}//end class
