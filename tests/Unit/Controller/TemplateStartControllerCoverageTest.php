<?php

/**
 * TemplateStartController failure and case-type lookup tests.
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

use OCA\Dossiq\Controller\TemplateStartController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ContentTemplateServiceInterface;
use OCA\Dossiq\Service\Conversation\CaseRecordStore;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failing template read answers 500; a case scopes the templates to its case type.
 */
#[CoversClass(\OCA\Dossiq\Controller\TemplateStartController::class)]
class TemplateStartControllerCoverageTest extends TestCase {

	/**
	 * The case templates.
	 *
	 * @var CaseTemplateServiceInterface&MockObject
	 */
	private CaseTemplateServiceInterface $cases;

	/**
	 * The content templates.
	 *
	 * @var ContentTemplateServiceInterface&MockObject
	 */
	private ContentTemplateServiceInterface $content;

	/**
	 * The guard.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cases = $this->createMock(originalClassName: CaseTemplateServiceInterface::class);
		$this->content = $this->createMock(originalClassName: ContentTemplateServiceInterface::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller answering `$params` from the request.
	 *
	 * @param array<string, string> $params      The request parameters.
	 * @param CaseRecordStore|null  $caseRecords The case reader.
	 *
	 * @return TemplateStartController
	 */
	private function controller(array $params = [], ?CaseRecordStore $caseRecords = null): TemplateStartController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));

		return new TemplateStartController(
			request: $request,
			cases: $this->cases,
			content: $this->content,
			guard: $this->guard,
			session: $session,
			logger: $this->logger,
			caseRecords: $caseRecords
		);
	}//end controller()

	/**
	 * A failing case-template read answers 500 and logs why.
	 *
	 * @return void
	 */
	public function testAFailingCaseTemplateReadAnswersServerError(): void {
		$this->cases->method('templates')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq: could not list case templates: down');

		$response = $this->controller()->caseTemplates();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Could not read the templates'], actual: $response->getData());
	}//end testAFailingCaseTemplateReadAnswersServerError()

	/**
	 * A case the caller may not read is refused before any template is offered.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseIsForbidden(): void {
		$this->guard->method('allowsRead')->willReturn(false);
		$this->content->expects($this->never())->method('offered');

		$response = $this->controller(params: ['case' => 'case-1'])->contentTemplates(kind: 'note');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAnUnreadableCaseIsForbidden()

	/**
	 * A failing content-template read answers 500, and an absent register answers 503.
	 *
	 * @return void
	 */
	public function testAFailingOrAbsentContentReadIsAnswered(): void {
		$this->content->method('offered')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new RuntimeException('index gone')),
			null
		);
		$this->logger->expects($this->once())->method('error')->with('Dossiq: could not list content templates: index gone');

		$failed = $this->controller()->contentTemplates(kind: 'mail');
		$absent = $this->controller()->contentTemplates(kind: 'mail');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $failed->getStatus());
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $absent->getStatus());
	}//end testAFailingOrAbsentContentReadIsAnswered()

	/**
	 * Without a case reader, or for a case that does not exist, no case type scopes the list.
	 *
	 * @return void
	 */
	public function testACaseWithoutAReadableTypeScopesNothing(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$records = $this->createMock(originalClassName: CaseRecordStore::class);
		$records->method('read')->with('case-1')->willReturn(null);
		$records->expects($this->never())->method('caseTypeIdOf');
		$this->content->expects($this->exactly(count: 2))
			->method('offered')
			->with('task', '', '')
			->willReturn([['id' => 't1']]);

		$withoutReader = $this->controller(params: ['case' => 'case-1'])->contentTemplates(kind: 'task');
		$missingCase = $this->controller(params: ['case' => 'case-1'], caseRecords: $records)->contentTemplates(kind: 'task');

		$this->assertSame(expected: ['items' => [['id' => 't1']], 'total' => 1], actual: $withoutReader->getData());
		$this->assertSame(expected: ['items' => [['id' => 't1']], 'total' => 1], actual: $missingCase->getData());
	}//end testACaseWithoutAReadableTypeScopesNothing()
}//end class
