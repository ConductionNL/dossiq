<?php

/**
 * CaseIncidentController Coverage Tests
 *
 * Pins the paths the access golden leaves out: a reader's list carries each
 * incident's recording delay, a report or settlement missing its required
 * fields is a 400 that stores nothing, and a refusal from the incident store
 * is answered with the refusal's own status, rule slug and code.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseIncidentController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IncidentStoreInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Validation, delay and refusal paths of CaseIncidentController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseIncidentController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseCaller::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseIncidentControllerCoverageTest extends TestCase {

	/**
	 * The incident store.
	 *
	 * @var IncidentStoreInterface&MockObject
	 */
	private IncidentStoreInterface&MockObject $incidents;

	/**
	 * The guard, allowing everything.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->incidents = $this->createMock(originalClassName: IncidentStoreInterface::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->guard->method('allowsRead')->willReturn(true);
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller over these request parameters, with a signed-in user.
	 *
	 * @param array<string, string> $params The request parameters.
	 *
	 * @return CaseIncidentController
	 */
	private function controller(array $params = []): CaseIncidentController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => ($params[$key] ?? $default));
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));

		return new CaseIncidentController(
			appName: 'dossiq',
			request: $request,
			incidents: $this->incidents,
			accessGuard: $this->guard,
			userSession: $session,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * Each listed incident carries the delay the store computes for it.
	 *
	 * @return void
	 */
	public function testIndexAttachesTheRecordingDelayToEveryIncident(): void {
		$this->incidents->method('onCase')->with('case-1')->willReturn([['id' => 'a'], ['id' => 'b']]);
		$this->incidents->method('recordingDelayDays')->willReturnCallback(
			static fn (array $incident): int => ($incident['id'] === 'a' ? 3 : 0)
		);

		$response = $this->controller()->index('case-1');

		$this->assertSame(
			[
				'caseId' => 'case-1',
				'incidents' => [
					['id' => 'a', 'recordingDelayDays' => 3],
					['id' => 'b', 'recordingDelayDays' => 0],
				],
				'total' => 2,
			],
			$response->getData()
		);
	}//end testIndexAttachesTheRecordingDelayToEveryIncident()

	/**
	 * A report without a date or without a description is a 400 and stores nothing.
	 *
	 * @return void
	 */
	public function testRecordRefusesAnIncompleteReport(): void {
		$this->incidents->expects($this->never())->method('record');

		foreach ([['description' => 'x'], ['eventDate' => '2026-01-01', 'description' => '  ']] as $params) {
			$response = $this->controller($params)->record('case-1');

			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			$this->assertSame(
				['message' => 'Say when it happened and what happened.', 'error' => 'incident-incomplete'],
				$response->getData()
			);
		}
	}//end testRecordRefusesAnIncompleteReport()

	/**
	 * A refusal from the store on record is answered with its own status.
	 *
	 * @return void
	 */
	public function testRecordTranslatesARefusal(): void {
		$this->incidents->method('record')->willThrowException(
			new RefusedException(rule: 'incident-date-future', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);
		$this->logger->expects($this->once())->method('info');

		$response = $this->controller(['eventDate' => '2026-01-01', 'description' => 'Fall'])->record('case-1');

		$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $response->getStatus());
		$this->assertSame(
			['message' => '', 'error' => 'incident-date-future', 'code' => 'incident_date_future'],
			$response->getData()
		);
	}//end testRecordTranslatesARefusal()

	/**
	 * A refusal from the store on assign is answered with its own status.
	 *
	 * @return void
	 */
	public function testAssignTranslatesARefusal(): void {
		$this->incidents->method('assign')->willThrowException(
			new RefusedException(rule: 'incident-not-found', sentence: '', status: RefusedException::STATUS_REFUSED)
		);

		$response = $this->controller(['assignee' => 'bert'])->assign('case-1', 'inc-1');

		$this->assertSame(RefusedException::STATUS_REFUSED, $response->getStatus());
		$this->assertSame('incident-not-found', $response->getData()['error']);
	}//end testAssignTranslatesARefusal()

	/**
	 * Settling without an outcome is a 400 and settles nothing.
	 *
	 * @return void
	 */
	public function testSettleRequiresAnOutcome(): void {
		$this->incidents->expects($this->never())->method('settle');

		$response = $this->controller(['outcome' => '   '])->settle('case-1', 'inc-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['message' => 'Say what came of the report.', 'error' => 'incident-incomplete'],
			$response->getData()
		);
	}//end testSettleRequiresAnOutcome()

	/**
	 * An indeterminate refusal on settle is a 503 and logged as a warning.
	 *
	 * @return void
	 */
	public function testSettleTranslatesAnIndeterminateRefusal(): void {
		$this->incidents->method('settle')->willThrowException(
			new RefusedException(rule: 'incident-unreadable', sentence: '', status: RefusedException::STATUS_INDETERMINATE)
		);
		$this->logger->expects($this->once())->method('warning');

		$response = $this->controller(['outcome' => 'done'])->settle('case-1', 'inc-1');

		$this->assertSame(RefusedException::STATUS_INDETERMINATE, $response->getStatus());
		$this->assertSame('incident-unreadable', $response->getData()['error']);
	}//end testSettleTranslatesAnIndeterminateRefusal()
}//end class
