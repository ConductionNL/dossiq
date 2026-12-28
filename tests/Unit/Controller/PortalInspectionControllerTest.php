<?php

/**
 * PortalInspectionController tests: the assertion decides who completes, and only whitelisted fields travel.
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
 * @spec openspec/changes/inspection-checklists-onto-task/design.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PortalInspectionController;
use OCA\Dossiq\Kernel\Contracts\ExternalInspectionRunInterface;
use OCA\Dossiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see PortalInspectionController}.
 */
#[CoversClass(\OCA\Dossiq\Controller\PortalInspectionController::class)]
final class PortalInspectionControllerTest extends TestCase {

	/**
	 * The assertion verifier.
	 *
	 * @var PortalAssertionVerifierInterface&MockObject
	 */
	private PortalAssertionVerifierInterface $verifier;

	/**
	 * The external runs.
	 *
	 * @var ExternalInspectionRunInterface&MockObject
	 */
	private ExternalInspectionRunInterface $runs;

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
	 * Build the collaborators; the request carries a task, answers, remarks and fields that must not travel.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->verifier = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$this->runs = $this->createMock(originalClassName: ExternalInspectionRunInterface::class);
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->request->method('getHeader')->willReturn('jwt-token');
		$this->request->method('getRemoteAddress')->willReturn('192.0.2.7');
		$params = [
			'taskId' => 'task-9',
			'responses' => [['itemId' => 'q1', 'value' => 'ja']],
			'remarks' => 'goed',
			'assignee' => 'party:someone-else',
			'location' => ['lat' => 1],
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
		$this->runs->expects($this->never())->method('complete');

		$response = $this->controller()->complete();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testARejectedAssertionIsUnauthorized()

	/**
	 * Only the inspector audience may complete an inspection task.
	 *
	 * @return void
	 */
	public function testAnotherAudienceIsForbidden(): void {
		$this->verifier->method('verify')->willReturn(['sub' => 'bsn-1', 'audience' => 'citizen']);
		$this->runs->expects($this->never())->method('complete');

		$response = $this->controller()->complete();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'forbidden'], actual: $response->getData());
	}//end testAnotherAudienceIsForbidden()

	/**
	 * The verified claims, the task id and only the whitelisted fields reach the service; its answer is returned.
	 *
	 * @return void
	 */
	public function testTheCompletionCarriesTheClaimsAndTheWhitelistedFields(): void {
		$claims = ['sub' => 'sub-42', 'audience' => 'inspector'];
		$this->verifier->method('verify')->willReturn($claims);
		$this->runs->expects($this->once())->method('complete')
			->with($claims, 'task-9', ['responses' => [['itemId' => 'q1', 'value' => 'ja']], 'remarks' => 'goed'])
			->willReturn(['status' => 404, 'body' => ['error' => 'not_found']]);

		$response = $this->controller()->complete();

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testTheCompletionCarriesTheClaimsAndTheWhitelistedFields()

	/**
	 * The controller under test.
	 *
	 * @return PortalInspectionController The controller.
	 */
	private function controller(): PortalInspectionController {
		return new PortalInspectionController(
			appName: 'dossiq',
			request: $this->request,
			verifier: $this->verifier,
			runs: $this->runs,
			throttler: $this->throttler,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A task id that is not a string (an array smuggled in the body) reaches the service as an empty id.
	 *
	 * @return void
	 */
	public function testANonStringTaskIdTravelsAsEmpty(): void {
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->request->method('getHeader')->willReturn(value: 'jwt-token');
		$this->request->method('getParam')->willReturnCallback(
			callback: static fn (string $key, mixed $default = null): mixed => match ($key) {
				'taskId' => ['task-9'],
				default => $default,
			}
		);
		$claims = ['sub' => 'sub-42', 'audience' => 'inspector'];
		$this->verifier->method('verify')->willReturn(value: $claims);
		$this->runs->expects($this->once())->method('complete')
			->with($claims, '', [])
			->willReturn(value: ['status' => 404, 'body' => ['error' => 'not_found']]);

		$this->assertSame(expected: 404, actual: $this->controller()->complete()->getStatus());
	}//end testANonStringTaskIdTravelsAsEmpty()
}//end class
