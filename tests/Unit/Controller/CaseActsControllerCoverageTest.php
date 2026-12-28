<?php

/**
 * CaseActsController Coverage Test
 *
 * The abort route, a malformed incompleteness body and a malformed overview
 * list, over a doubled CaseActCalls so each delegation is asserted exactly.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseActsController;
use OCA\Dossiq\Controller\Support\CaseActCalls;
use OCA\Dossiq\Kernel\Contracts\CaseActsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActsOverviewInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Abort, a non-array fields param, and a non-array act list for a reader.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseActsController::class)]
final class CaseActsControllerCoverageTest extends TestCase {
	/**
	 * The calls double.
	 *
	 * @var CaseActCalls&MockObject
	 */
	private CaseActCalls&MockObject $calls;

	/**
	 * The acts double.
	 *
	 * @var CaseActsInterface&MockObject
	 */
	private CaseActsInterface&MockObject $acts;

	/**
	 * The overview double.
	 *
	 * @var CaseActsOverviewInterface&MockObject
	 */
	private CaseActsOverviewInterface&MockObject $overview;

	/**
	 * Doubles whose guarded/answered run the closure.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->acts = $this->createMock(originalClassName: CaseActsInterface::class);
		$this->overview = $this->createMock(originalClassName: CaseActsOverviewInterface::class);
		$this->calls = $this->createMock(originalClassName: CaseActCalls::class);
		$this->calls->method('acts')->willReturn($this->acts);
		$this->calls->method('guarded')->willReturnCallback(
			static fn (string $caseId, callable $run): JSONResponse => new JSONResponse($run())
		);
		$this->calls->method('answered')->willReturnCallback(
			static fn (string $caseId, callable $run): JSONResponse => new JSONResponse($run())
		);
		$this->calls->method('translated')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The controller over a request with these params.
	 *
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return CaseActsController
	 */
	private function controller(array $params): CaseActsController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new CaseActsController(appName: 'dossiq', request: $request, calls: $this->calls, overview: $this->overview);
	}//end controller()

	/**
	 * Abort reaches abort() with every param, and is marked deprecated in favour of the abort action.
	 *
	 * @return void
	 */
	public function testAbortReachesTheAbortActAndIsDeprecated(): void {
		$this->acts->expects($this->never())->method('finish');
		$this->acts->expects($this->once())->method('abort')
			->with(caseId: 'case-1', reason: 'Ingetrokken', resultTypeId: 'rt-9', toStatus: 'st-end')
			->willReturn(['caseId' => 'case-1', 'aborted' => true]);

		$response = $this->controller(params: ['reason' => 'Ingetrokken', 'resultTypeId' => 'rt-9', 'status' => 'st-end'])
			->abort(caseId: 'case-1');

		$this->assertSame(expected: ['caseId' => 'case-1', 'aborted' => true], actual: $response->getData());
		$headers = $response->getHeaders();
		$this->assertSame(expected: 'true', actual: $headers['Deprecation']);
		$this->assertSame(expected: 'x-openregister-action.abort', actual: $headers['X-Dossiq-Successor']);
	}//end testAbortReachesTheAbortActAndIsDeprecated()

	/**
	 * Abort without params passes empty strings, not nulls.
	 *
	 * @return void
	 */
	public function testAbortWithoutParamsPassesEmptyStrings(): void {
		$this->acts->expects($this->once())->method('abort')
			->with(caseId: 'case-1', reason: '', resultTypeId: '', toStatus: '')
			->willReturn([]);

		$this->controller(params: [])->abort(caseId: 'case-1');
	}//end testAbortWithoutParamsPassesEmptyStrings()

	/**
	 * A fields param that is not a list records no fields rather than failing.
	 *
	 * @return void
	 */
	public function testANonArrayFieldsParamRecordsNoFields(): void {
		$this->acts->expects($this->once())->method('recordIncompleteness')
			->with(caseId: 'case-1', fields: [])
			->willReturn(['caseId' => 'case-1', 'missingFields' => []]);

		$response = $this->controller(params: ['fields' => 'applicantAddress'])->incompleteness(caseId: 'case-1');

		$this->assertSame(expected: 'x-openregister-action.record-incompleteness', actual: $response->getHeaders()['X-Dossiq-Successor']);
	}//end testANonArrayFieldsParamRecordsNoFields()

	/**
	 * For a reader, a list that is not an array is left alone and the other list is still refused.
	 *
	 * @return void
	 */
	public function testANonArrayListIsLeftAloneForAReader(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->calls->method('reader')->willReturn($user);
		$this->calls->method('mayAct')->willReturn(false);
		$this->overview->method('overview')->with(caseId: 'case-1')->willReturn([
			'acts' => 'not-a-list',
			'alwaysAvailable' => [['act' => 'note', 'allowed' => true, 'reason' => ''], 'stray'],
		]);

		$data = $this->controller(params: [])->acts(caseId: 'case-1')->getData();

		$this->assertSame(expected: 'not-a-list', actual: $data['acts']);
		$this->assertSame(
			expected: [['act' => 'note', 'allowed' => false, 'reason' => 'Claim this case first: only its handler acts on it.'], 'stray'],
			actual: $data['alwaysAvailable'],
		);
	}//end testANonArrayListIsLeftAloneForAReader()

	/**
	 * A reader who may not read gets the guard's answer unchanged and no overview is read.
	 *
	 * @return void
	 */
	public function testARefusedReaderGetsTheGuardsAnswer(): void {
		$refusal = new JSONResponse(['error' => 'not-authorized'], 403);
		$this->calls->method('reader')->willReturn($refusal);
		$this->overview->expects($this->never())->method('overview');

		$this->assertSame(expected: $refusal, actual: $this->controller(params: [])->acts(caseId: 'case-1'));
	}//end testARefusedReaderGetsTheGuardsAnswer()
}//end class
