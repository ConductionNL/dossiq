<?php

/**
 * CaseSharingController edge-case unit tests
 *
 * The answers the contract tests leave out: a refused partner share (409 with
 * its rule, 502 without), a link that could not be minted because the schema
 * is not configured or whose link stayed live, the list and text parameters
 * as the request carries them, the transfer's missing input, upstream failure
 * and remote cloud id, and the accept/reject answers.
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
 * @spec openspec/specs/case-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseSharingController;
use OCA\Dossiq\Kernel\Contracts\CaseLinkSharesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSharingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTransferServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Edge cases of the CaseSharingController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseSharingController::class)]
class CaseSharingControllerEdgesTest extends TestCase {

	/**
	 * The request parameters the next call carries.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * The sharing service.
	 *
	 * @var CaseSharingServiceInterface&MockObject
	 */
	private CaseSharingServiceInterface $sharing;

	/**
	 * The transfer service.
	 *
	 * @var CaseTransferServiceInterface&MockObject
	 */
	private CaseTransferServiceInterface $transfers;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The controller under test.
	 *
	 * @var CaseSharingController
	 */
	private CaseSharingController $controller;

	/**
	 * Build the controller on a request that answers from $this->params.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => (array_key_exists($key, $this->params) === true ? $this->params[$key] : $default)
		);
		$this->sharing = $this->createMock(CaseSharingServiceInterface::class);
		$this->transfers = $this->createMock(CaseTransferServiceInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$this->controller = new CaseSharingController(
			request: $request,
			caseSharingService: $this->sharing,
			caseTransferService: $this->transfers,
			userSession: $this->userSession,
		);
	}//end setUp()

	/**
	 * Sign in as alice, who has access to every case.
	 *
	 * @return void
	 */
	private function signedInWithAccess(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->sharing->method('canUserAccessCase')->willReturn(true);
	}//end signedInWithAccess()

	/**
	 * A partner share refused under a consent rule is a 409 carrying the rule.
	 *
	 * @return void
	 */
	public function testRefusedPartnerShareIsAConflictWithItsRule(): void {
		$this->signedInWithAccess();
		$this->params = ['caseId' => 'case-1', 'shareType' => 'partner', 'partnerId' => 'p-1', 'fieldExclusions' => 'bsn'];
		$this->sharing->expects($this->once())->method('createPartnerShare')
			->with(
				caseId: 'case-1',
				partnerId: 'p-1',
				permissionLevel: 'bekijken',
				createdBy: 'alice',
				message: '',
				fieldExclusions: [],
			)
			->willReturn(['error' => 'No consent for this receiver', 'rule' => 'consent-receiver']);

		$response = $this->controller->createShare();

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(
			expected: ['success' => false, 'error' => 'No consent for this receiver', 'rule' => 'consent-receiver'],
			actual: $response->getData()
		);
	}//end testRefusedPartnerShareIsAConflictWithItsRule()

	/**
	 * A partner share that failed without a rule is a 502 without one.
	 *
	 * @return void
	 */
	public function testFailedPartnerShareWithoutRuleIsBadGateway(): void {
		$this->signedInWithAccess();
		$this->params = ['caseId' => 'case-1', 'shareType' => 'partner', 'partnerId' => 'p-1'];
		$this->sharing->method('createPartnerShare')->willReturn(['error' => 'upstream', 'rule' => '']);

		$response = $this->controller->createShare();

		$this->assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'upstream'], actual: $response->getData());
	}//end testFailedPartnerShareWithoutRuleIsBadGateway()

	/**
	 * Comma lists and a padded password reach the service cleaned; an unconfigured schema is a 503.
	 *
	 * @return void
	 */
	public function testUnconfiguredLinkShareIsUnavailableAndParamsAreCleaned(): void {
		$this->signedInWithAccess();
		$this->params = [
			'caseId' => 'case-1',
			'label' => 'Voor de buren',
			'capabilities' => ' read , ,download ',
			'password' => '  geheim  ',
			'sharedDocuments' => '',
		];
		$this->sharing->expects($this->once())->method('createTokenShare')
			->with(
				[
					'caseId' => 'case-1',
					'label' => 'Voor de buren',
					'createdBy' => 'alice',
					'expiresAt' => null,
					'capabilities' => ['read', 'download'],
					'password' => 'geheim',
					'sharedDocuments' => [],
				]
			)
			->willReturn(['error' => 'Case share schema not configured', 'reason' => CaseLinkSharesInterface::REASON_NOT_CONFIGURED]);

		$response = $this->controller->createShare();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'Case share schema not configured'], actual: $response->getData());
	}//end testUnconfiguredLinkShareIsUnavailableAndParamsAreCleaned()

	/**
	 * A blank password is no password; links that stayed live are named in the 502.
	 *
	 * @return void
	 */
	public function testLinksNotRevokedAreReportedAndBlankPasswordIsNull(): void {
		$this->signedInWithAccess();
		$this->params = ['caseId' => 'case-1', 'password' => '   '];
		$this->sharing->expects($this->once())->method('createTokenShare')
			->with(
				[
					'caseId' => 'case-1',
					'label' => '',
					'createdBy' => 'alice',
					'expiresAt' => null,
					'capabilities' => ['read', 'comment'],
					'password' => null,
					'sharedDocuments' => [],
				]
			)
			->willReturn(['error' => 'Record failed', 'linksNotRevoked' => ['link-7']]);

		$response = $this->controller->createShare();

		$this->assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $response->getStatus());
		$this->assertSame(
			expected: ['success' => false, 'error' => 'Record failed', 'linksNotRevoked' => ['link-7']],
			actual: $response->getData()
		);
	}//end testLinksNotRevokedAreReportedAndBlankPasswordIsNull()

	/**
	 * A transfer without a target organisation is a 400 and the case is not checked.
	 *
	 * @return void
	 */
	public function testTransferWithoutTargetIsRefused(): void {
		$this->signedInWithAccess();
		$this->params = ['caseId' => 'case-1'];
		$this->transfers->expects($this->never())->method('initiateTransfer');

		$response = $this->controller->initiateTransfer();

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(
			expected: ['success' => false, 'error' => 'caseId and targetOrganization are required'],
			actual: $response->getData()
		);
	}//end testTransferWithoutTargetIsRefused()

	/**
	 * A remote cloud id is passed through, and a transfer that could not start is a 502.
	 *
	 * @return void
	 */
	public function testFederatedTransferFailureIsBadGateway(): void {
		$this->signedInWithAccess();
		$this->params = [
			'caseId' => 'case-1',
			'sourceOrganization' => 'org-a',
			'targetOrganization' => 'org-b',
			'reason' => 'verhuisd',
			'requestedDate' => '2026-12-01',
			'remoteCloudId' => 'bob@remote.example',
		];
		$this->transfers->expects($this->once())->method('initiateTransfer')
			->with(['caseId' => 'case-1', 'sourceOrganization' => 'org-a', 'targetOrganization' => 'org-b', 'reason' => 'verhuisd', 'requestedDate' => '2026-12-01', 'initiatedBy' => 'alice', 'remoteCloudId' => 'bob@remote.example'])
			->willReturn(['error' => 'remote unreachable']);

		$response = $this->controller->initiateTransfer();

		$this->assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'remote unreachable'], actual: $response->getData());
	}//end testFederatedTransferFailureIsBadGateway()

	/**
	 * Deciding a transfer needs a signed-in user.
	 *
	 * @return void
	 */
	public function testHandleTransferNeedsASession(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->transfers->expects($this->never())->method('getCaseIdForTransfer');

		$response = $this->controller->handleTransfer('t-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'Not authenticated'], actual: $response->getData());
	}//end testHandleTransferNeedsASession()

	/**
	 * An action other than accept or reject is a 400 and decides nothing.
	 *
	 * @return void
	 */
	public function testUnknownActionIsRefused(): void {
		$this->signedInWithAccess();
		$this->params = ['action' => 'ignore'];
		$this->transfers->method('getCaseIdForTransfer')->with('t-1')->willReturn('case-1');
		$this->transfers->expects($this->never())->method('acceptTransfer');
		$this->transfers->expects($this->never())->method('rejectTransfer');

		$response = $this->controller->handleTransfer('t-1');

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'Action must be accept or reject'], actual: $response->getData());
	}//end testUnknownActionIsRefused()

	/**
	 * A rejection that could not be recorded is a 409 carrying the service's error.
	 *
	 * @return void
	 */
	public function testUndecidableRejectionIsAConflict(): void {
		$this->signedInWithAccess();
		$this->params = ['action' => 'reject', 'reason' => 'niet bevoegd'];
		$this->transfers->method('getCaseIdForTransfer')->with('t-1')->willReturn('case-1');
		$this->transfers->expects($this->once())->method('rejectTransfer')
			->with('t-1', 'niet bevoegd', null, 'alice')
			->willReturn(['error' => 'Transfer already accepted']);

		$response = $this->controller->handleTransfer('t-1');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'Transfer already accepted'], actual: $response->getData());
	}//end testUndecidableRejectionIsAConflict()
}//end class
