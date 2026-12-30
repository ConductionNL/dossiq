<?php

/**
 * The portal route that starts a Woo request answers each case with its own status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PortalRequestController;
use OCA\Dossiq\Controller\Support\SubmissionMadeOnce;
use OCA\Dossiq\Portal\PortalAssertionVerifier;
use OCA\Dossiq\Tests\Unit\Portal\PortalAssertionVerifierTest;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use OCA\Dossiq\Disclosure\DisclosureRequestRefused;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the controller with a real verifier and a mocked intake.
 */
#[UsesClass(\OCA\Dossiq\Portal\PortalAssertionVerifier::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRequestRefused::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\SubmissionMadeOnce::class)]
#[CoversClass(\OCA\Dossiq\Controller\PortalRequestController::class)]
class PortalRequestControllerTest extends TestCase {

	/**
	 * The intake the controller calls.
	 *
	 * @var RequestCaseIntake&MockObject
	 */
	private RequestCaseIntake&MockObject $intake;

	/**
	 * Build the controller for one request.
	 *
	 * @param string               $assertion The X-Portal-Subject header.
	 * @param array<string, mixed> $body      The forwarded body.
	 *
	 * @return PortalRequestController
	 */
	private function controller(string $assertion, array $body): PortalRequestController {
		/** @var IRequest&MockObject $request */
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($name === PortalAssertionVerifier::HEADER) ? $assertion : '');
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$this->intake = $this->createMock(RequestCaseIntake::class);

		return new PortalRequestController(
			appName: 'dossiq',
			request: $request,
			verifier: new PortalAssertionVerifier(config: null, secretOverride: 'a-dedicated-portaliq-secret-0123'),
			submissions: new SubmissionMadeOnce(intake: $this->intake),
			throttler: $this->createMock(IThrottler::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * A valid forward opens the case for the asserted resident, whatever the body says.
	 *
	 * @return void
	 */
	public function testAValidForwardOpensTheCaseForTheAssertedResident(): void {
		$controller = $this->controller(
			PortalAssertionVerifierTest::mint(),
			[
				'collectionId' => 'c-1',
				'onderwerp' => 'Parkeerbeleid',
				'omschrijving' => 'Alle stukken',
				'periodeVan' => '2025-01-01',
				'periodeTot' => '2025-12-31',
				'subjectRef' => 'subject-ref-mallory',
				'origin' => 'pipelinq',
			]
		);
		$this->intake->expects(self::once())->method('start')->with(
			[
				'subjectRef' => 'subject-ref-anna',
				'collectionId' => 'c-1',
				'onderwerp' => 'Parkeerbeleid',
				'omschrijving' => 'Alle stukken',
				'periodeVan' => '2025-01-01',
				'periodeTot' => '2025-12-31',
				'documentSoorten' => null,
				'toelichting' => null,
				'verzoekerNaam' => null,
				'verzoekerEmail' => null,
				'verzoekerType' => null,
				'origin' => 'portal',
				'originReference' => null,
				'audience' => 'client',
			]
		)->willReturn(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1']);

		$response = $controller->start();

		self::assertSame(201, $response->getStatus());
		self::assertSame(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1'], $response->getData());
	}//end testAValidForwardOpensTheCaseForTheAssertedResident()

	/**
	 * 🔴 The answers of steps 2 and 3 reach the intake, and the case number
	 * and date it answers reach the browser.
	 *
	 * A field that is not on the controller's own whitelist is dropped
	 * whatever the form sends, so a step could ask a question that never
	 * arrives, and nothing would say so (site-woo-request-in-steps REQ-SWS-010).
	 *
	 * @return void
	 */
	public function testTheNewAnswersReachTheIntakeAndTheCaseNumberComesBack(): void {
		$controller = $this->controller(
			PortalAssertionVerifierTest::mint(),
			[
				'onderwerp' => 'Parkeerbeleid',
				'documentSoorten' => ['besluiten', 'correspondentie'],
				'toelichting' => 'Het gaat om de Lindelaan.',
				'verzoekerNaam' => 'Sanne de Vries',
				'verzoekerEmail' => 'sanne@example.org',
				'verzoekerType' => 'journalist',
			]
		);
		$this->intake->expects(self::once())->method('start')->with(
			self::callback(
				static function (array $request): bool {
					return $request['documentSoorten'] === ['besluiten', 'correspondentie']
						&& $request['toelichting'] === 'Het gaat om de Lindelaan.'
						&& $request['verzoekerNaam'] === 'Sanne de Vries'
						&& $request['verzoekerEmail'] === 'sanne@example.org'
						&& $request['verzoekerType'] === 'journalist';
				}
			)
		)->willReturn(
			[
				'caseId' => 'case-1',
				'caseUrl' => 'https://x/case-1',
				'identifier' => '2026-0003',
				'deadline' => '2026-10-30',
			]
		);

		$response = $controller->start();

		self::assertSame(201, $response->getStatus());
		self::assertSame('2026-0003', $response->getData()['identifier']);
		self::assertSame('2026-10-30', $response->getData()['deadline']);
	}//end testTheNewAnswersReachTheIntakeAndTheCaseNumberComesBack()

	/**
	 * The audience, which says how the resident logged in, comes from the
	 * assertion; one in the body is never read.
	 *
	 * @return void
	 */
	public function testTheAssertedAudienceReachesTheIntakeAndTheBodysIsIgnored(): void {
		$controller = $this->controller(
			assertion: PortalAssertionVerifierTest::mint(['audience' => 'business']),
			body: ['onderwerp' => 'Parkeerbeleid', 'audience' => 'client', 'intakeIdentification' => 'digid']
		);
		$this->intake->expects(self::once())->method('start')->with(
			self::callback(
				callback: static fn (array $request): bool => $request['audience'] === 'business'
					&& array_key_exists('intakeIdentification', $request) === false
			)
		)->willReturn(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1']);

		self::assertSame(expected: 201, actual: $controller->start()->getStatus());
	}//end testTheAssertedAudienceReachesTheIntakeAndTheBodysIsIgnored()

	/**
	 * The branch a company session carries on the assertion reaches the
	 * intake; a branch in the body is never read (portal-case-list-declarations D3).
	 *
	 * @return void
	 */
	public function testTheAssertedBranchReachesTheIntakeAndTheBodysIsIgnored(): void {
		$controller = $this->controller(
			PortalAssertionVerifierTest::mint(['branch' => '000012345678']),
			['onderwerp' => 'Parkeerbeleid', 'branch' => '999999999999']
		);
		$this->intake->expects(self::once())->method('start')->with(
			self::callback(static fn (array $request): bool => $request['branch'] === '000012345678')
		)->willReturn(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1']);

		self::assertSame(201, $controller->start()->getStatus());
	}//end testTheAssertedBranchReachesTheIntakeAndTheBodysIsIgnored()

	/**
	 * Without a branch on the assertion the request names none, whatever the body says.
	 *
	 * @return void
	 */
	public function testWithoutAnAssertedBranchTheRequestNamesNone(): void {
		$controller = $this->controller(
			PortalAssertionVerifierTest::mint(),
			['onderwerp' => 'Parkeerbeleid', 'branch' => '999999999999']
		);
		$this->intake->expects(self::once())->method('start')->with(
			self::callback(static fn (array $request): bool => array_key_exists('branch', $request) === false)
		)->willReturn(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1']);

		self::assertSame(201, $controller->start()->getStatus());
	}//end testWithoutAnAssertedBranchTheRequestNamesNone()

	/**
	 * A company on a municipal portal may file a Woo request (site-business-and-authorisation D1).
	 *
	 * @return void
	 */
	public function testACompanyIsServed(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['audience' => 'business']), ['onderwerp' => 'Parkeerbeleid']);
		$this->intake->method('start')->willReturn(['caseId' => 'case-1', 'caseUrl' => 'https://x/case-1']);

		self::assertSame(201, $controller->start()->getStatus());
	}//end testACompanyIsServed()

	/**
	 * No assertion, no request.
	 *
	 * @return void
	 */
	public function testWithoutAValidAssertionTheAnswerIs401(): void {
		$controller = $this->controller('', ['onderwerp' => 'x']);
		$this->intake->expects(self::never())->method('start');

		self::assertSame(401, $controller->start()->getStatus());
	}//end testWithoutAValidAssertionTheAnswerIs401()

	/**
	 * An audience dossiq does not serve this action to is refused.
	 *
	 * @return void
	 */
	public function testASupplierIsRefused(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['audience' => 'supplier']), ['onderwerp' => 'x']);
		$this->intake->expects(self::never())->method('start');

		self::assertSame(403, $controller->start()->getStatus());
	}//end testASupplierIsRefused()

	/**
	 * A citizen audience is served as well as client.
	 *
	 * @return void
	 */
	public function testACitizenIsServed(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['audience' => 'citizen']), ['onderwerp' => 'x']);
		$this->intake->method('start')->willReturn(['caseId' => 'c', 'caseUrl' => 'u']);

		self::assertSame(201, $controller->start()->getStatus());
	}//end testACitizenIsServed()

	/**
	 * Each refusal maps to its status.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function refusals(): array {
		return [
			'unusable' => [DisclosureRequestRefused::INVALID, 400],
			'not the resident\'s dossier' => [DisclosureRequestRefused::NOT_FOUND, 404],
			'no register or type' => [DisclosureRequestRefused::UNAVAILABLE, 503],
		];
	}//end refusals()

	/**
	 * A refusal from the intake answers its status and its reason.
	 *
	 * @param string $reason The refusal.
	 * @param int    $status The expected status.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusalAnswersItsStatus(string $reason, int $status): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(), ['onderwerp' => 'x']);
		$this->intake->method('start')->willThrowException(new DisclosureRequestRefused(reason: $reason, detail: 'detail'));

		$response = $controller->start();

		self::assertSame($status, $response->getStatus());
		self::assertSame($reason, $response->getData()['error']);
	}//end testARefusalAnswersItsStatus()
}//end class
