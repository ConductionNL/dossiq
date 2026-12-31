<?php

/**
 * A case question refuses, rather than skips, when OpenRegister cannot answer it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md#scenario-openregister-unavailable-denies-rather-than-skips-the-check
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * With no object service, a non-admin user changing a case is turned away.
 */
#[CoversClass(CaseAccessQuestion::class)]
#[CoversClass(CaseChangeGate::class)]
class CaseAccessQuestionUnavailableOpenRegisterTest extends TestCase {

	/**
	 * The question over a settings service that has no OpenRegister object service.
	 *
	 * @return CaseAccessQuestion The question.
	 */
	private function questionWithoutOpenRegister(): CaseAccessQuestion {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? ''
		);

		$right = $this->createMock(ObjectActionRight::class);
		$right->expects($this->never())->method('permits');

		return new CaseAccessQuestion(settingsService: $settings, right: $right, logger: $this->createMock(LoggerInterface::class));
	}//end questionWithoutOpenRegister()

	/**
	 * A user.
	 *
	 * @return IUser The user.
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('mallory');

		return $user;
	}//end user()

	/**
	 * Neither handling nor reading is allowed while OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testNothingIsAllowedWithoutOpenRegister(): void {
		$question = $this->questionWithoutOpenRegister();

		self::assertFalse(condition: $question->allowsHandle(caseId: 'case-1', user: $this->user()));
		self::assertFalse(condition: $question->allowsRead(caseId: 'case-1', user: $this->user()));
		self::assertFalse(condition: $question->allowsUserToHandle(caseId: 'case-1', userId: 'mallory'));
	}//end testNothingIsAllowedWithoutOpenRegister()

	/**
	 * A mutation is rejected rather than proceeding unchecked.
	 *
	 * @return void
	 */
	public function testAMutationIsRejectedWithoutOpenRegister(): void {
		$this->expectException(OCSForbiddenException::class);

		$this->questionWithoutOpenRegister()->assertAllowsHandle(caseId: 'case-1', user: $this->user());
	}//end testAMutationIsRejectedWithoutOpenRegister()

	/**
	 * The gate in front of the mutation endpoints answers 403.
	 *
	 * @return void
	 */
	public function testTheGateAnswersForbiddenWithoutOpenRegister(): void {
		$gate = new CaseChangeGate(caseAccessGuard: $this->questionWithoutOpenRegister());

		$refusal = $gate->refusal(caseId: 'case-1', user: $this->user());

		self::assertNotNull(actual: $refusal);
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $refusal->getStatus());
	}//end testTheGateAnswersForbiddenWithoutOpenRegister()
}//end class
