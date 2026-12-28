<?php

/**
 * PortalAdviceController tests: the assertion decides who completes, and only whitelisted fields travel.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/design.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PortalAdviceController;
use OCA\Dossiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Dossiq\Service\Advice\ExternalAdviceCompletion;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see PortalAdviceController}.
 */
#[CoversClass(\OCA\Dossiq\Controller\PortalAdviceController::class)]
final class PortalAdviceControllerTest extends TestCase {

	/**
	 * The assertion verifier.
	 *
	 * @var PortalAssertionVerifierInterface&MockObject
	 */
	private PortalAssertionVerifierInterface $verifier;

	/**
	 * The advice completion.
	 *
	 * @var ExternalAdviceCompletion&MockObject
	 */
	private ExternalAdviceCompletion $advice;

	/**
	 * The throttler.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler $throttler;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Build the collaborators; the request carries a task, a conclusion, a comment and fields that must not travel.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->verifier  = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$this->advice    = $this->createMock(originalClassName: ExternalAdviceCompletion::class);
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
		$this->request   = $this->createMock(originalClassName: IRequest::class);
		$this->request->method('getHeader')->willReturn('jwt-token');
		$this->request->method('getRemoteAddress')->willReturn('192.0.2.7');
		$params = [
			'taskId' => 'task-9',
			'conclusion' => 'positive',
			'comment' => 'Past.',
			'assignee' => 'party:someone-else',
		];
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
	}//end setUp()

	/**
	 * An assertion that does not verify is throttled and refused before anything is completed.
	 *
	 * @return void
	 */
	public function testARejectedAssertionIsUnauthorized(): void {
		$this->verifier->method('verify')->with('jwt-token')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt')->with('dossiq_portal_assertion', '192.0.2.7');
		$this->advice->expects($this->never())->method('complete');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller()->complete()->getStatus());
	}//end testARejectedAssertionIsUnauthorized()

	/**
	 * Only the supplier audience, which an account made for a register object has, may answer.
	 *
	 * @return void
	 */
	public function testAnotherAudienceIsForbidden(): void {
		$this->verifier->method('verify')->willReturn(['sub' => 'bsn-1', 'audience' => 'citizen']);
		$this->advice->expects($this->never())->method('complete');

		$response = $this->controller()->complete();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'forbidden'], actual: $response->getData());
	}//end testAnotherAudienceIsForbidden()

	/**
	 * The verified claims, the task id and only the conclusion and comment reach the service; its answer is returned.
	 *
	 * @return void
	 */
	public function testTheAnswerCarriesTheClaimsAndTheTwoFields(): void {
		$claims = ['sub' => 'welstand@example.org', 'audience' => 'supplier'];
		$this->verifier->method('verify')->willReturn($claims);
		$this->advice->expects($this->once())->method('complete')
			->with($claims, ['taskId' => 'task-9', 'conclusion' => 'positive', 'comment' => 'Past.', 'files' => []])
			->willReturn(['status' => 200, 'body' => ['task' => 'task-9', 'conclusion' => 'positive']]);

		$response = $this->controller()->complete();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['task' => 'task-9', 'conclusion' => 'positive'], actual: $response->getData());
	}//end testTheAnswerCarriesTheClaimsAndTheTwoFields()

	/**
	 * The advice document forwarded under `adviesdocument[]` reaches the completion as one upload entry.
	 *
	 * @return void
	 */
	public function testTheForwardedDocumentReachesTheCompletion(): void {
		$claims = ['sub' => 'welstand@example.org', 'audience' => 'supplier'];
		$this->verifier->method('verify')->willReturn($claims);
		$this->request->method('getUploadedFile')->with('adviesdocument')->willReturn(
			['name' => ['../advies.pdf'], 'type' => ['application/pdf'], 'size' => [2048], 'tmp_name' => ['/tmp/php-advies']]
		);
		$this->advice->expects($this->once())->method('complete')
			->with(
				$claims,
				[
					'taskId' => 'task-9',
					'conclusion' => 'positive',
					'comment' => 'Past.',
					'files' => [['name' => 'advies.pdf', 'type' => 'application/pdf', 'size' => 2048, 'tmp_name' => '/tmp/php-advies']],
				]
			)
			->willReturn(['status' => 200, 'body' => ['task' => 'task-9', 'conclusion' => 'positive']]);

		$this->assertSame(expected: 200, actual: $this->controller()->complete()->getStatus());
	}//end testTheForwardedDocumentReachesTheCompletion()

	/**
	 * An upload PHP failed to receive is refused with 422 and the task is not completed.
	 *
	 * @return void
	 */
	public function testAFailedUploadIsRefusedBeforeTheCompletion(): void {
		$this->verifier->method('verify')->willReturn(['sub' => 'welstand@example.org', 'audience' => 'supplier']);
		$this->request->method('getUploadedFile')->with('adviesdocument')->willReturn(
			[
				'name' => ['kapot.pdf', 'advies.pdf'],
				'type' => ['application/pdf', 'application/pdf'],
				'size' => [0, 2048],
				'tmp_name' => ['', '/tmp/php-advies'],
				'error' => [UPLOAD_ERR_PARTIAL, UPLOAD_ERR_OK],
			]
		);
		$this->advice->expects($this->never())->method('complete');

		$response = $this->controller()->complete();

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: 'invalid', actual: $response->getData()['error']);
	}//end testAFailedUploadIsRefusedBeforeTheCompletion()

	/**
	 * A part without a file is no document: it is dropped and the good one beside it reaches the completion.
	 *
	 * @return void
	 */
	public function testAPartWithoutAFileIsDroppedBeforeTheCompletion(): void {
		$claims = ['sub' => 'welstand@example.org', 'audience' => 'supplier'];
		$this->verifier->method('verify')->willReturn($claims);
		$this->request->method('getUploadedFile')->with('adviesdocument')->willReturn(
			[
				'name' => ['', 'advies.pdf'],
				'type' => ['', 'application/pdf'],
				'size' => [0, 2048],
				'tmp_name' => ['', '/tmp/php-advies'],
				'error' => [UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
			]
		);
		$this->advice->expects($this->once())->method('complete')
			->with(
				$claims,
				[
					'taskId' => 'task-9',
					'conclusion' => 'positive',
					'comment' => 'Past.',
					'files' => [['name' => 'advies.pdf', 'type' => 'application/pdf', 'size' => 2048, 'tmp_name' => '/tmp/php-advies']],
				]
			)
			->willReturn(['status' => 200, 'body' => ['task' => 'task-9', 'conclusion' => 'positive']]);

		$this->assertSame(expected: 200, actual: $this->controller()->complete()->getStatus());
	}//end testAPartWithoutAFileIsDroppedBeforeTheCompletion()

	/**
	 * The controller under test.
	 *
	 * @return PortalAdviceController The controller.
	 */
	private function controller(): PortalAdviceController {
		return new PortalAdviceController(
			appName: 'dossiq',
			request: $this->request,
			verifier: $this->verifier,
			advice: $this->advice,
			throttler: $this->throttler,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()
}//end class
