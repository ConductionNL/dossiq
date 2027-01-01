<?php

/**
 * CaseDefinitionController Unit Tests (zaaktype-copy)
 *
 * Covers the `copy()` and `delete()` REST surface added by the
 * zaaktype-copy change: guard-reason to HTTP-status mapping
 * (not_found => 404, published => 409) and the happy paths.
 *
 * @category Tests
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
 * @spec openspec/changes/archive/2026-07-13-zaaktype-copy/tasks.md#T14
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseDefinitionController;
use OCA\Dossiq\Service\CaseDefinitionExportService;
use OCA\Dossiq\Service\CaseDefinitionImportService;
use OCA\Dossiq\Service\CaseTypeCopyService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for CaseDefinitionController::copy() and ::delete().
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseDefinitionController::class)]
class CaseDefinitionControllerTest extends TestCase {

	/**
	 * @var CaseTypeCopyService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private CaseTypeCopyService $copyService;

	/**
	 * The controller under test.
	 *
	 * @var CaseDefinitionController
	 */
	private CaseDefinitionController $controller;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createMock(IRequest::class);
		$exportService = $this->createMock(CaseDefinitionExportService::class);
		$importService = $this->createMock(CaseDefinitionImportService::class);
		$this->copyService = $this->createMock(CaseTypeCopyService::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->controller = new CaseDefinitionController(
			appName: 'dossiq',
			request: $request,
			exportService: $exportService,
			importService: $importService,
			copyService: $this->copyService,
			logger: $logger,
		);
	}//end setUp()

	/**
	 * copy() returns 200 with the new case type on success.
	 *
	 * @return void
	 */
	public function testCopyReturnsNewCaseType(): void {
		$newCaseType = ['id' => 'new-uuid', 'title' => 'Copy of Omgevingsvergunning'];
		$this->copyService->method('copy')->with('source-uuid')->willReturn($newCaseType);

		$response = $this->controller->copy('source-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($newCaseType, $response->getData());
	}//end testCopyReturnsNewCaseType()

	/**
	 * copy() returns 404 when the source case type does not resolve.
	 *
	 * @return void
	 */
	public function testCopyReturns404WhenSourceMissing(): void {
		$this->copyService->method('copy')->with('missing')->willReturn(null);

		$response = $this->controller->copy('missing');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testCopyReturns404WhenSourceMissing()

	/**
	 * copy() reports a service fault as a 500 rather than as a copy.
	 *
	 * @return void
	 */
	public function testCopyReturns500WhenTheServiceThrows(): void {
		$this->copyService->method('copy')->willThrowException(new RuntimeException('storage gone'));

		$response = $this->controller->copy('source-uuid');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testCopyReturns500WhenTheServiceThrows()

	/**
	 * newVersion() returns 200 with the new draft version on success.
	 *
	 * @return void
	 */
	public function testNewVersionReturnsTheDraftVersion(): void {
		$next = ['id' => 'ct-2', 'title' => 'Omgevingsvergunning', 'version' => 2];
		$this->copyService->method('newVersion')->with('ct-1')->willReturn($next);

		$response = $this->controller->newVersion('ct-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($next, $response->getData());
	}//end testNewVersionReturnsTheDraftVersion()

	/**
	 * newVersion() returns 404 when the case type does not resolve.
	 *
	 * @return void
	 */
	public function testNewVersionReturns404WhenSourceMissing(): void {
		$this->copyService->method('newVersion')->with('missing')->willReturn(null);

		$response = $this->controller->newVersion('missing');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testNewVersionReturns404WhenSourceMissing()

	/**
	 * newVersion() reports a service fault as a 500.
	 *
	 * A half-made version reported as a success is worse than a refusal: the
	 * page would navigate to a draft that may not carry its children.
	 *
	 * @return void
	 */
	public function testNewVersionReturns500WhenTheServiceThrows(): void {
		$this->copyService->method('newVersion')->willThrowException(new RuntimeException('storage gone'));

		$response = $this->controller->newVersion('ct-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testNewVersionReturns500WhenTheServiceThrows()



}//end class
