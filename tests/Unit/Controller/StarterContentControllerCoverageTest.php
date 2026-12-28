<?php

/**
 * StarterContentController refusal and failure tests.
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
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\StarterContentController;
use OCA\Dossiq\Kernel\Contracts\CaseTypeRetirementServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DomainCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ShippedConfigurationServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A domain copy that finds nothing or fails, a step lookup without a register, and a thrown action.
 */
#[CoversClass(\OCA\Dossiq\Controller\StarterContentController::class)]
class StarterContentControllerCoverageTest extends TestCase {

	/**
	 * The domain copier.
	 *
	 * @var DomainCopyServiceInterface&MockObject
	 */
	private DomainCopyServiceInterface $domains;

	/**
	 * The reusable steps.
	 *
	 * @var ReusableProcessStepServiceInterface&MockObject
	 */
	private ReusableProcessStepServiceInterface $steps;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The controller under test.
	 *
	 * @var StarterContentController
	 */
	private StarterContentController $controller;

	/**
	 * Wire the controller with a request naming the new domain.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap([['name', '', 'Copy of Wonen']]);

		$this->domains = $this->createMock(originalClassName: DomainCopyServiceInterface::class);
		$this->steps   = $this->createMock(originalClassName: ReusableProcessStepServiceInterface::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);

		$this->controller = new StarterContentController(
			request: $request,
			shipped: $this->createMock(originalClassName: ShippedConfigurationServiceInterface::class),
			retirement: $this->createMock(originalClassName: CaseTypeRetirementServiceInterface::class),
			domains: $this->domains,
			steps: $this->steps,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A copy of a domain that does not exist answers 404.
	 *
	 * @return void
	 */
	public function testCopyingAMissingDomainIs404(): void {
		$result = ['domain' => '', 'reason' => 'not_found', 'complete' => false];
		$this->domains->expects($this->once())->method('copy')->with('dom-1', 'Copy of Wonen')->willReturn($result);

		$response = $this->controller->copyDomain(domainId: 'dom-1');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		self::assertSame(expected: $result, actual: $response->getData());
	}//end testCopyingAMissingDomainIs404()

	/**
	 * A copy that produced no domain for another reason answers 500.
	 *
	 * @return void
	 */
	public function testACopyThatMadeNothingIs500(): void {
		$this->domains->method('copy')->willReturn(['domain' => '', 'reason' => 'write_failed', 'complete' => false]);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $this->controller->copyDomain(domainId: 'dom-1')->getStatus());
	}//end testACopyThatMadeNothingIs500()

	/**
	 * Without a register a step's users cannot be listed: 503.
	 *
	 * @return void
	 */
	public function testStepUsersWithoutARegisterAre503(): void {
		$this->steps->expects($this->once())->method('usedBy')->with('step-1')->willReturn(null);

		$response = $this->controller->stepUsedBy(stepId: 'step-1');

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'The register is not available'], actual: $response->getData());
	}//end testStepUsersWithoutARegisterAre503()

	/**
	 * An action that throws is logged and answered 500 without its message.
	 *
	 * @return void
	 */
	public function testAThrownActionIs500AndLogged(): void {
		$this->steps->method('delete')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq starter: database gone', $this->arrayHasKey(key: 'exception'));

		$response = $this->controller->deleteStep(stepId: 'step-1');

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'The request could not be completed'], actual: $response->getData());
	}//end testAThrownActionIs500AndLogged()

	/**
	 * A controller whose request answers the given params.
	 *
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return StarterContentController
	 */
	private function controllerWith(array $params): StarterContentController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new StarterContentController(
			request: $request,
			shipped: $this->createMock(originalClassName: ShippedConfigurationServiceInterface::class),
			retirement: $this->createMock(originalClassName: CaseTypeRetirementServiceInterface::class),
			domains: $this->domains,
			steps: $this->steps,
			logger: $this->logger,
		);
	}//end controllerWith()

	/**
	 * Saving a step as reusable passes the body's step and answers the new step.
	 *
	 * @return void
	 */
	public function testSavingAStepAsReusablePassesTheStep(): void {
		$result = ['ok' => true, 'reason' => '', 'id' => 'step-9'];
		$this->steps->expects($this->once())->method('saveAsReusable')
			->with('ct-1', ['name' => 'Intake', 'description' => 'Eerste contact', 'leadTimeDays' => 5, 'assigneeRole' => 'behandelaar'])
			->willReturn($result);

		$response = $this->controllerWith(
			params: ['name' => 'Intake', 'description' => 'Eerste contact', 'leadTimeDays' => 5, 'assigneeRole' => 'behandelaar']
		)->saveStep(caseTypeId: 'ct-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: $result, actual: $response->getData());
	}//end testSavingAStepAsReusablePassesTheStep()

	/**
	 * A step body without fields falls back to the defaults; an unknown case type is 404, a failed save 409.
	 *
	 * @return void
	 */
	public function testSavingAStepOfAnUnknownCaseTypeIs404AndAFailedSave409(): void {
		$this->steps->expects($this->exactly(2))->method('saveAsReusable')
			->with('ct-x', ['name' => '', 'description' => '', 'leadTimeDays' => null, 'assigneeRole' => ''])
			->willReturnOnConsecutiveCalls(['ok' => false, 'reason' => 'not_found', 'id' => ''], ['ok' => false, 'reason' => 'write_failed', 'id' => '']);

		$controller = $this->controllerWith(params: []);

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->saveStep(caseTypeId: 'ct-x')->getStatus());
		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $controller->saveStep(caseTypeId: 'ct-x')->getStatus());
	}//end testSavingAStepOfAnUnknownCaseTypeIs404AndAFailedSave409()
}//end class
