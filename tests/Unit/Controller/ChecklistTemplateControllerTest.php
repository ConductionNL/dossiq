<?php

/**
 * ChecklistTemplateController Unit Tests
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
use OCA\Dossiq\Service\Checklist\ChecklistTemplateStore;
use OCA\OpenRegister\Exception\ValidationException as OpenRegisterValidationException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ChecklistTemplateController.
 */
#[CoversClass(\OCA\Dossiq\Controller\ChecklistTemplateController::class)]
class ChecklistTemplateControllerTest extends TestCase {

	/**
	 * @var ChecklistTemplateStore|\PHPUnit\Framework\MockObject\MockObject
	 */
	private ChecklistTemplateStore $templates;

	/**
	 * @var IRequest|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IRequest $request;

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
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
		$this->templates = $this->createMock(ChecklistTemplateStore::class);
		$this->request = $this->createMock(IRequest::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = new ChecklistTemplateController(
			appName: 'dossiq',
			request: $this->request,
			templates: $this->templates,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Test that index returns 200 with checklist list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testIndexReturns200(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->templates
			->method('all')
			->willReturn([['id' => 'uuid-1', 'name' => 'Test Checklist']]);

		$response = $this->controller->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testIndexReturns200()

	/**
	 * Test that destroy returns 200 on successful deletion.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testDestroyReturns200OnSuccess(): void {
		$this->templates
			->method('delete')
			->willReturn(true);

		$response = $this->controller->destroy(id: 'uuid-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testDestroyReturns200OnSuccess()

	/**
	 * Test that destroy returns 500 when deletion fails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testDestroyReturns500OnFailure(): void {
		$this->templates
			->method('delete')
			->willReturn(false);

		$response = $this->controller->destroy(id: 'uuid-nonexistent');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
	}//end testDestroyReturns500OnFailure()

	/**
	 * Publishing a draft answers 200 with the published checklist.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md#scenario-version-checklist
	 */
	public function testPublishAnswersTheActiveVersion(): void {
		$this->templates
			->expects($this->once())
			->method('publish')
			->with('uuid-4')
			->willReturn(['id' => 'uuid-4', 'version' => 4, 'active' => true]);

		$response = $this->controller->publish(id: 'uuid-4');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertTrue(condition: $response->getData()['active']);
	}//end testPublishAnswersTheActiveVersion()

	/**
	 * A version that is not a draft, or unknown, is refused with a 400.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md#scenario-version-checklist
	 */
	public function testPublishRefusesAVersionThatIsNotADraft(): void {
		$this->templates
			->method('publish')
			->willThrowException(new \RuntimeException('Only a draft checklist version can be published'));

		$response = $this->controller->publish(id: 'uuid-3');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertStringContainsString(needle: 'draft', haystack: $response->getData()['message']);
	}//end testPublishRefusesAVersionThatIsNotADraft()

	/**
	 * The admin CRUD half of this controller carried the identical arm: a
	 * checklist whose payload the schema refuses came back as a 500, so an
	 * author who mistyped a field was told the server had broken.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testCreateAnswersFourHundredWhenOpenRegisterRefusesThePayload(): void {
		$this->request->method('getParams')->willReturn(['name' => '', 'caseTypeRef' => 'vth']);
		$this->templates
			->method('create')
			->willThrowException(
				new OpenRegisterValidationException(
					message: "Property 'caseTypeRef' should match format 'uuid' but 'vth' does not"
				)
			);

		$response = $this->controller->create();

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus(),
			message: 'A refused checklist payload is the author\'s fault, not a server fault.'
		);
		$this->assertStringContainsString(
			needle: "Property 'caseTypeRef'",
			haystack: (string)($response->getData()['message'] ?? ''),
			message: 'The response must name the property that failed.'
		);
	}//end testCreateAnswersFourHundredWhenOpenRegisterRefusesThePayload()

	/**
	 * The same on update.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testUpdateAnswersFourHundredWhenOpenRegisterRefusesThePayload(): void {
		$this->request->method('getParams')->willReturn(['name' => '']);
		$this->templates
			->method('update')
			->willThrowException(
				new OpenRegisterValidationException(
					message: "Property 'items' should be of type array but string given"
				)
			);

		$response = $this->controller->update(id: 'checklist-uuid');

		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $response->getStatus(),
			message: 'A refused checklist update is the author\'s fault, not a server fault.'
		);
	}//end testUpdateAnswersFourHundredWhenOpenRegisterRefusesThePayload()

	/**
	 * And the other way on create: a genuine fault stays a 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testCreateStillAnswersFiveHundredForAGenuineServerFault(): void {
		$this->request->method('getParams')->willReturn(['name' => 'VTH', 'caseTypeRef' => 'ct-1']);
		$this->templates
			->method('create')
			->willThrowException(new \TypeError('Argument #2 must be of type array, null given'));

		$response = $this->controller->create();

		$this->assertSame(
			expected: Http::STATUS_INTERNAL_SERVER_ERROR,
			actual: $response->getStatus(),
			message: 'A code fault is the server\'s fault and must stay a 500.'
		);
	}//end testCreateStillAnswersFiveHundredForAGenuineServerFault()

	/**
	 * A checklist must have a case type (Ruben's decision of 8 Dec 2026 on
	 * dossiq#6025): a create without one, or an update that clears it, is
	 * refused before anything is stored; an update that leaves it out keeps it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testAChecklistWithoutACaseTypeIsRefused(): void {
		$payloads = [['name' => 'VTH'], ['name' => 'VTH', 'caseTypeRef' => ''], ['name' => 'VTH', 'caseTypeRef' => '', 'caseType' => '  ']];
		$cleared = [['name' => 'VTH', 'caseTypeRef' => ''], ['name' => 'VTH', 'caseType' => null]];
		$this->request->method('getParams')->willReturnOnConsecutiveCalls(...[...$payloads, ...$cleared]);
		$this->templates->expects($this->never())->method('create');
		$this->templates->expects($this->never())->method('update');

		foreach ($payloads as $ignored) {
			$response = $this->controller->create();
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
			$this->assertSame(expected: ['message' => 'A checklist must have a case type.'], actual: $response->getData());
		}

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller->update(id: 'c-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller->update(id: 'c-1')->getStatus());
	}//end testAChecklistWithoutACaseTypeIsRefused()

	/**
	 * The editor's `caseTypeRef` or the stored `caseType` both count, and an
	 * update without either keeps the stored one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function testACaseTypeInEitherFieldIsAccepted(): void {
		$this->request->method('getParams')->willReturnOnConsecutiveCalls(
			['name' => 'VTH', 'caseType' => 'ct-1'],
			['name' => 'VTH', 'caseTypeRef' => '', 'caseType' => 'ct-1'],
			['name' => 'VTH']
		);
		$this->templates->expects($this->exactly(count: 2))->method('create')->willReturn(['id' => 'new']);
		$this->templates->expects($this->once())->method('update')->willReturn(['id' => 'c-1']);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $this->controller->create()->getStatus());
		$this->assertSame(expected: Http::STATUS_CREATED, actual: $this->controller->create()->getStatus());
		$this->assertSame(expected: Http::STATUS_OK, actual: $this->controller->update(id: 'c-1')->getStatus());
	}//end testACaseTypeInEitherFieldIsAccepted()
}//end class
