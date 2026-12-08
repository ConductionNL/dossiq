<?php

/**
 * CaseTermsController signed-out request test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-clarification-asks-one-question-in-plain-words-req-wds-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseTermsController;
use OCA\Dossiq\Kernel\Contracts\AanvullingsverzoekServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTermsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\OpenWorkloadAgeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SupplementRequestResolutionInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A signed-out caller cannot ask the applicant for information.
 *
 * @covers \OCA\Dossiq\Controller\CaseTermsController
 */
class CaseTermsControllerCoverageTest extends TestCase {

	/**
	 * Signed out, the request is refused 401 and nothing is asked or checked.
	 *
	 * @return void
	 */
	public function testASignedOutRequestForInformationIsRefused(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->expects($this->never())->method('allowsHandle');
		$aanvullingen = $this->createMock(originalClassName: AanvullingsverzoekServiceInterface::class);
		$aanvullingen->expects($this->never())->method('ask');

		$controller = new CaseTermsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			terms: $this->createMock(originalClassName: CaseTermsServiceInterface::class),
			workload: $this->createMock(originalClassName: OpenWorkloadAgeServiceInterface::class),
			guard: $guard,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			aanvullingen: $aanvullingen,
			resolution: $this->createMock(originalClassName: SupplementRequestResolutionInterface::class),
		);

		$response = $controller->requestInformation(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: 'not-authenticated', actual: $response->getData()['error']);
	}//end testASignedOutRequestForInformationIsRefused()
}//end class
