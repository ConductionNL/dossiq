<?php

/**
 * AssistantController anonymous and error-type tests.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AssistantController;
use OCA\Dossiq\Kernel\Contracts\CaseAssistantServiceInterface;
use OCA\Dossiq\Kernel\Contracts\HermiqAssistantClientInterface;
use OCA\Dossiq\Service\Assistant\HermiqAssistantException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers what AssistantControllerTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Controller\AssistantController::class)]
#[UsesClass(\OCA\Dossiq\Service\Assistant\HermiqAssistantException::class)]
class AssistantControllerCoverageTest extends TestCase {

	/**
	 * The case assistant.
	 *
	 * @var CaseAssistantServiceInterface&MockObject
	 */
	private CaseAssistantServiceInterface&MockObject $assistant;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->assistant = $this->createMock(originalClassName: CaseAssistantServiceInterface::class);
	}//end setUp()

	/**
	 * The controller for a signed-in user, or an anonymous caller.
	 *
	 * @param boolean $signedIn Whether a user is signed in.
	 *
	 * @return AssistantController
	 */
	private function controller(bool $signedIn = true): AssistantController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('alice');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ['caseId' => 'case-1', 'message' => 'hallo'][$key] ?? $default
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AssistantController(
			appName: 'dossiq',
			request: $request,
			caseAssistantService: $this->assistant,
			hermiqClient: $this->createMock(originalClassName: HermiqAssistantClientInterface::class),
			userSession: $session,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()

	/**
	 * An anonymous caller is asked to authenticate for the AI features.
	 *
	 * @return void
	 */
	public function testAnonymousAiFeaturesAreUnauthorized(): void {
		$response = $this->controller(signedIn: false)->aiFeatures();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Authentication required'], actual: $response->getData());
	}//end testAnonymousAiFeaturesAreUnauthorized()

	/**
	 * Hermiq's 400, 401 and 403 are named for what they are.
	 *
	 * @return void
	 */
	public function testClientErrorsAreNamed(): void {
		$this->assistant->method('converse')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new HermiqAssistantException(message: 'bad', statusCode: 400)),
			$this->throwException(exception: new HermiqAssistantException(message: 'who', statusCode: 401)),
			$this->throwException(exception: new HermiqAssistantException(message: 'no', statusCode: 403))
		);
		$controller = $this->controller();

		$errors = [];
		foreach ([400, 401, 403] as $expected) {
			$response = $controller->converse();
			$this->assertSame(expected: $expected, actual: $response->getStatus());
			$errors[] = $response->getData()['error'];
		}

		$this->assertSame(expected: ['Invalid request', 'Authentication required', 'Access denied'], actual: $errors);
	}//end testClientErrorsAreNamed()
}//end class
