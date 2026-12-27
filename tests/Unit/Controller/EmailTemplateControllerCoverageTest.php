<?php

/**
 * EmailTemplateController update refusal tests.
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
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\EmailTemplateController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Email\CaseMailDraft;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Only an administrator updates a template, and an unknown template answers 404.
 */
#[CoversClass(\OCA\Dossiq\Controller\EmailTemplateController::class)]
class EmailTemplateControllerCoverageTest extends TestCase {

	/**
	 * The template service.
	 *
	 * @var EmailTemplateServiceInterface&MockObject
	 */
	private EmailTemplateServiceInterface $templates;

	/**
	 * The controller for a user who is, or is not, an administrator.
	 *
	 * @param bool $admin Whether the user is an administrator.
	 *
	 * @return EmailTemplateController
	 */
	private function controller(bool $admin): EmailTemplateController {
		$this->templates = $this->createMock(originalClassName: EmailTemplateServiceInterface::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anouk');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->with('anouk')->willReturn($admin);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn([]);

		return new EmailTemplateController(
			request: $request,
			templateService: $this->templates,
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			userSession: $session,
			groupManager: $groups,
			caseAccessGuard: $this->createMock(originalClassName: CaseAccessQuestionInterface::class),
			caseMailDraft: $this->createMock(originalClassName: CaseMailDraft::class),
		);
	}//end controller()

	/**
	 * A non-administrator is refused and nothing is updated.
	 *
	 * @return void
	 */
	public function testANonAdministratorCannotUpdate(): void {
		$controller = $this->controller(admin: false);
		$this->templates->expects($this->never())->method('updateTemplate');

		$response = $controller->updateTemplate(templateId: 'tpl-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'forbidden'], actual: $response->getData());
	}//end testANonAdministratorCannotUpdate()

	/**
	 * An update the service refuses answers 404 with its message.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateAnswersNotFound(): void {
		$controller = $this->controller(admin: true);
		$this->templates->method('updateTemplate')->willThrowException(new RuntimeException('Template not found: tpl-9'));

		$response = $controller->updateTemplate(templateId: 'tpl-9');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Template not found: tpl-9'], actual: $response->getData());
	}//end testAnUnknownTemplateAnswersNotFound()
}//end class
