<?php

/**
 * MilestoneController Wire-Contract Tests
 *
 * Contract coverage for the three milestone endpoints (gate-25). All are
 * `@NoAdminRequired`.
 *
 * The contract pinned here:
 *
 *  - no session answers 401 on all three, before MilestoneService is entered;
 *  - `progress` is guarded per case by `CaseAccessQuestion::allowsRead()`,
 *    asked about the caseId from the URL and the session user, and refuses with
 *    403 without reading any progress;
 *  - `progress` forwards caseId and caseTypeId in that order — the route
 *    carries two uuids and transposing them still answers 200;
 *  - `mark` stamps the provenance `manual` and attributes the milestone to the
 *    SESSION user, never to a caller-supplied id;
 *  - `reverse` demands a reason and rejects a whitespace-only one (the code
 *    trims), because the reason is the audit record for undoing a milestone;
 *  - and, asserted deliberately: `mark` and `reverse` consult NO per-case guard
 *    at all, unlike their sibling `progress`. That asymmetry is the live
 *    behaviour of the code, so it is pinned rather than assumed — these two
 *    tests are tripwires that must be updated the day a guard is added, and
 *    they document the gap in the meantime.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\MilestoneController;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\MilestoneService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Wire-contract tests for MilestoneController.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseAccessRefusal::class)]
#[CoversClass(\OCA\Dossiq\Controller\MilestoneController::class)]
class MilestoneControllerContractTest extends TestCase {

	/**
	 * The IRequest mock.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The MilestoneService mock.
	 *
	 * @var MilestoneService|MockObject
	 */
	private MilestoneService $milestoneService;

	/**
	 * The IUserSession mock.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The per-case authorization guard mock.
	 *
	 * @var CaseAccessQuestion|MockObject
	 */
	private CaseAccessQuestion $caseAccessGuard;

	/**
	 * The controller under test.
	 *
	 * @var MilestoneController
	 */
	private MilestoneController $controller;

	/**
	 * The group manager mock.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * Build the controller with all collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->milestoneService = $this->createMock(MilestoneService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->caseAccessGuard = $this->createMock(CaseAccessQuestion::class);

		$this->controller = new MilestoneController(
			appName: 'dossiq',
			request: $this->request,
			milestoneService: $this->milestoneService,
			userSession: $this->userSession,
			caseAccessGuard: $this->caseAccessGuard,
			groupManager: $this->groupManager,
		);
	}//end setUp()

	/**
	 * Put a signed-in user on the session.
	 *
	 * @param string $uid The UID of the signed-in user.
	 *
	 * @return IUser|MockObject The user placed on the session.
	 */
	private function signIn(string $uid = 'alice'): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

		return $user;
	}//end signIn()

	/**
	 * Answer request parameters from the supplied map.
	 *
	 * @param array<string, mixed> $params The parameter map.
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params): mixed {
				return ($params[$key] ?? $default);
			}
		);
	}//end withParams()

	/**
	 * `progress` refuses an anonymous caller with 401 and reads nothing.
	 *
	 * @return void
	 */
	public function testProgressRefusesAnUnauthenticatedCallerWith401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->milestoneService->expects($this->never())->method('getCaseProgress');

		$response = $this->controller->progress(caseId: 'zaak-1', caseTypeId: 'type-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testProgressRefusesAnUnauthenticatedCallerWith401()

	/**
	 * `progress` is guarded per case: the read guard is asked about the caseId
	 * from the URL and the session user, and a refusal is a 403 with no read.
	 *
	 * @return void
	 */
	public function testProgressDemandsCaseReadAccessAndRefusesWith403(): void {
		$user = $this->signIn(uid: 'mallory');

		$this->caseAccessGuard->expects($this->once())
			->method('allowsRead')
			->with('zaak-1', $user)
			->willReturn(false);
		$this->milestoneService->expects($this->never())->method('getCaseProgress');

		$response = $this->controller->progress(caseId: 'zaak-1', caseTypeId: 'type-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Not authorized'], $response->getData());
	}//end testProgressDemandsCaseReadAccessAndRefusesWith403()

	/**
	 * An authorized progress read forwards caseId and caseTypeId in that order
	 * and answers 200 with the service's payload unchanged.
	 *
	 * @return void
	 */
	public function testProgressForwardsTheCaseAndCaseTypeInThatOrder(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$this->milestoneService->expects($this->once())
			->method('getCaseProgress')
			->with('zaak-1', 'type-1')
			->willReturn(['reached' => 2, 'total' => 5]);

		$response = $this->controller->progress(caseId: 'zaak-1', caseTypeId: 'type-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['reached' => 2, 'total' => 5], $response->getData());
	}//end testProgressForwardsTheCaseAndCaseTypeInThatOrder()

	/**
	 * `caseProgress` carries the SAME two refusals as its two-segment sibling.
	 *
	 * It exists because requiring the caller to supply the case type made a
	 * manifest tile send an empty path segment on its first render, before the
	 * record it reads the type from had loaded. A convenience endpoint that
	 * skipped the auth checks would be a much worse trade, so both are pinned
	 * here rather than assumed to have been copied correctly.
	 *
	 * @return void
	 */
	public function testCaseProgressRefusesAnUnauthenticatedCallerWith401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->milestoneService->expects($this->never())->method('getCaseProgressForCase');

		$response = $this->controller->caseProgress(caseId: 'zaak-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testCaseProgressRefusesAnUnauthenticatedCallerWith401()

	/**
	 * `caseProgress` is guarded per case, asked about the caseId from the URL.
	 *
	 * @return void
	 */
	public function testCaseProgressDemandsCaseReadAccessAndRefusesWith403(): void {
		$user = $this->signIn(uid: 'mallory');

		$this->caseAccessGuard->expects($this->once())
			->method('allowsRead')
			->with('zaak-1', $user)
			->willReturn(false);
		$this->milestoneService->expects($this->never())->method('getCaseProgressForCase');

		$response = $this->controller->caseProgress(caseId: 'zaak-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Not authorized'], $response->getData());
	}//end testCaseProgressDemandsCaseReadAccessAndRefusesWith403()

	/**
	 * An authorized read delegates to the type-resolving service method and
	 * answers 200 with its payload unchanged.
	 *
	 * @return void
	 */
	public function testCaseProgressDelegatesToTheTypeResolvingRead(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$this->milestoneService->expects($this->once())
			->method('getCaseProgressForCase')
			->with('zaak-1')
			->willReturn(['reached' => 1, 'total' => 4, 'percentage' => 25]);

		$response = $this->controller->caseProgress(caseId: 'zaak-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['reached' => 1, 'total' => 4, 'percentage' => 25], $response->getData());
	}//end testCaseProgressDelegatesToTheTypeResolvingRead()

	/**
	 * A failure computing progress answers 500 with the service's message.
	 *
	 * @return void
	 */
	public function testProgressReportsAServiceFailureAs500(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);
		$this->milestoneService->method('getCaseProgress')
			->willThrowException(new \RuntimeException('Milestone schema not configured'));

		$response = $this->controller->progress(caseId: 'zaak-1', caseTypeId: 'type-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Milestone schema not configured'], $response->getData());
	}//end testProgressReportsAServiceFailureAs500()

	/**
	 * `mark` refuses an anonymous caller with 401 and records nothing.
	 *
	 * @return void
	 */
	public function testMarkRefusesAnUnauthenticatedCallerWith401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->milestoneService->expects($this->never())->method('markMilestone');

		$response = $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testMarkRefusesAnUnauthenticatedCallerWith401()

	/**
	 * `mark` records the milestone against the case and stamps the provenance
	 * `manual`, attributed to the SESSION user — never to a caller-supplied id.
	 *
	 * @return void
	 */
	public function testMarkStampsManualProvenanceAndAttributesTheSessionUser(): void {
		$this->signIn(uid: 'alice');
		$this->allowChange();

		$this->milestoneService->expects($this->once())
			->method('markMilestone')
			->with('zaak-1', 'ms-1', 'alice', 'manual')
			->willReturn(['id' => 'record-1', 'source' => 'manual']);

		$response = $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'record-1', 'source' => 'manual'], $response->getData());
	}//end testMarkStampsManualProvenanceAndAttributesTheSessionUser()


	/**
	 * A rejected milestone (already reached, unknown definition) answers 400
	 * with the service's message.
	 *
	 * @return void
	 */
	public function testMarkReportsADomainRefusalAs400(): void {
		$this->signIn();
		$this->allowChange();
		$this->milestoneService->method('markMilestone')
			->willThrowException(new \RuntimeException('Milestone already reached'));

		$response = $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Milestone already reached'], $response->getData());
	}//end testMarkReportsADomainRefusalAs400()

	/**
	 * `reverse` refuses an anonymous caller with 401 and reverses nothing.
	 *
	 * @return void
	 */
	public function testReverseRefusesAnUnauthenticatedCallerWith401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testReverseRefusesAnUnauthenticatedCallerWith401()

	/**
	 * A reversal with no reason is a 400 — the reason IS the audit record for
	 * undoing a milestone.
	 *
	 * @return void
	 */
	public function testReverseRejectsAMissingReasonWith400(): void {
		$this->signIn();
		$this->allowChange();
		$this->withParams([]);
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'Reason is required for milestone reversal'],
			$response->getData()
		);
	}//end testReverseRejectsAMissingReasonWith400()

	/**
	 * A whitespace-only reason is rejected too — the check trims, so a space
	 * bar cannot buy an audit-free reversal.
	 *
	 * @return void
	 */
	public function testReverseRejectsAWhitespaceOnlyReasonWith400(): void {
		$this->signIn();
		$this->allowChange();
		$this->withParams(['reason' => "   \t\n"]);
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'Reason is required for milestone reversal'],
			$response->getData()
		);
	}//end testReverseRejectsAWhitespaceOnlyReasonWith400()

	/**
	 * A motivated reversal forwards the case, milestone, session user and the
	 * reason, and answers 200 with the service's boolean outcome.
	 *
	 * @return void
	 */
	public function testReverseForwardsTheReasonAndReportsTheOutcome(): void {
		$this->signIn(uid: 'alice');
		$this->allowChange();
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);

		$this->milestoneService->expects($this->once())
			->method('reverseMilestone')
			->with('zaak-1', 'ms-1', 'alice', 'Onterecht gemarkeerd')
			->willReturn(true);

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}//end testReverseForwardsTheReasonAndReportsTheOutcome()

	/**
	 * A service that declines the reversal answers 200 with `success: false` —
	 * the boolean is carried through rather than being coerced to true.
	 *
	 * @return void
	 */
	public function testReverseCarriesAFalseOutcomeThroughRatherThanClaimingSuccess(): void {
		$this->signIn();
		$this->allowChange();
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->milestoneService->method('reverseMilestone')->willReturn(false);

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => false], $response->getData());
	}//end testReverseCarriesAFalseOutcomeThroughRatherThanClaimingSuccess()


	/**
	 * A failure during reversal answers 400 with the service's message.
	 *
	 * @return void
	 */
	public function testReverseReportsADomainRefusalAs400(): void {
		$this->signIn();
		$this->allowChange();
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->milestoneService->method('reverseMilestone')
			->willThrowException(new \RuntimeException('Milestone was never reached'));

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Milestone was never reached'], $response->getData());
	}//end testReverseReportsADomainRefusalAs400()
	/**
	 * A case type that names a reversal group refuses a caller outside it with 403 and the spec's message.
	 *
	 * @return void
	 */
	public function testReverseRefusesACallerOutsideTheCaseTypesGroupWith403(): void {
		$this->signIn(uid: 'alice');
		$this->allowChange(reversalGroup: 'dossiq-coordinatoren');
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->groupManager->method('isInGroup')->with('alice', 'dossiq-coordinatoren')->willReturn(false);
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Alleen een coordinator kan mijlpalen terugdraaien'], $response->getData());
	}//end testReverseRefusesACallerOutsideTheCaseTypesGroupWith403()

	/**
	 * A member of the named group reverses as before.
	 *
	 * @return void
	 */
	public function testReverseLetsAMemberOfTheCaseTypesGroupThrough(): void {
		$this->signIn(uid: 'carla');
		$this->allowChange(reversalGroup: 'dossiq-coordinatoren');
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->groupManager->method('isInGroup')->with('carla', 'dossiq-coordinatoren')->willReturn(true);
		$this->milestoneService->expects($this->once())->method('reverseMilestone')->willReturn(true);

		$response = $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testReverseLetsAMemberOfTheCaseTypesGroupThrough()

	/**
	 * With no group named, anyone with write access reverses and no group is looked up.
	 *
	 * @return void
	 */
	public function testReverseWithoutAGroupSettingNeedsNoMembership(): void {
		$this->signIn(uid: 'alice');
		$this->allowChange();
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->groupManager->expects($this->never())->method('isInGroup');
		$this->milestoneService->expects($this->once())->method('reverseMilestone')->willReturn(true);

		$this->assertSame(Http::STATUS_OK, $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1')->getStatus());
	}//end testReverseWithoutAGroupSettingNeedsNoMembership()

	/**
	 * A case type that cannot be read refuses with 503 rather than letting everyone reverse.
	 *
	 * @return void
	 */
	public function testReverseRefusesWith503WhenTheCaseTypeCannotBeRead(): void {
		$this->signIn(uid: 'alice');
		$this->caseAccessGuard->method('allowsHandle')->willReturn(true);
		$this->milestoneService->method('definitionOnCase')->willReturn(true);
		$this->milestoneService->method('reversalGroupOnCase')->willReturn(null);
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1')->getStatus());
	}//end testReverseRefusesWith503WhenTheCaseTypeCannotBeRead()

	/**
	 * Let the signed-in caller change the case, and put ms-1 on its type.
	 *
	 * @param string $reversalGroup The group the case type names for reversals, empty for none.
	 *
	 * @return void
	 */
	private function allowChange(string $reversalGroup = ''): void {
		$this->caseAccessGuard->method('allowsHandle')->willReturn(true);
		$this->milestoneService->method('definitionOnCase')->willReturn(true);
		$this->milestoneService->method('reversalGroupOnCase')->willReturn($reversalGroup);
	}//end allowChange()

	/**
	 * An outsider who may not handle the case is refused with 403 JSON, and nothing is marked or reversed.
	 *
	 * @return void
	 */
	public function testAnOutsiderIsRefusedWith403(): void {
		$this->signIn(uid: 'someone-not-on-this-case');
		$this->withParams(['reason' => 'Onterecht gemarkeerd']);
		$this->caseAccessGuard->method('allowsHandle')->willReturn(false);
		$this->milestoneService->expects($this->never())->method('markMilestone');
		$this->milestoneService->expects($this->never())->method('reverseMilestone');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->reverse(caseId: 'zaak-1', milestoneId: 'ms-1')->getStatus());
	}//end testAnOutsiderIsRefusedWith403()

	/**
	 * An unknown case, or a definition that is not on the case's type, answers 404 and stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseOrADefinitionOffTheTypeIsA404(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsHandle')->willReturn(true);
		$this->milestoneService->method('definitionOnCase')->willReturnMap([
			['made-up', 'ms-1', null],
			['zaak-1', 'ms-other', false],
		]);
		$this->milestoneService->expects($this->never())->method('markMilestone');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->mark(caseId: 'made-up', milestoneId: 'ms-1')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-other')->getStatus());
	}//end testAnUnknownCaseOrADefinitionOffTheTypeIsA404()

	/**
	 * A failure computing case progress answers 500 with the service's message.
	 *
	 * @return void
	 */
	public function testCaseProgressReportsAServiceFailureAs500(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);
		$this->milestoneService->method('getCaseProgressForCase')
			->willThrowException(new \RuntimeException('Case type not found'));

		$response = $this->controller->caseProgress(caseId: 'zaak-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Case type not found'], $response->getData());
	}//end testCaseProgressReportsAServiceFailureAs500()

	/**
	 * A failing definition lookup answers 503 and changes nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableDefinitionAnswers503(): void {
		$this->signIn();
		$this->caseAccessGuard->method('allowsHandle')->willReturn(true);
		$this->milestoneService->method('definitionOnCase')
			->willThrowException(new \RuntimeException('store down'));
		$this->milestoneService->expects($this->never())->method('markMilestone');

		$response = $this->controller->mark(caseId: 'zaak-1', milestoneId: 'ms-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'The milestones could not be read.'], $response->getData());
	}//end testAnUnreadableDefinitionAnswers503()
}//end class
