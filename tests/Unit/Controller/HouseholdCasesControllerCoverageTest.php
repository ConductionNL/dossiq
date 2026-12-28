<?php

/**
 * HouseholdCasesController: an unreadable case, an empty household, and the
 * refusals and failures the household service throws.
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
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\HouseholdCasesController;
use OCA\Dossiq\Controller\Support\HouseholdReaderGate;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\CitizenLookupGuard;
use OCA\Dossiq\Service\SociaalDomein\HouseholdCases;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The household card's empty answers and its error branches.
 *
 *
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\HouseholdCasesController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\HouseholdReaderGate::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class HouseholdCasesControllerCoverageTest extends TestCase {

	/**
	 * The household service.
	 *
	 * @var HouseholdCases&MockObject
	 */
	private HouseholdCases $household;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The session.
	 *
	 * @var ISession&MockObject
	 */
	private ISession $session;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->household = $this->createMock(originalClassName: HouseholdCases::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->session = $this->createMock(originalClassName: ISession::class);
	}//end setUp()

	/**
	 * A case the household service cannot read answers no rows.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseAnswersNoRows(): void {
		$this->household->method('readCase')->willReturn(null);
		$this->household->expects(self::never())->method('householdBsns');
		$this->household->expects(self::never())->method('sameDomain');

		$response = $this->controller()->index(caseId: 'case-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['results' => []], $response->getData());
	}//end testAnUnreadableCaseAnswersNoRows()

	/**
	 * A case without a household answers no rows and reads no other case.
	 *
	 * @return void
	 */
	public function testACaseWithoutAHouseholdAnswersNoRows(): void {
		$this->household->method('readCase')->willReturn(['id' => 'case-1']);
		$this->household->method('householdBsns')->willReturn([]);
		$this->household->expects(self::never())->method('sameDomain');

		self::assertSame(['results' => []], $this->controller()->index(caseId: 'case-1')->getData());
	}//end testACaseWithoutAHouseholdAnswersNoRows()

	/**
	 * A refusal from the household service keeps its rule and status.
	 *
	 * @return void
	 */
	public function testARefusalOnIndexKeepsItsRule(): void {
		$this->household->method('readCase')->willThrowException(
			new RefusedException(rule: 'household-unknown', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);

		$response = $this->controller()->index(caseId: 'case-1');

		self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $response->getStatus());
		self::assertSame('household-unknown', $response->getData()['error']);
	}//end testARefusalOnIndexKeepsItsRule()

	/**
	 * A failure on index is logged and answered as a 500.
	 *
	 * @return void
	 */
	public function testAFailureOnIndexIsLoggedAndAnsweredAsFailed(): void {
		$this->household->method('readCase')->willThrowException(new RuntimeException('offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('HouseholdCasesController: household-cases failed', ['exception' => 'offline']);

		$response = $this->controller()->index(caseId: 'case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['message' => 'That did not work.', 'error' => 'household-failed'], $response->getData());
	}//end testAFailureOnIndexIsLoggedAndAnsweredAsFailed()

	/**
	 * A lookup on an unreadable case asks the other domains about nobody, and keeps that answer.
	 *
	 * @return void
	 */
	public function testALookupOnAnUnreadableCaseAsksAboutNobody(): void {
		$this->household->method('readCase')->willReturn(null);
		$this->household->expects(self::never())->method('ownDomain');
		$this->household->expects(self::once())
			->method('otherDomains')
			->with([], '', 'toestemming', 'fatma')
			->willReturn([]);
		$this->session->expects(self::once())
			->method('set')
			->with('dossiq.household-lookup.fatma.case-1', '[]');

		$response = $this->controller(ground: 'toestemming')->lookUp(caseId: 'case-1');

		self::assertSame(['results' => []], $response->getData());
	}//end testALookupOnAnUnreadableCaseAsksAboutNobody()

	/**
	 * A lookup on a readable case passes the household and its own domain on.
	 *
	 * @return void
	 */
	public function testALookupPassesTheHouseholdAndItsOwnDomainOn(): void {
		$this->household->method('readCase')->willReturn(['id' => 'case-1']);
		$this->household->method('householdBsns')->willReturn(['111222333']);
		$this->household->method('ownDomain')->willReturn('Jeugd');
		$this->household->expects(self::once())
			->method('otherDomains')
			->with(['111222333'], 'Jeugd', 'toestemming', 'fatma')
			->willReturn([['exists' => true, 'domain' => 'Wmo', 'contact' => 'anouk']]);

		$response = $this->controller(ground: 'toestemming')->lookUp(caseId: 'case-1');

		self::assertSame([['exists' => true, 'domain' => 'Wmo', 'contact' => 'anouk']], $response->getData()['results']);
	}//end testALookupPassesTheHouseholdAndItsOwnDomainOn()

	/**
	 * A refused lookup (no ground chosen) keeps its rule and stores nothing.
	 *
	 * @return void
	 */
	public function testARefusedLookupKeepsItsRule(): void {
		$this->household->method('readCase')->willReturn(null);
		$this->household->method('otherDomains')->willThrowException(
			new RefusedException(rule: 'ground-required', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);
		$this->session->expects(self::never())->method('set');

		$response = $this->controller()->lookUp(caseId: 'case-1');

		self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $response->getStatus());
		self::assertSame('ground-required', $response->getData()['error']);
	}//end testARefusedLookupKeepsItsRule()

	/**
	 * A lookup that breaks is logged and answered as a 500.
	 *
	 * @return void
	 */
	public function testALookupThatBreaksIsLoggedAndAnsweredAsFailed(): void {
		$this->household->method('readCase')->willThrowException(new RuntimeException('offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('HouseholdCasesController: household-lookup failed', ['exception' => 'offline']);

		$response = $this->controller()->lookUp(caseId: 'case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('household-failed', $response->getData()['error']);
	}//end testALookupThatBreaksIsLoggedAndAnsweredAsFailed()

	/**
	 * Nobody signed in is answered 401 by the gate, on both endpoints.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsUnauthenticated(): void {
		$this->household->expects(self::never())->method('readCase');

		$controller = $this->controller(signedIn: false);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->index(caseId: 'case-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->lookUp(caseId: 'case-1')->getStatus());
	}//end testNobodySignedInIsUnauthenticated()

	/**
	 * The controller over a reader who may see the household.
	 *
	 * @param string $ground   The ground the request carries.
	 * @param bool   $signedIn Whether anyone is signed in.
	 *
	 * @return HouseholdCasesController
	 */
	private function controller(string $ground = '', bool $signedIn = true): HouseholdCasesController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap([['ground', '', $ground]]);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('fatma');
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$userSession->method('getUser')->willReturn($signedIn === true ? $user : null);
		$caseAccess = $this->createMock(originalClassName: CaseAccessQuestion::class);
		$caseAccess->method('allowsRead')->willReturn(true);
		$guard = $this->createMock(originalClassName: CitizenLookupGuard::class);
		$guard->method('maySeeSensitiveFields')->willReturn(true);

		return new HouseholdCasesController(
			request: $request,
			userSession: $userSession,
			session: $this->session,
			gate: new HouseholdReaderGate(caseAccess: $caseAccess, sensitive: $guard),
			household: $this->household,
			logger: $this->logger,
		);
	}//end controller()
}//end class
