<?php

/**
 * Unit tests for CaseConsentController.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseConsentController;
use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The withdraw route answers each outcome with its own status.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */
class CaseConsentControllerTest extends TestCase {

	/**
	 * The controller over a withdrawal double.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return CaseConsentController
	 */
	private function controller(ConsentWithdrawal $withdrawal): CaseConsentController {
		return new CaseConsentController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			withdrawal: $withdrawal,
		);
	}//end controller()

	/**
	 * The status the route answers when the withdrawal answers this outcome.
	 *
	 * @param string $outcome The outcome.
	 *
	 * @return int The HTTP status.
	 */
	private function statusFor(string $outcome): int {
		$withdrawal = $this->createMock(originalClassName: ConsentWithdrawal::class);
		$withdrawal->method('withdrawForCurrentUser')->willReturn(['outcome' => $outcome, 'consent' => ['id' => 'k1']]);

		return $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'c', consentId: 'k')->getStatus();
	}//end statusFor()

	/**
	 * A withdrawn consent answers 200 with the consent, withdrawn for the signed-in user.
	 *
	 * @return void
	 */
	public function testAWithdrawnConsentAnswers200(): void {
		$withdrawal = $this->createMock(originalClassName: ConsentWithdrawal::class);
		$withdrawal->expects($this->once())->method('withdrawForCurrentUser')
			->with('case-1', 'k1')
			->willReturn(['outcome' => ConsentWithdrawal::WITHDRAWN, 'consent' => ['id' => 'k1', 'withdrawn' => true]]);

		$response = $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'case-1', consentId: 'k1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertTrue(condition: $response->getData()['consent']['withdrawn']);
	}//end testAWithdrawnConsentAnswers200()

	/**
	 * Not found answers 404, a consent that cannot be withdrawn 409, a refusal by OpenRegister 403.
	 *
	 * @return void
	 */
	public function testRefusalsAnswerTheirOwnStatus(): void {
		$this->assertSame(expected: 404, actual: $this->statusFor(outcome: ConsentWithdrawal::NOT_FOUND));
		$this->assertSame(expected: 409, actual: $this->statusFor(outcome: ConsentWithdrawal::NOT_WITHDRAWABLE));
		$this->assertSame(expected: 403, actual: $this->statusFor(outcome: ConsentWithdrawal::FORBIDDEN));
	}//end testRefusalsAnswerTheirOwnStatus()

	/**
	 * An unconfigured register answers 503 with the reason.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterAnswers503(): void {
		$withdrawal = $this->createMock(originalClassName: ConsentWithdrawal::class);
		$withdrawal->method('withdrawForCurrentUser')->willThrowException(new RuntimeException('Dossier register not configured'));

		$response = $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'c', consentId: 'k');

		$this->assertSame(expected: 503, actual: $response->getStatus());
		$this->assertSame(expected: 'Dossier register not configured', actual: $response->getData()['error']);
	}//end testAnUnconfiguredRegisterAnswers503()

	/**
	 * Any other failure answers 500 without leaking its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureAnswers500(): void {
		$withdrawal = $this->createMock(originalClassName: ConsentWithdrawal::class);
		$withdrawal->method('withdrawForCurrentUser')->willThrowException(new \LogicException('db password wrong'));

		$response = $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'c', consentId: 'k');

		$this->assertSame(expected: 500, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The consent was not withdrawn.'], actual: $response->getData());
	}//end testAnUnexpectedFailureAnswers500()
}//end class
