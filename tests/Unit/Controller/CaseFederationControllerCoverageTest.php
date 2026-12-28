<?php

/**
 * CaseFederationController remote-endpoint refusal tests.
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
 * @spec openspec/specs/federated-case-collaboration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseFederationController;
use OCA\Dossiq\Controller\Support\FederatedTokenCalls;
use OCA\Dossiq\Kernel\Contracts\CaseCollaborationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSharingServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The public, token-authenticated transfer answer and remote activity stream.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseFederationController::class)]
class CaseFederationControllerCoverageTest extends TestCase {

	/**
	 * The activity service.
	 *
	 * @var CaseCollaborationServiceInterface&MockObject
	 */
	private CaseCollaborationServiceInterface $collab;

	/**
	 * The token calls.
	 *
	 * @var FederatedTokenCalls&MockObject
	 */
	private FederatedTokenCalls $tokens;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The controller under test.
	 *
	 * @var CaseFederationController
	 */
	private CaseFederationController $controller;

	/**
	 * Wire the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->collab = $this->createMock(originalClassName: CaseCollaborationServiceInterface::class);
		$this->tokens = $this->createMock(originalClassName: FederatedTokenCalls::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);

		$this->controller = new CaseFederationController(
			request: $this->request,
			caseSharingService: $this->createMock(originalClassName: CaseSharingServiceInterface::class),
			collabService: $this->collab,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			tokens: $this->tokens,
		);
	}//end setUp()

	/**
	 * A verified transfer with an action that is neither accept nor reject is a 400.
	 *
	 * @return void
	 */
	public function testTransferWithoutActionIs400(): void {
		$this->tokens->method('verifiedTransfer')->willReturn(['sharedWith' => 'org-b']);
		$this->tokens->expects($this->once())
			->method('answerTransfer')
			->with($this->request, 't-1', 'org-b')
			->willReturn(null);
		$this->tokens->expects($this->never())->method('registerFailedToken');

		$response = $this->controller->handleFederatedTransfer(shareToken: 'tok', transferId: 't-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Action must be accept or reject', actual: $response->getData()['error']);
	}//end testTransferWithoutActionIs400()

	/**
	 * A transfer answer the service refuses is a 409 with the service's error.
	 *
	 * @return void
	 */
	public function testTransferErrorIs409(): void {
		$this->tokens->method('verifiedTransfer')->willReturn(['sharedWith' => 'org-b']);
		$this->tokens->method('answerTransfer')->willReturn(['error' => 'already accepted']);

		$response = $this->controller->handleFederatedTransfer(shareToken: 'tok', transferId: 't-1');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'already accepted'], actual: $response->getData());
	}//end testTransferErrorIs409()

	/**
	 * A remote post with a rejected token is a 403 and the token is counted.
	 *
	 * @return void
	 */
	public function testRemotePostWithRejectedTokenIsCounted(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['message' => 'Hallo'][$key] ?? $default)
		);
		$this->collab->expects($this->once())
			->method('postRemoteActivity')
			->with('tok', 'share-1', 'Hallo')
			->willReturn(['error' => 'Invalid token']);
		$this->tokens->expects($this->once())
			->method('registerFailedToken')
			->with($this->request, 'dossiq_case_federation_share_token');

		$response = $this->controller->postRemoteActivity(shareToken: 'tok', federatedShareId: 'share-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: 'Invalid token', actual: $response->getData()['error']);
	}//end testRemotePostWithRejectedTokenIsCounted()

	/**
	 * A remote post without a message is a 400 and nothing is posted or counted.
	 *
	 * @return void
	 */
	public function testRemotePostWithoutMessageIs400(): void {
		$this->request->method('getParam')->willReturn('');
		$this->collab->expects($this->never())->method('postRemoteActivity');
		$this->tokens->expects($this->never())->method('registerFailedToken');

		$response = $this->controller->postRemoteActivity(shareToken: 'tok', federatedShareId: 'share-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'message is required', actual: $response->getData()['error']);
	}//end testRemotePostWithoutMessageIs400()

	/**
	 * A remote list with a rejected token is a 403 and the token is counted.
	 *
	 * @return void
	 */
	public function testRemoteListWithRejectedTokenIsCounted(): void {
		$this->collab->method('listRemoteActivity')->with('tok', 'share-1')->willReturn(['error' => 'Invalid token']);
		$this->tokens->expects($this->once())->method('registerFailedToken');

		$response = $this->controller->listRemoteActivity(shareToken: 'tok', federatedShareId: 'share-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'error' => 'Invalid token'], actual: $response->getData());
	}//end testRemoteListWithRejectedTokenIsCounted()

	/**
	 * A remote list with a valid token answers its entries, or none when it carries none.
	 *
	 * @return void
	 */
	public function testRemoteListAnswersEntries(): void {
		$this->collab->method('listRemoteActivity')->willReturnOnConsecutiveCalls(
			['entries' => [['message' => 'eerder']]],
			[]
		);
		$this->tokens->expects($this->never())->method('registerFailedToken');

		$first = $this->controller->listRemoteActivity(shareToken: 'tok', federatedShareId: 'share-1');
		$empty = $this->controller->listRemoteActivity(shareToken: 'tok', federatedShareId: 'share-1');

		$this->assertSame(expected: ['success' => true, 'entries' => [['message' => 'eerder']]], actual: $first->getData());
		$this->assertSame(expected: ['success' => true, 'entries' => []], actual: $empty->getData());
	}//end testRemoteListAnswersEntries()
}//end class
