<?php

/**
 * AcknowledgementDispatchJob writes as the background service account.
 *
 * Cron has no user, so OpenRegister refused the case write as Anonymous: the
 * mail went out and the duty never read met. These tests drive the REAL job
 * and the REAL AcknowledgementService, CaseFieldWriter and TermService into
 * a register that refuses a write from nobody and records who wrote.
 *
 * Mocked, because none of them writes to OpenRegister: the case type lookups
 * (reads), the mail sender, the timeline seam and the job list.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\Service\AcknowledgementDelivery;
use OCA\Dossiq\Service\Notification\AcknowledgementCaseRecord;
use OCA\Dossiq\Service\Notification\AcknowledgementTimelineLines;
use OCA\Dossiq\Service\AcknowledgementTerms;
use OCA\Dossiq\Service\AcknowledgementDeclaration;
use OCA\Dossiq\Service\Term\TermNoticeSources;
use OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob;
use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Service\AcknowledgementService;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Email\CaseContactDirectory;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermNoticeSender;
use OCA\Dossiq\Service\TermNotificationService;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Tests\Support\AnonymousRefusingRegister;
use OCA\Dossiq\Tests\Support\MakesBackgroundServiceAccount;
use OCA\Dossiq\Tests\Support\MakesRealTermNoticeSender;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The acknowledgement is recorded as the configured account, or the job waits.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob::class)]
#[CoversClass(\OCA\Dossiq\Service\AcknowledgementDeclaration::class)]
#[CoversClass(\OCA\Dossiq\Service\AcknowledgementTerms::class)]
#[CoversClass(\OCA\Dossiq\Service\AcknowledgementDelivery::class)]
#[CoversClass(\OCA\Dossiq\Service\Notification\AcknowledgementCaseRecord::class)]
#[CoversClass(\OCA\Dossiq\Service\Notification\AcknowledgementTimelineLines::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermNoticeSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LetterDays::class)]
#[UsesClass(\OCA\Dossiq\Service\AcknowledgementService::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\AcknowledgementOnCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\AcknowledgementRefusals::class)]
#[UsesClass(\OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseFieldWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeAcknowledgement::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
#[UsesClass(\OCA\Dossiq\Service\ServiceAccount\ServiceAccount::class)]
#[UsesClass(\OCA\Dossiq\Service\TermNotificationService::class)]
#[UsesClass(\OCA\Dossiq\Service\TermService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\RequesterNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\CaseNoticeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\PortalInboxChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundCaseMail::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\OutboundMailPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailTransportPolicy::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\SenderIdentity::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeAccount::class)]
#[UsesClass(\OCA\Dossiq\Exception\NoticeNotSentException::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseMailOptOut::class)]
#[UsesClass(\OCA\Dossiq\Service\OptOutGate::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNotice::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermNoticeRun::class)]
#[UsesClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalPages::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\EmailNoticeChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermStarts::class)]
#[UsesClass(\OCA\Dossiq\Service\OptOutQuestion::class)]
class AcknowledgementDispatchJobSystemScopeTest extends TestCase {
	use MakesBackgroundServiceAccount;
	use MakesRealTermNoticeSender;

	/**
	 * The register the job writes to.
	 *
	 * @var AnonymousRefusingRegister
	 */
	private AnonymousRefusingRegister $register;

	/**
	 * How many mails the sender was asked to send.
	 *
	 * @var int
	 */
	private int $sent = 0;

	/**
	 * Every job the run queued: [class, argument].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $queued = [];

	/**
	 * Seed one electronic case that owes an acknowledgement.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = $this->refusingRegister();
		$this->sent = 0;
		$this->queued = [];
		$this->register->seed(
			schema: 'case',
			id: 'case-1',
			row: [
				'caseType' => 'ct-1',
				'identifier' => '2026-0042',
				'title' => 'Dakkapel Kerkstraat 12',
				'intakeChannel' => 'website',
				'email' => 'aanvrager@example.nl',
			]
		);
	}//end setUp()

	/**
	 * One run records the met duty on the case as the system, with nobody signed in.
	 *
	 * A case filed from the portal belongs to the portal's organisation; a named
	 * account outside it did not see the case, so the run holds no user at all.
	 *
	 * @return void
	 */
	public function testTheRunWritesAsTheSystemWithNoUser(): void {
		$this->runJobOnce(job: $this->job(), argument: ['caseId' => 'case-1', 'attempt' => 1]);

		$this->assertSame(expected: [], actual: $this->register->refusals, message: 'OpenRegister refused: '.implode(separator: ' | ', array: $this->register->refusals));
		$this->assertSame(expected: ['system'], actual: $this->register->writers(), message: 'A write landed as someone, not as the system.');
		$this->assertSame(
			expected: AcknowledgementService::STATUS_MET,
			actual: $this->register->row(schema: 'case', id: 'case-1')['acknowledgementDuty']['status']
		);
		$this->assertSame(expected: 1, actual: $this->sent);
		$this->assertSame(expected: [], actual: $this->queued);
		$this->assertNull(actual: $this->acting);
	}//end testTheRunWritesAsTheSystemWithNoUser()

	/**
	 * A user signed in when the run starts is set aside for it and put back after.
	 *
	 * @return void
	 */
	public function testASignedInUserIsSetAsideAndPutBack(): void {
		$someone = $this->backgroundUser(uid: 'dossiq-achtergrond');
		$this->acting = $someone;

		$this->runJobOnce(job: $this->job(), argument: ['caseId' => 'case-1', 'attempt' => 1]);

		$this->assertSame(expected: ['system'], actual: $this->register->writers(), message: 'The run wrote as the signed-in user.');
		$this->assertSame(expected: $someone, actual: $this->acting, message: 'The run did not put the user back.');
	}//end testASignedInUserIsSetAsideAndPutBack()

	/**
	 * REQ-WRN-003 through the caller: three runs whose acknowledgement the mail
	 * server refused leave the duty unmet, with the transport's reason as the
	 * last error, on the real AcknowledgementService.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-the-acknowledgement-duty-is-met-only-when-the-acknowledgement-went-out-req-wrn-003
	 */
	public function testThreeUnsentAttemptsLeaveTheDutyUnmet(): void {
		$job = $this->job(realSender: $this->realTermNoticeSender(mailerThrows: true));

		$this->runJobOnce(job: $job, argument: ['caseId' => 'case-1', 'attempt' => 1]);
		$this->assertSame(
			AcknowledgementService::STATUS_PENDING,
			$this->register->row(schema: 'case', id: 'case-1')['acknowledgementDuty']['status']
		);

		$this->runJobOnce(job: $job, argument: ['caseId' => 'case-1', 'attempt' => 2]);
		$this->runJobOnce(job: $job, argument: ['caseId' => 'case-1', 'attempt' => 3]);

		$duty = $this->register->row(schema: 'case', id: 'case-1')['acknowledgementDuty'];
		$this->assertSame(AcknowledgementService::STATUS_UNMET, $duty['status']);
		$this->assertSame(3, $duty['attempts']);
		$this->assertStringContainsString('mail server', $duty['lastError']);
		$this->assertSame(
			[
				[AcknowledgementDispatchJob::class, ['caseId' => 'case-1', 'attempt' => 2]],
				[AcknowledgementDispatchJob::class, ['caseId' => 'case-1', 'attempt' => 3]],
			],
			$this->queued,
			'two retries are queued, and none after the last attempt'
		);
		$this->assertSame([], $this->mailed);
	}//end testThreeUnsentAttemptsLeaveTheDutyUnmet()

	/**
	 * The real job over the real acknowledgement service.
	 *
	 * @return AcknowledgementDispatchJob The job.
	 */
	private function job(?TermNoticeSender $realSender = null): AcknowledgementDispatchJob {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				'termijn_instance_schema' => 'termijnInstance',
				default => $default,
			}
		);

		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn([]);

		$store = $this->createMock(CaseTypeStore::class);
		$store->method('referenceId')->willReturnCallback(static fn (mixed $value): string => (string)$value);

		$sender = $this->createMock(TermNoticeSender::class);
		$sender->method('send')->willReturnCallback(
			function (): array {
				$this->sent++;
				return ['notificationChannel' => 'email', 'sent' => true, 'duplicate' => false];
			}
		);

		if ($realSender !== null) {
			$sender = $realSender;
		}

		$terms = new TermService(settingsService: $settings, logger: new NullLogger());

		$acknowledgement = new AcknowledgementService(
			cases: new AcknowledgementCaseRecord(
				settingsService: $settings,
				writer: new CaseFieldWriter(),
				logger: new NullLogger(),
			),
			caseTypes: new AcknowledgementDeclaration(
				caseTypeResolver: $resolver,
				store: $store,
				declaration: new CaseTypeAcknowledgement(l10n: new SourceL10n()),
			),
			terms: new AcknowledgementTerms(
				termService: $terms,
				notifications: new TermNotificationService(
					notices: new TermNoticeSources(termService: $terms, sender: $sender),
					logger: new NullLogger(),
					requester: new RequesterNoticeSender(email: $sender, settings: $settings, writer: new CaseFieldWriter()),
				),
			),
			delivery: new AcknowledgementDelivery(
				contacts: new CaseContactDirectory(),
				portal: new PortalContributionProvider(),
			),
			logger: new NullLogger(),
			lines: new AcknowledgementTimelineLines(timeline: $this->createMock(originalClassName: CaseTimeline::class)),
		);

		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (mixed $job, mixed $argument = null): void {
				$this->queued[] = [(string)$job, $argument];
			}
		);

		return $this->buildWith(
			AcknowledgementDispatchJob::class,
			[
				'time' => $this->createMock(ITimeFactory::class),
				'acknowledgement' => $acknowledgement,
				'jobList' => $jobList,
				'logger' => new NullLogger(),
				'settings' => $settings,
				'userSession' => $this->backgroundSession(),
			]
		);
	}//end job()
}//end class
