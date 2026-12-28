<?php

/**
 * Extending a Woo term tells the requester, with the reason and the new end date.
 *
 * Driven through AssessedCaseController::extendDeadline(), which tells the
 * requester once the extension stands, over the real CaseTypeTerm and term engine (DeadlineExtensionService over
 * CaseDeadlineMirror and the seeded Woo definition), the real
 * ExtensionNotice, TermNotificationService and RequesterNoticeSender, and
 * the real e-mail transport. Only the register is a fake.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-an-extension-reaches-the-requester-with-its-reason-req-wrn-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Service\Term\TermNoticeSources;
use OCA\Dossiq\Controller\AssessedCaseController;
use OCA\Dossiq\Controller\Support\TermExtensionActs;
use OCA\Dossiq\Controller\Support\RedactionAssistActs;
use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Controller\Support\DecisionAssembly;
use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Controller\Support\AssessmentActs;
use OCA\Dossiq\Tests\Support\DeclaredCaseAccess;
use OCA\Dossiq\Service\Cases\HandlerActsAsSystem;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\ExtensionNotice;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\Redaction\AnonymisationAssist;
use OCA\Dossiq\Service\Term\CaseTypeTerm;
use OCA\Dossiq\Service\DecisionDocument\AssessedDecision;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\Publication\OutcomePublisher;
use OCA\Dossiq\Service\WorkingDayCalculator;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Support\MakesRealTermNoticeSender;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Dossiq\Controller\AssessedCaseController::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\CaseTypeTerm::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\ExtensionNotice::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermNoticeSources::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AssessmentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseChangeGate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DecisionAssembly::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\PublicationActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\RedactionAssistActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\TermExtensionActs::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LetterDays::class)]
#[UsesClass(\OCA\Dossiq\Tests\Support\DeclaredCaseAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\RequesterNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\CaseNoticeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\PortalInboxChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\TermNotificationService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundCaseMail::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundMailPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailTransportPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\SenderIdentity::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeAccount::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseMailOptOut::class)]
#[UsesClass(\OCA\Dossiq\Service\OptOutGate::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseFieldWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\TermService::class)]
#[UsesClass(\OCA\Dossiq\Service\DeadlineExtensionService::class)]
#[UsesClass(\OCA\Dossiq\Service\TermTimerService::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkingDayCalculator::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermEndRoll::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Exception\NoticeNotSentException::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\ThresholdShares::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermEndAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\ExtensionRun::class)]
#[UsesClass(\OCA\Dossiq\Service\ExtensionLimits::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\EmailNoticeChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\EngineTimerCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermStarts::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermTimerConfigs::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
class AssessedCaseControllerExtensionNoticeTest extends TestCase {
	use MakesCaseDateNormaliser;
	use MakesRealTermNoticeSender;

	/**
	 * The register.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $store;

	/**
	 * Seed the Woo definition and a running term on case-woo.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new FakeTermijnStore();
		$this->mailed = [];

		$seed = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/termijnbewaking_seed_data.json'), true);
		foreach ($seed['termijnDefinities'] as $definition) {
			if ($definition['caseType'] === 'woo-verzoek') {
				$this->store->seed('deadlineDefinition', $definition);
			}
		}

		$this->store->seed('deadlineInstance', [
			'id' => 'ti-woo',
			'case' => 'case-woo',
			'kind' => 'statutory',
			'deadlineDefinition' => 'td-woo-verzoek',
			'startDate' => '2026-10-05T09:00:00+02:00',
			'endDateCalculated' => '2026-11-02',
			'endDateCurrent' => '2026-11-02',
			'status' => 'lopend',
			'countExtensions' => 0,
		]);
	}//end setUp()

	/**
	 * The controller over the real chain.
	 *
	 * @param string $reason The reason the handler gives.
	 *
	 * @return AssessedCaseController The controller.
	 */
	private function controller(string $reason, bool $engineTells = false): AssessedCaseController {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				'portaal_bericht_schema' => 'portaalBericht',
				'termijn_definitie_schema' => 'deadlineDefinition',
				'termijn_instance_schema' => 'deadlineInstance',
				'termijn_gebeurtenis_schema' => 'termijnGebeurtenis',
				default => '',
			}
		);

		$logger = new NullLogger();
		$timer = new TermTimerService(settingsService: $settings, logger: $logger, dates: $this->caseDates(), fallbackCalendar: new WorkingDayCalculator());
		$mirror = new CaseDeadlineMirror(settingsService: $settings, store: new TermInstanceStore(settingsService: $settings, logger: $logger), logger: $logger);
		$terms = new TermService(settingsService: $settings, logger: $logger, timerService: $timer, mirror: $mirror);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'portaliq');

		$email = $this->realTermNoticeSender();
		$notifications = new TermNotificationService(
			notices: new TermNoticeSources(
				termService: $terms,
				sender: $email,
			),
			logger: $logger,
			requester: new RequesterNoticeSender(email: $email, settings: $settings, appManager: $apps, writer: new CaseFieldWriter()),
		);

		$notice = new ExtensionNotice(settings: $settings, notifications: $notifications, logger: $logger);
		// As DI wires it since decision 166: the term engine tells the
		// requester of every statutory extension, the Woo route included.
		$engineNotice = null;
		if ($engineTells === true) {
			$engineNotice = $notice;
		}

		$deadlines = new CaseTypeTerm(
			logger: $logger,
			dates: $this->caseDates(),
			definitions: new TermDefinitions(settingsService: $settings, logger: $logger, timer: $timer),
			extensions: new DeadlineExtensionService(termService: $terms, dates: $this->caseDates(), timerService: $timer, mirror: $mirror, notice: $engineNotice),
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('j.dejong');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['reason', '', $reason]]);

		return $this->wire(
			c: [
				'appName' => 'dossiq',
				'request' => $request,
				'assessmentService' => $this->createMock(originalClassName: DocumentAssessments::class),
				'deadlineService' => $deadlines,
				'decisionService' => $this->createMock(originalClassName: AssessedDecision::class),
				'publicationService' => $this->createMock(originalClassName: OutcomePublisher::class),
				'anonymisationAssist' => $this->createMock(originalClassName: AnonymisationAssist::class),
				'userSession' => $session,
				'caseAccessGuard' => new DeclaredCaseAccess(settingsService: $settings, groupManager: $groups),
				'logger' => $logger,
				'l10n' => $this->createMock(originalClassName: IL10N::class),
				'handlerActs' => $this->createMock(originalClassName: HandlerActsAsSystem::class),
				'extensionNotice' => $notice,
			]
		);
	}//end controller()

	/**
	 * REQ-WRN-005 "The requester is told about the extension": a portal message
	 * carries the reason and the new end date, and the case stores it as sent.
	 *
	 * @return void
	 */
	public function testExtendingTellsTheRequesterWithTheReason(): void {
		$this->store->seed('case', ['id' => 'case-woo', 'identifier' => 'WOO-2026-7', 'portalSubject' => 'ps-abc', 'deadline' => '2026-11-02']);

		$response = $this->controller(reason: 'Veel documenten van derden, zienswijzen nodig')->extendDeadline('case-woo');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame('2026-11-16', $data['deadline']);
		self::assertSame('sent', $data['noticeStatus']);
		self::assertSame('portal-inbox', $data['noticeChannel']);

		$messages = $this->store->findObjects('dossiq', 'portaalBericht');
		self::assertCount(1, $messages);
		self::assertSame('ps-abc', $messages[0]['recipientRef']);
		self::assertStringContainsString('Veel documenten van derden, zienswijzen nodig', $messages[0]['content']);
		self::assertStringContainsString('16 november 2026', $messages[0]['content']);

		$records = $this->store->get('case', 'case-woo')['outboundCommunications'];
		self::assertSame('extension', $records[0]['moment']);
		self::assertSame('sent', $records[0]['status']);
	}//end testExtendingTellsTheRequesterWithTheReason()

	/**
	 * Decision 166: the term engine tells the requester of every statutory
	 * extension, so the Woo route passes that answer on and does not tell the
	 * requester a second time. The portal channel has no dedupe of its own, so
	 * two calls would be two messages.
	 *
	 * @return void
	 */
	public function testTheWooRouteDoesNotTellTheRequesterTwice(): void {
		$this->store->seed('case', ['id' => 'case-woo', 'identifier' => 'WOO-2026-7', 'portalSubject' => 'ps-abc', 'deadline' => '2026-11-02']);

		$response = $this->controller(reason: 'Veel documenten van derden', engineTells: true)->extendDeadline('case-woo');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('sent', $response->getData()['noticeStatus']);
		self::assertSame('portal-inbox', $response->getData()['noticeChannel']);
		self::assertCount(1, $this->store->findObjects('dossiq', 'portaalBericht'), 'one extension, one message');
		self::assertCount(1, $this->store->get('case', 'case-woo')['outboundCommunications']);
	}//end testTheWooRouteDoesNotTellTheRequesterTwice()

	/**
	 * REQ-WRN-005 "The extension notice could not go out": the term is extended,
	 * the case stores the notice as not sent with no-channel, and the answer says so.
	 *
	 * @return void
	 */
	public function testAnUnsentExtensionNoticeIsReportedButTheExtensionStands(): void {
		$this->store->seed('case', ['id' => 'case-woo', 'identifier' => 'WOO-2026-7', 'deadline' => '2026-11-02']);

		$response = $this->controller(reason: 'Zienswijzen van derden')->extendDeadline('case-woo');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame('2026-11-16', $data['deadline']);
		self::assertSame('2026-11-16', $this->store->get('deadlineInstance', 'ti-woo')['endDateCurrent'], 'the extension stands');
		self::assertSame('not-sent', $data['noticeStatus']);
		self::assertSame('no-channel', $data['noticeReasonCode']);
		self::assertNotSame('', $data['noticeReason']);

		$records = $this->store->get('case', 'case-woo')['outboundCommunications'];
		self::assertSame('not-sent', $records[0]['status']);
		self::assertSame('no-channel', $records[0]['reasonCode']);
		self::assertSame([], $this->mailed);
	}//end testAnUnsentExtensionNoticeIsReportedButTheExtensionStands()

	/**
	 * The controller over the old collaborators, its helpers built from them.
	 *
	 * @param array<string, mixed> $c The collaborators by their former constructor names.
	 *
	 * @return AssessedCaseController
	 */
	private function wire(array $c): AssessedCaseController {
		return new AssessedCaseController(
			appName: $c['appName'],
			request: $c['request'],
			userSession: $c['userSession'],
			changeGate: new CaseChangeGate(caseAccessGuard: $c['caseAccessGuard']),
			assessments: new AssessmentActs(assessmentService: $c['assessmentService']),
			termExtension: new TermExtensionActs(deadlineService: $c['deadlineService'], extensionNotice: ($c['extensionNotice'] ?? null)),
			decisions: new DecisionAssembly(
				decisionService: $c['decisionService'],
				l10n: $c['l10n'],
				logger: $c['logger'],
				letters: ($c['letters'] ?? null)
			),
			publications: new PublicationActs(
				handlerActs: $c['handlerActs'],
				publicationService: $c['publicationService'],
				l10n: $c['l10n']
			),
			redactions: new RedactionAssistActs(anonymisationAssist: $c['anonymisationAssist'], logger: $c['logger']),
		);
	}//end wire()
}//end class
