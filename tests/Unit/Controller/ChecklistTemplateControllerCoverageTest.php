<?php

/**
 * ChecklistTemplateController coverage tests
 *
 * The create/update success paths, the update server fault and the four
 * deprecated `*LegacyPath()` delegates.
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

		$response = $this->controller->createLegacyPath();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'new', 'name' => 'VTH'], actual: $response->getData());
	}//end testCreateStripsIdentityAndAnswersCreated()

	/**
	 * Update through the legacy path answers 200 with the stored template.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testUpdateLegacyPathAnswersOk(): void {
		$this->request->method('getParams')->willReturn(['id' => 'x', 'name' => 'New']);
		$this->templates->expects($this->once())
			->method('update')
			->with('uuid-1', ['name' => 'New'])
			->willReturn(['id' => 'uuid-1', 'name' => 'New']);

		$response = $this->controller->updateLegacyPath(id: 'uuid-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'uuid-1', 'name' => 'New'], actual: $response->getData());
	}//end testUpdateLegacyPathAnswersOk()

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

	/**
	 * The index legacy path passes the caseTypeRef filter through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testIndexLegacyPathPassesFilter(): void {
		$this->request->method('getParam')->with('caseTypeRef')->willReturn('ct-1');
		$this->templates->expects($this->once())
			->method('all')
			->with('ct-1')
			->willReturn([['id' => 'a']]);

		$response = $this->controller->indexLegacyPath();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [['id' => 'a']], actual: $response->getData());
	}//end testIndexLegacyPathPassesFilter()

	/**
	 * The destroy legacy path delegates to the store.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testDestroyLegacyPathDeletes(): void {
		$this->templates->expects($this->once())->method('delete')->with('uuid-9')->willReturn(true);

		$response = $this->controller->destroyLegacyPath(id: 'uuid-9');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Deleted'], actual: $response->getData());
	}//end testDestroyLegacyPathDeletes()
}//end class
