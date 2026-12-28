<?php

/**
 * MandaatMatrixController unit tests for probe, importPreview and escalateReject past validation.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-03-escalation-engine/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\MandaatMatrixController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\MandaatCheckServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatGebruikServiceInterface;
use OCA\Dossiq\Service\Mandate\MandateDecisions;
use OCA\Dossiq\Kernel\Contracts\MandaatImportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Tests\Support\PhpInputStream;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the JSON-body endpoints of MandaatMatrixController.
 */
#[CoversClass(\OCA\Dossiq\Controller\MandaatMatrixController::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class MandaatMatrixControllerCoverageTest extends TestCase {

	/**
	 * The mandate check.
	 *
	 * @var MandaatCheckServiceInterface&MockObject
	 */
	private MandaatCheckServiceInterface $check;

	/**
	 * The mandate-decision service.
	 *
	 * @var MandateDecisions&MockObject
	 */
	private MandateDecisions $decisions;

	/**
	 * The import service.
	 *
	 * @var MandaatImportServiceInterface&MockObject
	 */
	private MandaatImportServiceInterface $import;

	/**
	 * The store the case is read from.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * The controller under test, for an authenticated `alice`.
	 *
	 * @var MandaatMatrixController
	 */
	private MandaatMatrixController $controller;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->check = $this->createMock(originalClassName: MandaatCheckServiceInterface::class);
		$this->decisions = $this->createMock(originalClassName: MandateDecisions::class);
		$this->import = $this->createMock(originalClassName: MandaatImportServiceInterface::class);
		$this->objects = new FakeTermijnStore();

		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '');

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->controller = new MandaatMatrixController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			check: $this->check,
			gebruik: $this->createMock(originalClassName: MandaatGebruikServiceInterface::class),
			import: $this->import,
			settings: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			decisions: $this->decisions,
		);
	}//end setUp()

	/**
	 * Call an endpoint with a JSON request body.
	 *
	 * @param array<string, mixed> $body The body.
	 * @param callable             $run  The endpoint call.
	 *
	 * @return JSONResponse
	 */
	private function withBody(array $body, callable $run): JSONResponse {
		return PhpInputStream::with(body: (string)json_encode($body), run: $run);
	}//end withBody()

	/**
	 * The probe asks the check with the session user and the server-side applicant identity,
	 * never the identity keys the client sent.
	 *
	 * @return void
	 */
	public function testProbeAsksWithTheServerSideIdentity(): void {
		$this->objects->seed('case', ['id' => 'c-1', 'initiatorType' => 'person', 'initiatorSourceId' => '999990019']);
		$verdict = ['authorized' => true, 'mandaatId' => 'm-1'];
		$this->check->expects($this->once())->method('isAuthorized')
			->with('alice', 'grant', 'c-1', ['amount' => 5, 'applicantBsn' => '999990019'])
			->willReturn($verdict);

		$response = $this->withBody(
			[
				'decisionType' => 'grant',
				'caseId' => 'c-1',
				'caseProperties' => ['amount' => 5, 'userBsn' => '1', 'applicantBsn' => '2', 'userBsnHash' => 'h', 'applicantBsnHash' => 'h'],
			],
			fn (): JSONResponse => $this->controller->probe()
		);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame($verdict, $response->getData());
	}//end testProbeAsksWithTheServerSideIdentity()

	/**
	 * A refusal from the check is answered with its own status and rule.
	 *
	 * @return void
	 */
	public function testProbeRefusalCarriesItsStatus(): void {
		$this->check->method('isAuthorized')->willThrowException(
			new RefusedException(rule: 'mandate-unknown', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);

		$response = $this->withBody(['decisionType' => 'grant', 'caseId' => 'c-unknown'], fn (): JSONResponse => $this->controller->probe());

		self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $response->getStatus());
		self::assertSame('mandate-unknown', $response->getData()['error']);
		self::assertSame('mandate_unknown', $response->getData()['code']);
	}//end testProbeRefusalCarriesItsStatus()

	/**
	 * The import preview accepts the Dutch keys and answers 201 with the import.
	 *
	 * @return void
	 */
	public function testImportPreviewCreatesTheImport(): void {
		$this->import->expects($this->once())->method('importFromCsv')
			->with('B-1', 'Mandaatbesluit', 'u-1', "a;b\n")
			->willReturn(['id' => 'imp-1']);

		$response = $this->withBody(
			['besluitNummer' => 'B-1', 'besluitNaam' => 'Mandaatbesluit', 'decideskUuid' => 'u-1', 'csv' => "a;b\n"],
			fn (): JSONResponse => $this->controller->importPreview()
		);

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame(['id' => 'imp-1'], $response->getData());
	}//end testImportPreviewCreatesTheImport()

	/**
	 * A failing import is a 400 carrying the error.
	 *
	 * @return void
	 */
	public function testImportPreviewFailureIsBadRequest(): void {
		$this->import->method('importFromCsv')->willThrowException(new RuntimeException('bad csv'));

		$response = $this->withBody(
			['decisionNumber' => 'B-1', 'decisionName' => 'Mandaatbesluit', 'csv' => 'x'],
			fn (): JSONResponse => $this->controller->importPreview()
		);

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => 'bad csv'], $response->getData());
	}//end testImportPreviewFailureIsBadRequest()

	/**
	 * Rejecting with a reason answers the rejected escalation.
	 *
	 * @return void
	 */
	public function testEscalateRejectAnswersTheRejection(): void {
		$this->decisions->expects($this->once())->method('reject')
			->with('e-1', 'Onvoldoende onderbouwing')
			->willReturn(['id' => 'e-1', 'status' => 'rejected']);

		$response = $this->withBody(['reason' => 'Onvoldoende onderbouwing'], fn (): JSONResponse => $this->controller->escalateReject('e-1'));

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['id' => 'e-1', 'status' => 'rejected'], $response->getData());
	}//end testEscalateRejectAnswersTheRejection()

	/**
	 * A reject the engine refuses answers with the refusal's status.
	 *
	 * @return void
	 */
	public function testEscalateRejectRefusalCarriesItsStatus(): void {
		$this->decisions->method('reject')->willThrowException(
			new RefusedException(rule: 'mandate-decision-not-found', sentence: 'There is no open mandate decision with this id.', status: Http::STATUS_NOT_FOUND)
		);

		$response = $this->withBody(['reason' => 'no'], fn (): JSONResponse => $this->controller->escalateReject('e-1'));

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testEscalateRejectRefusalCarriesItsStatus()
}//end class
