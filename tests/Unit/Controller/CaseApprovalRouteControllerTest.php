<?php

/**
 * The sign-off route endpoints: read the route, and the signer on turn acts on it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-signer-on-turn-acts-from-the-notes-header
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\CaseApprovalRouteController;
use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Controller\CaseApprovalRouteController::class)]
class CaseApprovalRouteControllerTest extends TestCase {

	/**
	 * The controller over a route service and a reader who may (or may not) read the case.
	 *
	 * @param CaseApprovalRouteInterface $route    The route service.
	 * @param bool                       $readable Whether the caller reads the case.
	 * @param array<string, string>      $params   The request body.
	 *
	 * @return CaseApprovalRouteController
	 */
	private function controller(CaseApprovalRouteInterface $route, bool $readable = true, array $params = []): CaseApprovalRouteController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => $params[$key] ?? $default);
		$readables = $this->createMock(ReadableObjectsInterface::class);
		$readables->method('hasCaller')->willReturn(true);
		$readables->method('findsAsCaller')->willReturn($readable);

		return new CaseApprovalRouteController('dossiq', $request, $route, $readables, $this->createMock(LoggerInterface::class));
	}//end controller()

	/**
	 * The act and remark reach the service; 201 with what decidiq recorded.
	 *
	 * @return void
	 */
	public function testRecordPassesTheActOn(): void {
		$route = $this->createMock(CaseApprovalRouteInterface::class);
		$route->expects($this->once())->method('record')->with('note', 'sign', 'Akkoord.')->willReturn(['action' => 'endorsed']);

		$response = $this->controller($route, params: ['act' => ' sign ', 'comment' => 'Akkoord.'])->record(caseId: ' note ');

		$this->assertSame([Http::STATUS_CREATED, ['action' => 'endorsed']], [$response->getStatus(), $response->getData()]);
	}//end testRecordPassesTheActOn()

	/**
	 * A refusal answers 400 with its reason; decidiq out of reach 503; an unreadable case 404 without acting.
	 *
	 * @return void
	 */
	public function testRefusalsAndFailures(): void {
		$refused = $this->createMock(CaseApprovalRouteInterface::class);
		$refused->method('record')->willThrowException(new InvalidArgumentException('It is not your turn on this route.'));
		$response = $this->controller($refused, params: ['act' => 'sign'])->record(caseId: 'note');
		$this->assertSame([Http::STATUS_BAD_REQUEST, ['error' => 'It is not your turn on this route.']], [$response->getStatus(), $response->getData()]);

		$decidiq = $this->createMock(CaseApprovalRouteInterface::class);
		$decidiq->method('record')->willThrowException(new RuntimeException('This stage is assigned to someone else.'));
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller($decidiq, params: ['act' => 'sign'])->record(caseId: 'note')->getStatus());

		$down = $this->createMock(CaseApprovalRouteInterface::class);
		$down->method('record')->willThrowException(new \Error('gone'));
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller($down, params: ['act' => 'sign'])->record(caseId: 'note')->getStatus());

		$hidden = $this->createMock(CaseApprovalRouteInterface::class);
		$hidden->expects($this->never())->method('record');
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller($hidden, readable: false, params: ['act' => 'sign'])->record(caseId: 'note')->getStatus());
	}//end testRefusalsAndFailures()
}//end class
