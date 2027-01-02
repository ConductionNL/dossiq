<?php

/**
 * BeschikkingController Unit Tests.
 *
 * Verifies authentication guards, request validation, and the mapping of
 * domain RuntimeExceptions to HTTP statuses (403 mandaat, 409 immutable /
 * invalid transition, 404 not found).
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Tests\Unit\Support\RequestWithBody;
use OCA\Dossiq\Controller\BeschikkingController;
use OCA\Dossiq\Exception\InvalidTransitionException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for BeschikkingController.
 */
#[CoversClass(\OCA\Dossiq\Controller\BeschikkingController::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\JsonRequestBody::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ComposeRequestBody::class)]
#[UsesTrait(\OCA\Dossiq\Controller\Support\AnswersOpenRegisterRefusals::class)]
class BeschikkingControllerTest extends TestCase {
	/**
	 * The beschikking service mock.
	 *
	 * @var DecisionLifecycleService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private DecisionLifecycleService $service;

	/**
	 * The request mock.
	 *
	 * @var IRequest|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IRequest $request;

	/**
	 * The user session mock.
	 *
	 * @var IUserSession|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The per-case access guard double.
	 *
	 * @var \OCA\Dossiq\Service\Access\CaseAccessQuestion&\PHPUnit\Framework\MockObject\MockObject
	 */
	private \OCA\Dossiq\Service\Access\CaseAccessQuestion $guard;

	/**
	 * The controller under test.
	 *
	 * @var BeschikkingController
	 */
	private BeschikkingController $controller;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(DecisionLifecycleService::class);
		// The shipped OCP IRequest stub omits getContent(); add it explicitly so
		// the JSON-body path is mockable (the method exists on the real NC IRequest).
		$this->request = $this->createMock(RequestWithBody::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->guard = $this->createMock(\OCA\Dossiq\Service\Access\CaseAccessQuestion::class);

		$this->controller = new BeschikkingController(
			'dossiq',
			$this->request,
			$this->service,
			$this->userSession,
			$logger,
			$this->guard,
		);
	}//end setUp()

	/**
	 * Make the session report an authenticated user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function authenticate(string $uid = 'tester'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end authenticate()

	/**
	 * No number could be reserved: a 503 the client may retry, not a 500 (decision 167).
	 *
	 * @return void
	 */
	public function testCreateWithoutANumberIs503(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"caseId":"zaak-1"}');
		$this->service->method('compose')->willThrowException(
			new \OCA\Dossiq\Exception\RefusedException(
				rule: 'document-number-unavailable',
				sentence: 'No number.',
				status: \OCA\Dossiq\Exception\RefusedException::STATUS_INDETERMINATE
			)
		);

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame('document-number-unavailable', $response->getData()['error']);
	}//end testCreateWithoutANumberIs503()

	/**
	 * A field edit never writes the number or the chain pointers (REQ-BES-012).
	 *
	 * @return void
	 */
	public function testUpdateNeverWritesTheNumberOrThePointers(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn(
			'{"rationale":"x","reference":"B-1999-000001","supersedes":"a","supersededBy":"b"}'
		);
		$this->service->expects($this->once())->method('updateFields')
			->with('besch-1', ['rationale' => 'x'])
			->willReturn(['id' => 'besch-1']);

		$this->assertSame(Http::STATUS_OK, $this->controller->update('besch-1')->getStatus());
	}//end testUpdateNeverWritesTheNumberOrThePointers()

	/**
	 * A handler who may change the case issues the successor with exactly the content they sent.
	 *
	 * @return void
	 */
	public function testAHandlerWithMutationAccessIssuesTheSuccessor(): void {
		$this->authenticate();
		$this->service->method('find')->willReturn(['id' => 'besch-1', 'caseId' => 'case-1']);
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->request->method('getParams')->willReturn(
			['id' => 'besch-1', 'decisionType' => 'amendment', 'rationale' => 'herzien', 'reference' => 'B-1999-000001']
		);
		$this->service->expects($this->once())->method('issueSuccessor')
			->with('besch-1', 'amendment', ['rationale' => 'herzien'], null)
			->willReturn(['id' => 'besch-2', 'reference' => 'B-2026-000124']);

		$response = $this->controller->successor('besch-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('B-2026-000124', $response->getData()['reference']);
	}//end testAHandlerWithMutationAccessIssuesTheSuccessor()

	/**
	 * Without mutation access on the case nothing is issued; an unknown beschikking is a 404; nobody signed in is a 401.
	 *
	 * @return void
	 */
	public function testSuccessorRefusals(): void {
		$this->service->expects($this->never())->method('issueSuccessor');
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls(null, $this->createMock(IUser::class), $this->createMock(IUser::class));
		$this->service->method('find')->willReturnOnConsecutiveCalls(null, ['id' => 'besch-1', 'caseId' => 'case-1']);
		$this->guard->method('allowsHandle')->willReturn(false);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller->successor('besch-1')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->successor('nope')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->successor('besch-1')->getStatus());
	}//end testSuccessorRefusals()

	/**
	 * A refusal answers with its own status and sentence; an unexpected failure is a generic 500.
	 *
	 * @return void
	 */
	public function testSuccessorRefusalCarriesItsStatusAndAFailureLeaksNothing(): void {
		$this->authenticate();
		$this->service->method('find')->willReturn(['id' => 'besch-1', 'caseId' => 'case-1']);
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->request->method('getParams')->willReturn(['decisionType' => 'amendment', 'templateId' => 'tpl-2']);
		$this->service->method('issueSuccessor')->willReturnOnConsecutiveCalls(
			$this->throwException(new \OCA\Dossiq\Exception\RefusedException(rule: 'already-superseded', sentence: 'Replaced by B-2026-000124.')),
			$this->throwException(new \RuntimeException('secret detail')),
		);

		$refused = $this->controller->successor('besch-1');
		$this->assertSame(Http::STATUS_CONFLICT, $refused->getStatus());
		$this->assertSame('already-superseded', $refused->getData()['error']);

		$failed = $this->controller->successor('besch-1');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		$this->assertStringNotContainsString('secret', (string)json_encode($failed->getData()));
	}//end testSuccessorRefusalCarriesItsStatusAndAFailureLeaksNothing()

	/**
	 * A read of the original that fails is a generic 500 that leaks nothing, and nothing is issued.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAFailedReadOfTheOriginalIsAGeneric500(): void {
		$this->authenticate();
		$this->service->method('find')->willThrowException(new \RuntimeException('secret detail'));
		$this->service->expects($this->never())->method('issueSuccessor');

		$failed = $this->controller->successor('besch-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $failed->getStatus());
		$this->assertStringNotContainsString(needle: 'secret', haystack: (string)json_encode($failed->getData()));
	}//end testAFailedReadOfTheOriginalIsAGeneric500()

	/**
	 * An unauthenticated show request returns 401.
	 *
	 * @return void
	 */
	public function testShowRequiresAuth(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->show('besch-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testShowRequiresAuth()

	/**
	 * A missing beschikking returns 404.
	 *
	 * @return void
	 */
	public function testShowNotFound(): void {
		$this->authenticate();
		$this->service->method('find')->willReturn(null);

		$response = $this->controller->show('besch-x');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testShowNotFound()

	/**
	 * A successful read returns the beschikking.
	 *
	 * @return void
	 */
	public function testShowSuccess(): void {
		$this->authenticate();
		$this->service->method('find')->willReturn(['id' => 'besch-1', 'currentStatus' => 'draft']);

		$response = $this->controller->show('besch-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('besch-1', $response->getData()['id']);
	}//end testShowSuccess()

	/**
	 * Composing without zaakId returns 400.
	 *
	 * @return void
	 */
	public function testCreateRequiresZaakId(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{}');

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testCreateRequiresZaakId()

	/**
	 * A successful compose returns 201.
	 *
	 * @return void
	 */
	public function testCreateSuccess(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"caseId":"zaak-1"}');
		$this->service->method('compose')->willReturn(['id' => 'besch-1', 'currentStatus' => 'draft']);

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}//end testCreateSuccess()

	/**
	 * OpenRegister refusing the caller create rights on the schema is a 403, not the generic 500.
	 *
	 * @return void
	 */
	public function testCreateRefusedByOpenRegisterIs403(): void {
		$this->authenticate('outsider');
		$this->request->method('getContent')->willReturn('{"caseId":"zaak-1"}');
		$this->service->method('compose')->willThrowException(
			new NotAuthorizedException("User 'outsider' does not have permission to 'create' objects in schema 'Beschikking'")
		);

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'You may not do this'], $response->getData());
	}//end testCreateRefusedByOpenRegisterIs403()

	/**
	 * Any other failure on compose stays the generic 500.
	 *
	 * @return void
	 */
	public function testCreateOtherFailureIs500(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"caseId":"zaak-1"}');
		$this->service->method('compose')->willThrowException(new \LogicException('broken'));

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Could not complete the request'], $response->getData());
	}//end testCreateOtherFailureIs500()

	/**
	 * Insufficient mandaat maps to 403.
	 *
	 * @return void
	 */
	public function testAkkoordMandaatForbidden(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"approvedBy":"consulent-1"}');
		$this->service->method('akkoord')->willThrowException(new RuntimeException('mandaat_insufficient'));

		$response = $this->controller->akkoord('besch-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAkkoordMandaatForbidden()

	/**
	 * Editing an immutable beschikking maps to 409.
	 *
	 * @return void
	 */
	public function testUpdateImmutableConflict(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"rationale":"x"}');
		$this->service->method('updateFields')->willThrowException(new RuntimeException('immutable'));

		$response = $this->controller->update('besch-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
	}//end testUpdateImmutableConflict()

	/**
	 * An edit of a signed beschikking answers 409 with the immutable sentence.
	 *
	 * @spec openspec/specs/decision-generation/spec.md
	 *
	 * @return void
	 */
	public function testAnEditAfterSigningIsRefusedWith409AndTheImmutableSentence(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"rationale":"x"}');
		$this->service->method('updateFields')->willThrowException(new RuntimeException('immutable'));

		$response = $this->controller->update('besch-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('Beschikking is immutable in its current status', $response->getData()['error']);
	}//end testAnEditAfterSigningIsRefusedWith409AndTheImmutableSentence()

	/**
	 * Signing without a tspProvider returns 400.
	 *
	 * @return void
	 */
	public function testOndertekenRequiresProvider(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{}');

		$response = $this->controller->onderteken('besch-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testOndertekenRequiresProvider()

	/**
	 * A signing request filinq took answers 202, and one it could not take 503.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	public function testOndertekenAnswersAcceptedOrUnavailable(): void {
		$this->authenticate();
		$this->request->method('getContent')->willReturn('{"tspProvider":"filinq"}');
		$this->service->method('onderteken')->willReturnOnConsecutiveCalls(
			['id' => 'besch-1', 'signing' => ['state' => 'requested']],
			$this->throwException(new RuntimeException('signing_unavailable')),
			$this->throwException(new RuntimeException('signing_in_progress')),
		);

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller->onderteken('besch-1')->getStatus());
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller->onderteken('besch-1')->getStatus());
		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->onderteken('besch-1')->getStatus());
	}//end testOndertekenAnswersAcceptedOrUnavailable()

	/**
	 * An invalid transition on verzend maps to 409.
	 *
	 * @return void
	 */
	public function testVerzendInvalidTransitionConflict(): void {
		$this->authenticate();
		$this->service->method('verzend')->willThrowException(new RuntimeException('invalid_transition'));

		$response = $this->controller->verzend('besch-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
	}//end testVerzendInvalidTransitionConflict()

	/**
	 * A refused transition answers 409 with the states the lifecycle allows instead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-invalid-state-transition-is-rejected
	 */
	public function testARefusedTransitionListsTheAllowedNextStates(): void {
		$this->authenticate();
		$this->service->method('verzend')->willThrowException(new InvalidTransitionException(allowedNext: ['sent', 'withdrawn']));

		$response = $this->controller->verzend('besch-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(
			['error' => 'Transition not allowed from the current status. Allowed next states: sent, withdrawn.'],
			$response->getData()
		);
	}//end testARefusedTransitionListsTheAllowedNextStates()

	/**
	 * A refused transition from a state with no way out says so.
	 *
	 * @return void
	 */
	public function testARefusedTransitionWithNoWayOutSaysSo(): void {
		$this->authenticate();
		$this->service->method('verzend')->willThrowException(new InvalidTransitionException());

		$response = $this->controller->verzend('besch-1');

		$this->assertSame(
			['error' => 'Transition not allowed from the current status. No next state is allowed now.'],
			$response->getData()
		);
	}//end testARefusedTransitionWithNoWayOutSaysSo()

	/**
	 * A beschikking no transport took answers the refusal, not a 500 (decision 148).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	public function testVerzendNotSentAnswersTheRefusal(): void {
		$this->authenticate();
		$this->service->method('verzend')->willThrowException(
			new RefusedException(
				rule: 'beschikking-no-address',
				sentence: 'This case has no address for the requester, so the beschikking was not sent. Add an address, then send it again.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$response = $this->controller->verzend('besch-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertStringContainsString('no address', json_encode($response->getData()));
	}//end testVerzendNotSentAnswersTheRefusal()
}//end class
