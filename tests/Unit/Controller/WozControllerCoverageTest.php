<?php

/**
 * WozController failure-path and optional-parameter tests.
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
 * @spec openspec/changes/archive/2026-07-14-brk-woz-register-adapters/proposal.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\WozController;
use OCA\Dossiq\Service\External\Woz\WozAdapterInterface;
use OCA\Dossiq\Service\External\Woz\WozLookupResult;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Adapter failures, the optional address parameters and the object lookup guard.
 */
#[CoversClass(\OCA\Dossiq\Controller\WozController::class)]
#[UsesClass(\OCA\Dossiq\Service\External\Woz\WozLookupResult::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\SignedIn::class)]
class WozControllerCoverageTest extends TestCase {

	/**
	 * The WOZ adapter.
	 *
	 * @var WozAdapterInterface&MockObject
	 */
	private WozAdapterInterface $wozAdapter;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The controller under test.
	 *
	 * @var WozController
	 */
	private WozController $controller;

	/**
	 * Wire a signed-in controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->wozAdapter = $this->createMock(originalClassName: WozAdapterInterface::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));

		$this->controller = new WozController(
			appName: 'dossiq',
			request: $this->request,
			wozAdapter: $this->wozAdapter,
			userSession: $session,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Serve query parameters from a map.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return void
	 */
	private function params(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
	}//end params()

	/**
	 * A failing nummeraanduiding lookup is logged and answered with a 500.
	 *
	 * @return void
	 */
	public function testDesignationLookupFailureIs500(): void {
		$this->params(params: ['addressDesignationId' => '0518010000123456']);
		$this->wozAdapter->method('lookupByNummeraanduiding')->willThrowException(new RuntimeException('timeout'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq WOZ nummeraanduiding lookup failed: timeout');

		$response = $this->controller->value();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'WOZ lookup failed'], actual: $response->getData());
	}//end testDesignationLookupFailureIs500()

	/**
	 * A non-empty huisletter and toevoeging are passed to the adapter; empty ones are not.
	 *
	 * @return void
	 */
	public function testOptionalAddressParametersArePassed(): void {
		$this->params(params: ['postcode' => '2511AA', 'houseNumber' => '12', 'huisletter' => 'b', 'huisnummertoevoeging' => '']);
		$this->wozAdapter->expects($this->once())
			->method('lookupAddress')
			->with('2511AA', '12', 'b', null)
			->willReturn(new WozLookupResult(lookupStatus: 'FOUND', wozObject: ['nummer' => '1'], dormant: false));

		$response = $this->controller->value();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'FOUND', actual: $response->getData()['lookupStatus']);
		$this->assertSame(expected: ['nummer' => '1'], actual: $response->getData()['wozObject']);
	}//end testOptionalAddressParametersArePassed()

	/**
	 * An empty wozobjectnummer is a 400 and the adapter is not asked.
	 *
	 * @return void
	 */
	public function testObjectRequiresNumber(): void {
		$this->wozAdapter->expects($this->never())->method('lookupByWozObjectNummer');

		$response = $this->controller->object(wozobjectnummer: '');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'wozobjectnummer is required'], actual: $response->getData());
	}//end testObjectRequiresNumber()

	/**
	 * A failing object lookup is logged and answered with a 500.
	 *
	 * @return void
	 */
	public function testObjectLookupFailureIs500(): void {
		$this->wozAdapter->method('lookupByWozObjectNummer')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq WOZ object lookup failed: down');

		$response = $this->controller->object(wozobjectnummer: '0518000012345');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'WOZ object lookup failed'], actual: $response->getData());
	}//end testObjectLookupFailureIs500()
}//end class
