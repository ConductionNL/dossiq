<?php

/**
 * PersonLookupController refusal and failure tests.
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
 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PersonLookupController;
use OCA\Dossiq\Kernel\Contracts\PersonNumberLookupInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Anonymous callers, a failing lookup and a caller who may not look up.
 */
#[CoversClass(\OCA\Dossiq\Controller\PersonLookupController::class)]
class PersonLookupControllerCoverageTest extends TestCase {

	/**
	 * The lookup.
	 *
	 * @var PersonNumberLookupInterface&MockObject
	 */
	private PersonNumberLookupInterface $lookup;

	/**
	 * Wire the lookup double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->lookup = $this->createMock(originalClassName: PersonNumberLookupInterface::class);
	}//end setUp()

	/**
	 * The controller for the given session user, posting term 999990019.
	 *
	 * @param IUser|null $user The session user.
	 *
	 * @return PersonLookupController
	 */
	private function controller(?IUser $user): PersonLookupController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturn('999990019');

		return new PersonLookupController(appName: 'dossiq', request: $request, lookup: $this->lookup, userSession: $session);
	}//end controller()

	/**
	 * An anonymous caller is 401 and nothing is looked up.
	 *
	 * @return void
	 */
	public function testAnonymousIs401(): void {
		$this->lookup->expects($this->never())->method('findWithRegistry');

		$response = $this->controller(user: null)->lookup();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnonymousIs401()

	/**
	 * A failing lookup is 503.
	 *
	 * @return void
	 */
	public function testFailingLookupIs503(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->lookup->expects($this->once())
			->method('findWithRegistry')
			->with($user, '999990019')
			->willThrowException(new RuntimeException('brp down'));

		$response = $this->controller(user: $user)->lookup();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The lookup could not be completed. Try again later.', actual: $response->getData()['message']);
	}//end testFailingLookupIs503()

	/**
	 * A caller the lookup refuses is 403.
	 *
	 * @return void
	 */
	public function testRefusedCallerIs403(): void {
		$this->lookup->method('findWithRegistry')->willReturn(null);

		$response = $this->controller(user: $this->createMock(originalClassName: IUser::class))->lookup();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: 'You may not look a citizen up by BSN.', actual: $response->getData()['message']);
	}//end testRefusedCallerIs403()

	/**
	 * A found person is answered with the result count.
	 *
	 * @return void
	 */
	public function testFoundPersonCarriesTotal(): void {
		$this->lookup->method('findWithRegistry')->willReturn(['results' => [['bsn' => '999990019']]]);

		$response = $this->controller(user: $this->createMock(originalClassName: IUser::class))->lookup();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [['bsn' => '999990019']], 'total' => 1], actual: $response->getData());
	}//end testFoundPersonCarriesTotal()
}//end class
