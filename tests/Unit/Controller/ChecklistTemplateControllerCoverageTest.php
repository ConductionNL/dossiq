<?php

/**
 * ChecklistTemplateController coverage tests
 *
 * The create/update success paths and the update server fault.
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
 * @spec openspec/specs/inspection-checklists/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ChecklistTemplateController;
use OCA\Dossiq\Kernel\Contracts\ChecklistTemplateStoreInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Coverage tests for ChecklistTemplateController.
 */
#[CoversClass(\OCA\Dossiq\Controller\ChecklistTemplateController::class)]
class ChecklistTemplateControllerCoverageTest extends TestCase {

	/**
	 * @var ChecklistTemplateStoreInterface&MockObject
	 */
	private ChecklistTemplateStoreInterface $templates;

	/**
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var ChecklistTemplateController
	 */
	private ChecklistTemplateController $controller;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->templates = $this->createMock(originalClassName: ChecklistTemplateStoreInterface::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->controller = new ChecklistTemplateController(
			appName: 'dossiq',
			request: $this->request,
			templates: $this->templates,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Create strips identity fields and answers 201 with the stored template.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testCreateStripsIdentityAndAnswersCreated(): void {
		$this->request->method('getParams')->willReturn(
			['_route' => 'r', 'id' => 'x', 'uuid' => 'y', '@self' => ['id' => 'z'], 'name' => 'VTH', 'caseTypeRef' => 'ct-1']
		);
		$this->templates->expects($this->once())
			->method('create')
			->with(['name' => 'VTH', 'caseTypeRef' => 'ct-1'])
			->willReturn(['id' => 'new', 'name' => 'VTH']);

		$response = $this->controller->create();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'new', 'name' => 'VTH'], actual: $response->getData());
	}//end testCreateStripsIdentityAndAnswersCreated()

	/**
	 * A genuine fault on update is logged as an error and answered as 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testUpdateAnswersFiveHundredOnServerFault(): void {
		$this->request->method('getParams')->willReturn(['name' => 'New']);
		$this->templates->method('update')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())
			->method('error')
			->with('Failed to update checklist template uuid-1: db down', ['app' => 'dossiq']);

		$response = $this->controller->update(id: 'uuid-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(
			expected: ['message' => 'Failed to update checklist: db down'],
			actual: $response->getData()
		);
	}//end testUpdateAnswersFiveHundredOnServerFault()
}//end class
