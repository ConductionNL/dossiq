<?php

/**
 * CaseArchiveController unarchive route tests.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseArchiveController;
use OCA\Dossiq\Controller\Support\CaseActCalls;
use OCA\Dossiq\Kernel\Contracts\CaseActsInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unarchive runs the act through the guard with the requested reason.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseArchiveController::class)]
class CaseArchiveControllerCoverageTest extends TestCase {

	/**
	 * The guarded call runs the unarchive act with the case and the reason from the request.
	 *
	 * @return void
	 */
	public function testUnarchiveRunsTheActWithTheReason(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->with('reason', '')->willReturn('Reopened on appeal');

		$acts = $this->createMock(originalClassName: CaseActsInterface::class);
		$acts->expects($this->once())->method('unarchive')
			->with('case-7', 'Reopened on appeal')
			->willReturn(['id' => 'case-7', 'archived' => false]);

		$calls = $this->createMock(originalClassName: CaseActCalls::class);
		$calls->method('acts')->willReturn($acts);
		$calls->expects($this->once())->method('guarded')->willReturnCallback(
			static function (string $caseId, callable $run): JSONResponse {
				return new JSONResponse(data: ['case' => $caseId, 'result' => $run()]);
			}
		);

		$controller = new CaseArchiveController(appName: 'dossiq', request: $request, calls: $calls);
		$response   = $controller->unarchive(caseId: 'case-7');

		self::assertSame(
			expected: ['case' => 'case-7', 'result' => ['id' => 'case-7', 'archived' => false]],
			actual: $response->getData()
		);
	}//end testUnarchiveRunsTheActWithTheReason()
}//end class
