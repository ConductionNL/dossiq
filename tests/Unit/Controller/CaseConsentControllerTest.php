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
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseConsentController;
use OCA\Dossiq\Service\Consent\ConsentWithdrawal;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The withdraw route answers each outcome with its own status.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */
class CaseConsentControllerTest extends TestCase {

	/**
	 * The controller over a withdrawal double.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 * @param bool              $signedIn   Whether a user is signed in.
	 *
	 * @return CaseConsentController
	 */
	private function controller(ConsentWithdrawal $withdrawal, bool $signedIn = true): CaseConsentController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);

		return new CaseConsentController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			withdrawal: $withdrawal,
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * A withdrawal double answering one outcome.
	 *
	 * @param string $outcome The outcome.
	 *
	 * @return ConsentWithdrawal
	 */
	private function answering(string $outcome): ConsentWithdrawal {
		$withdrawal = $this->createMock(ConsentWithdrawal::class);
		$withdrawal->method('withdraw')->willReturn(['outcome' => $outcome, 'consent' => ['id' => 'k1', 'withdrawn' => true]]);
		return $withdrawal;
	}//end answering()

	/**
	 * A withdrawn consent answers 200 with the consent.
	 *
	 * @return void
	 */
	public function testAWithdrawnConsentAnswers200(): void {
		$withdrawal = $this->createMock(ConsentWithdrawal::class);
		$withdrawal->expects($this->once())->method('withdraw')
			->with('case-1', 'k1')
			->willReturn(['outcome' => ConsentWithdrawal::WITHDRAWN, 'consent' => ['id' => 'k1', 'withdrawn' => true]]);

		$response = $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'case-1', consentId: 'k1');

		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['consent']['withdrawn']);
	}//end testAWithdrawnConsentAnswers200()

	/**
	 * Not found answers 404, a consent that cannot be withdrawn 409.
	 *
	 * @return void
	 */
	public function testRefusalsAnswerTheirOwnStatus(): void {
		$this->assertSame(404, $this->controller(withdrawal: $this->answering(ConsentWithdrawal::NOT_FOUND))->withdraw(caseId: 'c', consentId: 'k')->getStatus());
		$this->assertSame(409, $this->controller(withdrawal: $this->answering(ConsentWithdrawal::NOT_WITHDRAWABLE))->withdraw(caseId: 'c', consentId: 'k')->getStatus());
	}//end testRefusalsAnswerTheirOwnStatus()

	/**
	 * Without a user nothing is withdrawn.
	 *
	 * @return void
	 */
	public function testWithoutAUserNothingIsWithdrawn(): void {
		$withdrawal = $this->createMock(ConsentWithdrawal::class);
		$withdrawal->expects($this->never())->method('withdraw');

		$this->assertSame(401, $this->controller(withdrawal: $withdrawal, signedIn: false)->withdraw(caseId: 'c', consentId: 'k')->getStatus());
	}//end testWithoutAUserNothingIsWithdrawn()

	/**
	 * An unconfigured register answers 503 with the reason.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterAnswers503(): void {
		$withdrawal = $this->createMock(ConsentWithdrawal::class);
		$withdrawal->method('withdraw')->willThrowException(new RuntimeException('Dossier register not configured'));

		$response = $this->controller(withdrawal: $withdrawal)->withdraw(caseId: 'c', consentId: 'k');

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('Dossier register not configured', $response->getData()['error']);
	}//end testAnUnconfiguredRegisterAnswers503()
}//end class
