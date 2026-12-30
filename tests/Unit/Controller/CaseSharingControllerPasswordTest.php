<?php

/**
 * CaseSharingController: the optional access-link password.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseSharingController;
use OCA\Dossiq\Service\CaseSharingService;
use OCA\Dossiq\Service\CaseTransferService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the sharing controller passes on as the link's password.
 */
#[CoversClass(CaseSharingController::class)]
class CaseSharingControllerPasswordTest extends TestCase {

	/**
	 * The password a request carries, and the one the mint receives.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function passwords(): array {
		return [
			'absent'      => [null, null],
			'empty'       => ['', null],
			'blank'       => ['   ', null],
			'trimmed'     => ['  secret ', 'secret'],
			'plain'       => ['secret', 'secret'],
		];
	}//end passwords()

	/**
	 * A blank or missing password is sent as null; a real one is trimmed.
	 *
	 * @param mixed       $sent     What the request carried.
	 * @param string|null $expected What the mint receives.
	 *
	 * @return void
	 */
	#[DataProvider('passwords')]
	public function testThePasswordIsTrimmedOrNull(mixed $sent, ?string $expected): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['caseId' => 'case-1', 'password' => $sent][$key] ?? $default)
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = $this->createMock(CaseSharingService::class);
		$service->method('canUserAccessCase')->willReturn(true);
		$service->expects($this->once())->method('createTokenShare')
			->with($this->callback(static fn (array $mint): bool => $mint['password'] === $expected))
			->willReturn(['share' => ['id' => 's-1'], 'url' => 'https://x/s-1']);

		$controller = new CaseSharingController(
			request: $request,
			caseSharingService: $service,
			caseTransferService: $this->createMock(CaseTransferService::class),
			userSession: $session,
		);

		$this->assertTrue($controller->createShare()->getData()['success']);
	}//end testThePasswordIsTrimmedOrNull()
}//end class
