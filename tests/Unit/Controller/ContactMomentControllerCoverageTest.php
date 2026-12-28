<?php

/**
 * ContactMomentController Coverage Tests
 *
 * Pins the paths the authorization and contract tests leave out: an allowed
 * KCC caller who names no citizen gets a 400 from the list and voorblad
 * lookups (and nothing is read or recorded), and the "Nieuwe zaak" and
 * "Klacht registreren" quick-actions forward their request parameters to the
 * quick-action service and turn its RuntimeException into a 400.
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
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T11
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ContactMomentController;
use OCA\Dossiq\Kernel\Contracts\BurgerIdentificationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseVoorbladServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DoorverbindingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\GuardedCitizenLookupInterface;
use OCA\Dossiq\Kernel\Contracts\QuickActionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Missing-citizen and quick-action paths of ContactMomentController.
 */
#[CoversClass(\OCA\Dossiq\Controller\ContactMomentController::class)]
class ContactMomentControllerCoverageTest extends TestCase {

	/**
	 * The contactmoment service.
	 *
	 * @var ContactMomentServiceInterface&MockObject
	 */
	private ContactMomentServiceInterface&MockObject $contactMoments;

	/**
	 * The voorblad service.
	 *
	 * @var CaseVoorbladServiceInterface&MockObject
	 */
	private CaseVoorbladServiceInterface&MockObject $voorblad;

	/**
	 * The quick-action service.
	 *
	 * @var QuickActionServiceInterface&MockObject
	 */
	private QuickActionServiceInterface&MockObject $quickActions;

	/**
	 * The guarded citizen lookup, allowing the caller.
	 *
	 * @var GuardedCitizenLookupInterface&MockObject
	 */
	private GuardedCitizenLookupInterface&MockObject $lookups;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->contactMoments = $this->createMock(originalClassName: ContactMomentServiceInterface::class);
		$this->voorblad = $this->createMock(originalClassName: CaseVoorbladServiceInterface::class);
		$this->quickActions = $this->createMock(originalClassName: QuickActionServiceInterface::class);
		$this->lookups = $this->createMock(originalClassName: GuardedCitizenLookupInterface::class);
		$this->lookups->method('isAllowed')->willReturn(true);
	}//end setUp()

	/**
	 * The controller over these request parameters, with a signed-in KCC employee.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ContactMomentController
	 */
	private function controller(array $params = []): ContactMomentController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => ($params[$key] ?? $default));
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('kcc-1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ContactMomentController(
			appName: 'dossiq',
			request: $request,
			contactMomentService: $this->contactMoments,
			caseVoorbladService: $this->voorblad,
			quickActionService: $this->quickActions,
			transferService: $this->createMock(originalClassName: DoorverbindingServiceInterface::class),
			burgerService: $this->createMock(originalClassName: BurgerIdentificationServiceInterface::class),
			userSession: $session,
			lookups: $this->lookups,
		);
	}//end controller()

	/**
	 * Listing without a burgerId is a 400; nothing is read or recorded.
	 *
	 * @return void
	 */
	public function testIndexRequiresABurgerId(): void {
		$this->contactMoments->expects($this->never())->method('listForBurger');
		$this->lookups->expects($this->never())->method('recordAnswer');

		$response = $this->controller()->index(burgerId: '');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'burgerId is required'], $response->getData());
	}//end testIndexRequiresABurgerId()

	/**
	 * The voorblad without a burgerId is a 400; nothing is read or recorded.
	 *
	 * @return void
	 */
	public function testVoorbladRequiresABurgerId(): void {
		$this->voorblad->expects($this->never())->method('getCaseVoorblad');
		$this->lookups->expects($this->never())->method('recordAnswer');

		$response = $this->controller()->voorblad(burgerId: '');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'burgerId is required'], $response->getData());
	}//end testVoorbladRequiresABurgerId()

	/**
	 * "Nieuwe zaak" forwards case type, citizen and details and returns the result.
	 *
	 * @return void
	 */
	public function testNieuweZaakForwardsTheRequest(): void {
		$this->quickActions->expects($this->once())->method('executeNieuweZaak')
			->with('melding', 'bsn-1', ['reden' => 'x'])
			->willReturn(['caseId' => 'case-9']);

		$response = $this->controller(
			['caseType' => 'melding', 'burgerId' => 'bsn-1', 'details' => ['reden' => 'x']]
		)->nieuweZaak();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['caseId' => 'case-9'], $response->getData());
	}//end testNieuweZaakForwardsTheRequest()

	/**
	 * A failing "Nieuwe zaak" is a 400 carrying the service's message.
	 *
	 * @return void
	 */
	public function testNieuweZaakAnswers400OnServiceFailure(): void {
		$this->quickActions->method('executeNieuweZaak')->willThrowException(new RuntimeException('Unknown case type'));

		$response = $this->controller(['burgerId' => 'bsn-1'])->nieuweZaak();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Unknown case type'], $response->getData());
	}//end testNieuweZaakAnswers400OnServiceFailure()

	/**
	 * "Klacht registreren" forwards case, summary and citizen and returns the result.
	 *
	 * @return void
	 */
	public function testKlachtRegistrerenForwardsTheRequest(): void {
		$this->quickActions->expects($this->once())->method('executeKlachtRegistreren')
			->with('case-1', 'Te laat', 'bsn-1')
			->willReturn(['caseId' => 'klacht-1', 'deadline' => '2027-01-01']);

		$response = $this->controller(
			['caseId' => 'case-1', 'summary' => 'Te laat', 'burgerId' => 'bsn-1']
		)->klachtRegistreren();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['caseId' => 'klacht-1', 'deadline' => '2027-01-01'], $response->getData());
	}//end testKlachtRegistrerenForwardsTheRequest()

	/**
	 * A failing "Klacht registreren" is a 400 carrying the service's message.
	 *
	 * @return void
	 */
	public function testKlachtRegistrerenAnswers400OnServiceFailure(): void {
		$this->quickActions->method('executeKlachtRegistreren')->willThrowException(new RuntimeException('Case not found'));

		$response = $this->controller(['caseId' => 'case-x'])->klachtRegistreren();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Case not found'], $response->getData());
	}//end testKlachtRegistrerenAnswers400OnServiceFailure()
}//end class
