<?php

/**
 * DsoController dashboard filter tests.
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DsoController;
use OCA\Dossiq\Controller\Support\CooperationRequestActions;
use OCA\Dossiq\Controller\Support\SignedInCaller;
use OCA\Dossiq\Controller\Support\GuardedCaseActions;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The dashboard passes a named procedure type and municipality on, and leaves unnamed ones out.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\SignedInCaller::class)]
#[UsesTrait(\OCA\Dossiq\Controller\Support\KeepsReadableCaseRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\RequestBodyFields::class)]
#[CoversClass(\OCA\Dossiq\Controller\DsoController::class)]
class DsoControllerCoverageTest extends TestCase {

	/**
	 * A named procedure type reaches the dashboard query; an empty municipality does not.
	 *
	 * @return void
	 */
	public function testTheDashboardPassesNamedFiltersOn(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['procedureType' => 'regulier', 'status' => 'granted'][$key] ?? $default)
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$cases = $this->createMock(GuardedCaseActions::class);
		$asked = [];
		$cases->expects($this->once())
			->method('dashboard')
			->willReturnCallback(
				static function (array $params, array $filters) use (&$asked): array {
					$asked = $params;
					return ['error' => null, 'results' => [['id' => 'case-1']]];
				}
			);

		$access = $this->createMock(CaseAccessQuestionInterface::class);
		$access->method('allowsRead')->willReturn(true);

		$controller = new DsoController(
			appName: 'dossiq',
			request: $request,
			cases: $cases,
			samenwerking: $this->createMock(CooperationRequestActions::class),
			caller: new SignedInCaller(userSession: $session, caseAccess: $access),
			logger: $this->createMock(LoggerInterface::class)
		);

		$response = $controller->dashboard();

		$this->assertSame(expected: ['granted'], actual: $asked['dsoStatus']);
		$this->assertSame(expected: 'regulier', actual: $asked['procedureType']);
		$this->assertArrayNotHasKey(key: 'municipalityCode', array: $asked);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [['id' => 'case-1']], 'count' => 1], actual: $response->getData());
	}//end testTheDashboardPassesNamedFiltersOn()
}//end class
