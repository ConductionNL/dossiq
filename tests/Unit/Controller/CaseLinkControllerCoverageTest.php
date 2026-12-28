<?php

/**
 * CaseLinkController refusal and conflict tests.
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
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseLinkController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OutcomeCascadeInterface;
use OCA\Dossiq\Kernel\Contracts\RoleLinkServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Anonymous callers and a cascade that conflicts.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseAccessRefusal::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseLinkController::class)]
class CaseLinkControllerCoverageTest extends TestCase {

	/**
	 * The role links.
	 *
	 * @var RoleLinkServiceInterface&MockObject
	 */
	private RoleLinkServiceInterface $links;

	/**
	 * The cascades.
	 *
	 * @var OutcomeCascadeInterface&MockObject
	 */
	private OutcomeCascadeInterface $cascades;

	/**
	 * Wire the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->links = $this->createMock(originalClassName: RoleLinkServiceInterface::class);
		$this->cascades = $this->createMock(originalClassName: OutcomeCascadeInterface::class);
	}//end setUp()

	/**
	 * The controller for the given caller, whom the guard allows.
	 *
	 * @param IUser|null $user The caller.
	 *
	 * @return CaseLinkController
	 */
	private function controller(?IUser $user): CaseLinkController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$guard->method('allowsHandle')->willReturn(true);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturn(null);

		return new CaseLinkController(
			appName: 'dossiq',
			request: $request,
			links: $this->links,
			cascades: $this->cascades,
			accessGuard: $guard,
			userSession: $session,
		);
	}//end controller()

	/**
	 * An anonymous caller reads no roles.
	 *
	 * @return void
	 */
	public function testAnonymousReadsNoRoles(): void {
		$this->links->expects($this->never())->method('rolesFor');

		$status = $this->controller(user: null)->roles(caseId: 'case-1')->getStatus();

		$this->assertContains(needle: $status, haystack: [Http::STATUS_UNAUTHORIZED, Http::STATUS_FORBIDDEN]);
	}//end testAnonymousReadsNoRoles()

	/**
	 * A reader gets the roles the service answers.
	 *
	 * @return void
	 */
	public function testReaderGetsRoles(): void {
		$this->links->expects($this->once())->method('rolesFor')->with('case-1')->willReturn(['roles' => ['bezwaar']]);

		$response = $this->controller(user: $this->createMock(originalClassName: IUser::class))->roles(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['roles' => ['bezwaar']], actual: $response->getData());
	}//end testReaderGetsRoles()

	/**
	 * An anonymous caller runs no cascade.
	 *
	 * @return void
	 */
	public function testAnonymousRunsNoCascade(): void {
		$this->cascades->expects($this->never())->method('run');

		$response = $this->controller(user: null)->cascade(name: 'gegrond', targetId: 't-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnonymousRunsNoCascade()

	/**
	 * A cascade that conflicts answers 409, with empty inputs when none were posted.
	 *
	 * @return void
	 */
	public function testConflictingCascadeIs409(): void {
		$this->cascades->method('caseOf')->willReturn('case-1');
		$this->cascades->expects($this->once())
			->method('run')
			->with('gegrond', 't-1', [])
			->willThrowException(new RuntimeException('Already cascaded'));

		$response = $this->controller(user: $this->createMock(originalClassName: IUser::class))->cascade(name: 'gegrond', targetId: 't-1');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Already cascaded'], actual: $response->getData());
	}//end testConflictingCascadeIs409()
}//end class
