<?php

/**
 * The intake surface: the declaration a form reads, and the three acts.
 *
 * The declaration endpoint is the one the create form and the assignee picker
 * both draw themselves from, so what matters is that it answers the SAME
 * declaration the write is enforced against, key for key. A surface that
 * answered a tidied-up shape would give the picker one narrowing and the write
 * another, and the picker would offer a team the save turns down.
 *
 * The three acts are driven for their guards as much as for their work. The
 * declaration read needs a session and nothing more, because a case type is
 * configuration every handler already reads. Refusing a case is a mutation of
 * that case and goes through {@see \OCA\Dossiq\Service\Access\CaseAccessQuestion}.
 * Sleeping an item touches the triage queue, which holds the original of
 * everything the mailbox received, and is gated on the intake role.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/intake-triage-and-refusal/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\IntakeTriageController;
use OCA\Dossiq\Controller\Support\CaseHandlerGate;
use OCA\Dossiq\Controller\Support\CaseIntakeActs;
use OCA\Dossiq\Controller\Support\IntakeDeclarationView;
use OCA\Dossiq\Controller\Support\IntakeFormDeclarations;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Controller\Support\IntakeRoutingDeclarations;
use OCA\Dossiq\Controller\Support\TriageItemActs;
use OCA\Dossiq\Controller\Support\TriageQueueView;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Email\IntakePolicy;
use OCA\Dossiq\Service\Intake\AdmissibilityJudgement;
use OCA\Dossiq\Service\Intake\AssigneeNarrowing;
use OCA\Dossiq\Service\Intake\CaseMatchSuggestion;
use OCA\Dossiq\Service\Intake\CaseClassification;
use OCA\Dossiq\Service\Intake\ClassificationSchemes;
use OCA\Dossiq\Service\Intake\DuplicatePolicy;
use OCA\Dossiq\Service\Intake\IntakeFanOut;
use OCA\Dossiq\Service\Intake\IntakeRequirements;
use OCA\Dossiq\Service\Intake\TriageChannel;
use OCA\Dossiq\Service\Intake\TriageSleep;
use OCA\Dossiq\Service\Routing\RefusalOutcome;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Covers the declaration read, the refusal, the queue, the sleep and the fan-out.
 *
 * @covers \OCA\Dossiq\Controller\IntakeTriageController
 *
 * @uses \OCA\Dossiq\Service\Intake\AssigneeNarrowing
 * @uses \OCA\Dossiq\Service\Intake\CaseClassification
 * @uses \OCA\Dossiq\Service\Intake\ClassificationSchemes
 * @uses \OCA\Dossiq\Service\Intake\IntakeRequirements
 * @uses \OCA\Dossiq\Exception\RefusedException
 * @uses \OCA\Dossiq\Service\Intake\DuplicatePolicy
 * @uses \OCA\Dossiq\Service\Intake\TriageChannel
 * @uses \OCA\Dossiq\Controller\Support\IntakeRoleGate
 * @uses \OCA\Dossiq\Controller\Support\CaseHandlerGate
 * @uses \OCA\Dossiq\Controller\Support\IntakeDeclarationView
 * @uses \OCA\Dossiq\Controller\Support\CaseIntakeActs
 * @uses \OCA\Dossiq\Controller\Support\IntakeFormDeclarations
 * @uses \OCA\Dossiq\Controller\Support\IntakeRoutingDeclarations
 * @uses \OCA\Dossiq\Controller\Support\TriageItemActs
 * @uses \OCA\Dossiq\Controller\Support\TriageQueueView
 * @uses \OCA\Dossiq\Service\CaseDocuments\DeclaredClassificationLevels
 * @uses \OCA\Dossiq\Service\Intake\MessagePreview
 * @uses \OCA\Dossiq\Service\Support\SessionUid
 */
final class IntakeTriageControllerTest extends TestCase {

	/**
	 * What the case type declares.
	 *
	 * @var array<string, mixed>
	 */
	private array $caseType = [];

	/**
	 * Whether the caller holds the intake role.
	 *
	 * @var boolean
	 */
	private bool $hasIntakeRole = true;

	/**
	 * Whether the caller may mutate the case.
	 *
	 * @var boolean
	 */
	private bool $mayMutate = true;

	/**
	 * The refusal outcome.
	 *
	 * @var RefusalOutcome&MockObject
	 */
	private RefusalOutcome $refusal;

	/**
	 * The triage sleep.
	 *
	 * @var TriageSleep&MockObject
	 */
	private TriageSleep $sleep;

	/**
	 * The fan-out.
	 *
	 * @var IntakeFanOut&MockObject
	 */
	private IntakeFanOut $fanOut;

	/**
	 * The intake log.
	 *
	 * @var IntakeLog&MockObject
	 */
	private IntakeLog $log;

	/**
	 * The admissibility judgement.
	 *
	 * @var AdmissibilityJudgement&MockObject
	 */
	private AdmissibilityJudgement $admissibility;

	/**
	 * @var CaseMatchSuggestion&\PHPUnit\Framework\MockObject\MockObject
	 */
	private CaseMatchSuggestion $suggestions;

	/**
	 * Build collaborators for a caller who holds the intake role.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->hasIntakeRole = true;
		$this->mayMutate = true;
		$this->caseType = [
			'title' => 'Handhavingsverzoek',
			'intakeRequirements' => [
				'requiredBeforeCreation' => ['communicationChannel', 'confidentiality'],
				'requiredBeforeComplete' => ['requesterAddress'],
			],
			'assigneeNarrowing' => ['allowedGroups' => ['handhaving', 'juridische-zaken']],
			'refusalDestination' => ['department' => 'Juridische Zaken', 'role' => 'intake'],
		];

		$this->refusal = $this->createMock(RefusalOutcome::class);
		$this->sleep = $this->createMock(TriageSleep::class);
		$this->fanOut = $this->createMock(IntakeFanOut::class);
		$this->log = $this->createMock(IntakeLog::class);
		$this->admissibility = $this->createMock(AdmissibilityJudgement::class);
		$this->suggestions = $this->createMock(CaseMatchSuggestion::class);
		$this->suggestions->method('annotate')->willReturnCallback(
			static fn (array $items): array => array_map(static fn (array $item): array => $item + ['suggestion' => null], $items)
		);
		$this->suggestions->method('narrow')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The controller, wired over the declarations and the mocked acts.
	 *
	 * @param boolean $signedIn Whether there is a session.
	 *
	 * @return IntakeTriageController The controller under test.
	 */
	private function controller(bool $signedIn = true): IntakeTriageController {
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturnCallback(fn (): array => $this->caseType);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$policy = $this->createMock(IntakePolicy::class);
		$policy->method('mayRunIntake')->willReturnCallback(fn (): bool => $this->hasIntakeRole);

		$guard = $this->createMock(CaseAccessQuestion::class);
		$guard->method('assertAllowsHandle')->willReturnCallback(
			function (): void {
				if ($this->mayMutate === false) {
					throw new OCSForbiddenException('nope');
				}
			}
		);

		$session = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jdevries');
		$session->method('getUser')->willReturn(($signedIn === true) ? $user : null);

		// The declarations are the REAL readers, never doubles. The whole claim
		// of the requirements endpoint is that the picker is told what the write
		// enforces, and a double would let the two drift apart while this test
		// stayed green.
		$schemes = new ClassificationSchemes(appConfig: $appConfig);

		return new IntakeTriageController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			roleGate: new IntakeRoleGate(userSession: $session, policy: $policy),
			handlerGate: new CaseHandlerGate(userSession: $session, caseAccessGuard: $guard),
			declarations: new IntakeDeclarationView(
				caseTypeResolver: $resolver,
				form: new IntakeFormDeclarations(
					requirements: new IntakeRequirements(),
					classification: new CaseClassification(schemes: $schemes),
					schemes: $schemes,
				),
				routing: new IntakeRoutingDeclarations(
					narrowing: new AssigneeNarrowing(),
					duplicates: new DuplicatePolicy(
						container: $this->createMock(originalClassName: ContainerInterface::class),
						groupManager: $this->createMock(originalClassName: IGroupManager::class),
						logger: new NullLogger()
					),
					refusal: $this->refusal,
				),
			),
			queueView: new TriageQueueView(
				log: $this->log,
				sleep: $this->sleep,
				suggestions: $this->suggestions,
				channels: new TriageChannel(),
			),
			caseActs: new CaseIntakeActs(refusal: $this->refusal, admissibility: $this->admissibility, logger: new NullLogger()),
			itemActs: new TriageItemActs(sleep: $this->sleep, fanOut: $this->fanOut, logger: new NullLogger()),
		);
	}//end controller()

	/**
	 * The declaration endpoint answers what the write enforces.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/semantic-case-intake/spec.md#requirement-a-case-type-declares-what-must-be-answered-before-a-case-exists-req-triage-01
	 */
	public function testTheRequirementsEndpointAnswersTheDeclaration(): void {
		$response = $this->controller()->requirements(caseTypeId: 'ct-1');
		$body = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['communicationChannel', 'confidentiality'],
			actual: $body['intakeRequirements']['requiredBeforeCreation']
		);
		$this->assertSame(
			expected: ['requesterAddress'],
			actual: $body['intakeRequirements']['requiredBeforeComplete']
		);
	}//end testTheRequirementsEndpointAnswersTheDeclaration()

	/**
	 * The declaration carries the narrowing a picker draws itself from.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-case-type-narrows-who-may-be-assigned-at-creation-req-triage-03
	 */
	public function testTheRequirementsEndpointCarriesTheNarrowing(): void {
		$body = $this->controller()->requirements(caseTypeId: 'ct-1')->getData();

		$this->assertSame(
			expected: ['handhaving', 'juridische-zaken'],
			actual: $body['assigneeNarrowing']['allowedGroups']
		);
		$this->assertFalse(condition: $body['narrowsNothing']);
	}//end testTheRequirementsEndpointCarriesTheNarrowing()

	/**
	 * The declaration says whether the classification scheme resolves.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/semantic-case-intake/spec.md#requirement-a-classification-that-is-an-access-rule-is-required-before-the-case-exists-req-triage-02
	 */
	public function testTheRequirementsEndpointReportsAnUnresolvableScheme(): void {
		$this->caseType['caseClassification'] = [
			'scheme' => 'tmlo-2019',
			'classificationIsAccessRule' => true,
		];

		$body = $this->controller()->requirements(caseTypeId: 'ct-1')->getData();

		$this->assertFalse(condition: $body['schemeResolves']);
		$this->assertSame(expected: [], actual: $body['classificationValues']);
	}//end testTheRequirementsEndpointReportsAnUnresolvableScheme()

	/**
	 * A case type nothing can resolve answers 404, not an empty declaration.
	 *
	 * An empty declaration would tell the form that nothing is asked, which is
	 * the same answer a genuinely undeclared case type gives.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/semantic-case-intake/spec.md
	 */
	public function testAnUnknownCaseTypeAnswersNotFound(): void {
		$this->caseType = [];

		$response = $this->controller()->requirements(caseTypeId: 'ct-gone');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testAnUnknownCaseTypeAnswersNotFound()

	/**
	 * The declaration read needs a session.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/semantic-case-intake/spec.md
	 */
	public function testTheDeclarationReadNeedsASession(): void {
		$response = $this->controller(signedIn: false)->requirements(caseTypeId: 'ct-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testTheDeclarationReadNeedsASession()

	/**
	 * Refusing a case answers the record the outcome produced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-refused-intake-goes-to-a-named-department-and-role-req-triage-04
	 */
	public function testRefusingACaseAnswersTheRecord(): void {
		$this->refusal->method('refuse')->willReturn(
			[
				'refused' => true,
				'department' => 'Juridische Zaken',
				'role' => 'intake',
				'reason' => 'Niet voor ons.',
				'refusedBy' => 'jdevries',
			]
		);

		$response = $this->controller()->refuse(caseId: 'case-1', reason: 'Niet voor ons.');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'Juridische Zaken', actual: $response->getData()['department']);
	}//end testRefusingACaseAnswersTheRecord()

	/**
	 * A refusal the outcome refused comes back as the rule, not as a 500.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-refused-intake-goes-to-a-named-department-and-role-req-triage-04
	 */
	public function testARefusedRefusalCarriesItsRuleAndSentence(): void {
		$this->refusal->method('refuse')->willThrowException(
			new RefusedException(
				rule: RefusalOutcome::RULE_NO_DESTINATION,
				sentence: 'This case type does not say where a refused case goes.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$response = $this->controller()->refuse(caseId: 'case-1', reason: 'Niet voor ons.');

		$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $response->getStatus());
		$this->assertSame(expected: RefusalOutcome::RULE_NO_DESTINATION, actual: $response->getData()['error']);
		$this->assertStringContainsString(
			'where a refused case goes',
			$response->getData()['message']
		);
	}//end testARefusedRefusalCarriesItsRuleAndSentence()

	/**
	 * A caller who may not mutate the case may not refuse it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-refused-intake-goes-to-a-named-department-and-role-req-triage-04
	 */
	public function testACallerWithoutCaseAccessCannotRefuse(): void {
		$this->mayMutate = false;
		$this->refusal->expects($this->never())->method('refuse');

		$response = $this->controller()->refuse(caseId: 'case-1', reason: 'Niet voor ons.');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testACallerWithoutCaseAccessCannotRefuse()

	/**
	 * The triage queue answers the items a handler should see.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-triage-item-sleeps-until-a-date-and-comes-back-req-triage-05
	 */
	public function testTheQueueLeavesOutTheSleepingItems(): void {
		// One item per sleepable outcome, so the count is the queue's and not an
		// artefact of the same rows being answered twice.
		$this->log->method('search')->willReturnCallback(
			static function (array $filters = []): array {
				return [['id' => 'e-' . ($filters['outcome'] ?? '?')]];
			}
		);
		$this->sleep->method('awake')->willReturn([['id' => 'e-quarantined']]);

		$body = $this->controller()->queue()->getData();

		$this->assertSame(
			expected: [['id' => 'e-quarantined', 'senderName' => '', 'preview' => '', 'attachments' => [], 'suggestion' => null, 'channel' => 'email']],
			actual: $body['results']
		);
		$this->assertSame(expected: 1, actual: $body['sleeping']);
		$this->assertSame(expected: 1, actual: $body['total']);
	}//end testTheQueueLeavesOutTheSleepingItems()

	/**
	 * The queue narrows to one channel and counts every channel of the lens.
	 *
	 * The facet is counted before the channel narrows, so the menu still offers
	 * the other channels while one is chosen.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	public function testTheQueueNarrowsToAChannelAndCountsEveryChannel(): void {
		$this->log->method('search')->willReturnCallback(
			static function (array $filters = []): array {
				if (($filters['outcome'] ?? '') !== 'inbox') {
					return [];
				}

				return [
					['id' => 'm1', 'mailMessageId' => '<m1@x>'],
					['id' => 'p1', 'channel' => 'portal'],
					['id' => 'm2', 'mailMessageId' => '<m2@x>'],
				];
			}
		);
		$this->sleep->method('awake')->willReturnArgument(0);

		$body = $this->controller()->queue(channel: 'portal')->getData();

		$this->assertSame(expected: ['p1'], actual: array_column($body['results'], 'id'));
		$this->assertSame(expected: 1, actual: $body['total']);
		$this->assertSame(
			expected: [['value' => 'email', 'count' => 2], ['value' => 'portal', 'count' => 1]],
			actual: $body['channels']
		);
	}//end testTheQueueNarrowsToAChannelAndCountsEveryChannel()

	/**
	 * Every channel, the default lens, keeps the whole queue.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	public function testAllChannelsKeepsTheWholeQueue(): void {
		$this->log->method('search')->willReturnCallback(
			static fn (array $filters = []): array => (($filters['outcome'] ?? '') === 'inbox') ? [['id' => 'm1'], ['id' => 'p1', 'channel' => 'portal']] : []
		);
		$this->sleep->method('awake')->willReturnArgument(0);

		$body = $this->controller()->queue(channel: 'all')->getData();

		$this->assertSame(expected: ['m1', 'p1'], actual: array_column($body['results'], 'id'));
	}//end testAllChannelsKeepsTheWholeQueue()

	/**
	 * Sleeping an item answers the record the sleep produced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-triage-item-sleeps-until-a-date-and-comes-back-req-triage-05
	 */
	public function testSleepingAnItemAnswersTheRecord(): void {
		$this->sleep->method('sleep')->willReturn(
			[
				'sleepUntil' => '2027-03-01',
				'sleepReason' => 'Wachten op het bestemmingsplan.',
				'sleptBy' => 'jdevries',
				'sleptAt' => '2026-09-15T06:00:00+00:00',
			]
		);

		$response = $this->controller()->sleepItem(
			entryId: 'e-1',
			until: '2027-03-01',
			reason: 'Wachten op het bestemmingsplan.'
		);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '2027-03-01', actual: $response->getData()['sleepUntil']);
	}//end testSleepingAnItemAnswersTheRecord()

	/**
	 * A sleep the service refused comes back as the rule it named.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-a-triage-item-sleeps-until-a-date-and-comes-back-req-triage-05
	 */
	public function testASleepOnAnAcceptedCaseCarriesItsRule(): void {
		$this->sleep->method('sleep')->willThrowException(
			new RefusedException(
				rule: TriageSleep::RULE_ALREADY_A_CASE,
				sentence: 'Suspend the term on the case instead.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$response = $this->controller()->sleepItem(
			entryId: 'e-1',
			until: '2027-03-01',
			reason: 'Wachten.'
		);

		$this->assertSame(expected: TriageSleep::RULE_ALREADY_A_CASE, actual: $response->getData()['error']);
	}//end testASleepOnAnAcceptedCaseCarriesItsRule()

	/**
	 * The triage acts are gated on the intake role, not on being logged in.
	 *
	 * The log holds the original of every message the mailbox received, which
	 * is personal data about people who never agreed to the whole instance
	 * reading it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md
	 */
	public function testTheTriageActsAreGatedOnTheIntakeRole(): void {
		$this->hasIntakeRole = false;
		$this->sleep->expects($this->never())->method('sleep');
		$this->fanOut->expects($this->never())->method('submit');

		$controller = $this->controller();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->queue()->getStatus());
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $controller->sleepItem(entryId: 'e-1', until: '2027-03-01', reason: 'x')->getStatus()
		);
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $controller->fanOut(caseTypeId: 'ct-1')->getStatus()
		);
	}//end testTheTriageActsAreGatedOnTheIntakeRole()

	/**
	 * The fan-out answers what was created and what was not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/intake-triage-and-refusal/specs/kcc-routing/spec.md#requirement-one-submission-opens-several-cases-tracked-together-req-triage-06
	 */
	public function testTheFanOutReportsTheFailedDestinationBesideTheCreated(): void {
		$this->fanOut->method('submit')->willReturn(
			[
				'created' => [['id' => 'case-1', 'department' => 'handhaving']],
				'failed' => [['destination' => 'Onderhoud', 'reason' => 'The case type has been retired.']],
			]
		);

		$body = $this->controller()->fanOut(
			caseTypeId: 'ct-melding',
			submission: ['title' => 'Kapotte lantaarnpaal'],
			submissionId: 'sub-1'
		)->getData();

		$this->assertCount(expectedCount: 1, haystack: $body['created']);
		$this->assertSame(expected: 'Onderhoud', actual: $body['failed'][0]['destination']);
		$this->assertArrayNotHasKey(key: 'relationHasNoInverse', array: $body);
	}//end testTheFanOutReportsTheFailedDestinationBesideTheCreated()
	/**
	 * An anonymous caller cannot judge admissibility.
	 *
	 * Contract coverage for `intakeTriage#judgeAdmissibility` (gate-25). The
	 * unauthenticated arm is 401 and the unauthorised arm is 403, and the two
	 * are different answers on purpose: a client that has no session should
	 * log in, a client that has one should not retry.
	 *
	 * @return void
	 */
	public function testJudgeAdmissibilityRefusesAnAnonymousCallerWith401(): void {
		$response = $this->controller(signedIn: false)
			->judgeAdmissibility(caseId: 'case-1', verdict: 'ontvankelijk', reason: 'compleet');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testJudgeAdmissibilityRefusesAnAnonymousCallerWith401()

	/**
	 * A caller who may not write the case is refused before the service is asked.
	 *
	 * @return void
	 */
	public function testJudgeAdmissibilityRefusesACallerWhoMayNotWriteTheCase(): void {
		$this->mayMutate = false;
		$this->admissibility->expects(self::never())->method('judge');

		$response = $this->controller()
			->judgeAdmissibility(caseId: 'case-1', verdict: 'ontvankelijk', reason: 'compleet');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('not-authorized', $response->getData()['error']);
	}//end testJudgeAdmissibilityRefusesACallerWhoMayNotWriteTheCase()

	/**
	 * A verdict is recorded against the SESSION user, not a parameter.
	 *
	 * @return void
	 */
	public function testJudgeAdmissibilityRecordsTheVerdictAgainstTheSessionUser(): void {
		$seen = [];
		$this->admissibility->method('judge')->willReturnCallback(
			static function (string $caseId, string $verdict, string $reason, string $judgedBy) use (&$seen): array {
				$seen = compact('caseId', 'verdict', 'reason', 'judgedBy');
				return ($seen + ['recordedAt' => '2026-09-19T10:00:00+02:00']);
			}
		);

		$response = $this->controller()->judgeAdmissibility(
			caseId: 'case-1',
			verdict: 'niet-ontvankelijk',
			reason: 'De aanvraag is te laat ingediend.',
		);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('niet-ontvankelijk', $seen['verdict']);
		self::assertSame('De aanvraag is te laat ingediend.', $seen['reason']);
		// WHO JUDGED comes from the session. A verdict anybody can attribute to
		// anybody is not a verdict.
		self::assertSame('jdevries', $seen['judgedBy']);
	}//end testJudgeAdmissibilityRecordsTheVerdictAgainstTheSessionUser()

	/**
	 * A refused verdict keeps the refusal's own status and rule.
	 *
	 * @return void
	 */
	public function testJudgeAdmissibilityRelaysTheRefusalsOwnStatus(): void {
		$this->admissibility->method('judge')->willThrowException(
			new RefusedException(
				rule: 'admissibility-verdict-unknown',
				sentence: 'Say whether the aanvraag is ontvankelijk or niet-ontvankelijk.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			)
		);

		$response = $this->controller()->judgeAdmissibility(caseId: 'case-1', verdict: 'misschien');

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame('admissibility-verdict-unknown', $response->getData()['error']);
	}//end testJudgeAdmissibilityRelaysTheRefusalsOwnStatus()
}//end class
