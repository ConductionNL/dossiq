<?php

/**
 * IntakeMessageRoutedListener and ChannelIntake unit tests.
 *
 * integriq routes a channel message at a case and reads the result slot back.
 * These tests drive the three things that decide whether that is safe: a
 * refusal a person can read, a second delivery that opens no second case, and
 * a write that does not take its identity or its assignee from the message.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\IntakeMessageRoutedListener;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Intake\ChannelIntake;
use OCA\Dossiq\Service\Intake\MessageFacts;
use OCA\Dossiq\Service\Intake\RoutedFilesFiling;
use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Integriq\Event\IntakeMessageRoutedEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The ObjectService surface these tests drive.
 *
 * Declared as an interface and doubled with `createMock`, never
 * `addMethods`: a double that adds a method the real class lacks can only
 * pass. Every signature here is the one `SearchesObjects` calls with named
 * arguments.
 */
interface ChannelIntakeObjectServiceStub {
	/**
	 * Find a single object by id.
	 *
	 * @param string $id       The object id.
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return mixed The object.
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed;

	/**
	 * Save or update an object.
	 *
	 * @param array       $object   The payload.
	 * @param string      $register The register slug.
	 * @param string      $schema   The schema slug.
	 * @param string|null $uuid     The object to update, or null to create.
	 *
	 * @return mixed The stored object.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed;

	/**
	 * Search objects by register and schema slug.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 * @param array  $filters  The filters.
	 *
	 * @return mixed The rows.
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): mixed;

	/**
	 * Run a callable as the system principal.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed Whatever the operation returns.
	 */
	public function runAsSystem(callable $operation): mixed;
}//end interface

/**
 * Unit tests for the channel intake seam.
 */
#[CoversClass(\OCA\Dossiq\Listener\IntakeMessageRoutedListener::class)]
#[CoversClass(\OCA\Dossiq\Service\Intake\ChannelIntake::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Timeline\CaseTimeline::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\MessageFacts::class)]
#[UsesClass(\OCA\Dossiq\Service\CommunicationChannel::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\EventGetters::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\RoutedFilesFiling::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\RoutedMessage::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\RoutedCaseFields::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\IntakeLogStore::class)]
class IntakeMessageRoutedListenerTest extends TestCase {

	/**
	 * Objects the fake object service was asked to write, schema to payloads.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $written = [];

	/**
	 * Intake log entries the fake holds, as stored rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $logRows = [];

	/**
	 * Whether the caller is currently inside the system elevation.
	 *
	 * @var boolean
	 */
	private bool $elevated = false;

	/**
	 * Whether a case type resolves.
	 *
	 * @var boolean
	 */
	private bool $caseTypeExists = true;

	/**
	 * Reset the fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->written = [];
		$this->logRows = [];
		$this->elevated = false;
		$this->caseTypeExists = true;
	}//end setUp()

	/**
	 * A fake object service that refuses an unelevated write.
	 *
	 * 🔴 THIS IS THE LEAST PRIVILEGED PRINCIPAL PROBE. A webhook arrives with
	 * no Nextcloud session, and an anonymous create is fail-closed
	 * (OpenRegister #1955). So `saveObject` here throws exactly the way the
	 * platform does when the caller is nobody, and only the elevation makes it
	 * succeed. A test that doubled an administrator would pass whether or not
	 * the elevation was ever reached.
	 *
	 * @return ChannelIntakeObjectServiceStub The double.
	 */
	private function objectService(): ChannelIntakeObjectServiceStub {
		$service = $this->createMock(originalClassName: ChannelIntakeObjectServiceStub::class);

		$service->method('runAsSystem')->willReturnCallback(
			function (callable $operation) {
				$this->elevated = true;
				try {
					return $operation();
				} finally {
					$this->elevated = false;
				}
			}
		);

		$service->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ($schema === 'case' && $this->elevated === false) {
					throw new \RuntimeException('Anonymous callers may not create objects.');
				}

				$this->written[$schema][] = $object;
				$stored = ($object + ['@self' => ['id' => $schema . '-' . count($this->written[$schema])]]);
				if ($schema === 'mailIntakeEntry') {
					$this->logRows[] = $stored;
				}

				return $stored;
			}
		);

		$service->method('find')->willReturnCallback(
			function (string $id, ?ObjectFindOptions $options = null): array {
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'caseType' && $this->caseTypeExists === true) {
					return ['id' => $id, 'initialStatus' => 'status-ontvangen'];
				}

				throw new \OCP\AppFramework\Db\DoesNotExistException('no such object');
			}
		);

		$service->method('searchObjectsBySlug')->willReturnCallback(
			function (string $register, string $schema, array $filters): array {
				$matches = [];
				foreach ($this->logRows as $row) {
					$isMatch = true;
					foreach ($filters as $key => $value) {
						if (str_starts_with($key, '_') === true || $key === '@self') {
							continue;
						}

						if (($row[$key] ?? null) !== $value) {
							$isMatch = false;
							break;
						}
					}

					if ($isMatch === true) {
						$matches[] = $row;
					}
				}

				return $matches;
			}
		);

		return $service;
	}//end objectService()

	/**
	 * The intake under test, wired to the fakes.
	 *
	 * @param ChannelIntakeObjectServiceStub|null $service The object service, or null for the default.
	 * @param RoutedFilesFiling|null              $files   The files filer, or null for none.
	 * @param LoggerInterface|null                $logger  The intake's logger, or null for a silent one.
	 *
	 * @return ChannelIntake The intake.
	 */
	private function intake(
		?ChannelIntakeObjectServiceStub $service = null,
		?RoutedFilesFiling $files = null,
		?LoggerInterface $logger = null,
	): ChannelIntake {
		$service = ($service ?? $this->objectService());
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($service);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_type_schema' => 'caseType',
					IntakeLog::SCHEMA_KEY => 'mailIntakeEntry',
					default => $default,
				};
			}
		);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-09-18T09:00:00+00:00'));

		$timeline = $this->createMock(originalClassName: CaseTimeline::class);
		// The channel path writes no timeline entry, deliberately: the only
		// declared inbound kind is `mail-inkomend` and a Teams post is not an
		// e-mail. A call here would be that lie.
		$timeline->expects($this->never())->method('record');

		$log = new IntakeLog(
			settingsService: $settings,
			time: $time,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			timeline: $timeline,
		);

		$dates = $this->createMock(originalClassName: CaseDateNormaliser::class);
		$dates->method('toCalendarDateOrNull')->willReturnCallback(
			static function (mixed $value): ?string {
				$text = trim((string)(is_scalar($value) === true ? $value : ''));
				if ($text === '') {
					return null;
				}

				$stamp = strtotime($text);

				return ($stamp === false) ? null : date('Y-m-d', $stamp);
			}
		);
		$dates->method('today')->willReturn(new \DateTimeImmutable('2026-09-18 00:00:00'));
		$dates->method('tryParse')->willReturnCallback(
			static function (mixed $value): ?\DateTimeImmutable {
				$text = trim((string)(is_scalar($value) === true ? $value : ''));

				return ($text === '') ? null : new \DateTimeImmutable($text);
			}
		);
		$dates->method('formatMoment')->willReturnCallback(
			static fn (\DateTimeInterface $moment): string => $moment->format(\DateTimeInterface::ATOM)
		);

		return new ChannelIntake(
			settingsService: $settings,
			log: $log,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			// REAL facts over the SAME date double the assertions read through.
			// Only the wiring line moved when they were split out.
			facts: new MessageFacts($dates),
			files: $files,
		);
	}//end intake()

	/**
	 * One routed message.
	 *
	 * @param array<string, mixed> $overrides Message fields to override.
	 * @param array<string, mixed> $payload   The rule's mapped payload.
	 * @param string               $uuid      The integriq message uuid.
	 * @param array<int, mixed>    $files     The files integriq hands over.
	 *
	 * @return IntakeMessageRoutedEvent The event.
	 */
	private function event(array $overrides = [], array $payload = [], string $uuid = 'im-1', array $files = []): IntakeMessageRoutedEvent {
		$message = ($overrides + [
			'channelId' => 'teams',
			'externalId' => 'teams-msg-9',
			'correspondent' => ['handle' => 'jan@example.org'],
			'text' => "Lantaarnpaal kapot\nOp de hoek bij de school.",
			'receivedAt' => '2026-09-18T08:30:00+00:00',
		]);

		return new IntakeMessageRoutedEvent(
			message: $message,
			targetSchema: 'case',
			targetPayload: ($payload + ['caseType' => 'ct-mor']),
			files: $files,
			messageUuid: $uuid,
			ruleName: 'Meldingen via Teams',
		);
	}//end event()

	/**
	 * The listener, wired to an intake.
	 *
	 * @param ChannelIntake $intake The intake.
	 *
	 * @return IntakeMessageRoutedListener The listener.
	 */
	private function listener(ChannelIntake $intake): IntakeMessageRoutedListener {
		return new IntakeMessageRoutedListener(
			intake: $intake,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			serviceAccount: $this->passThroughAccount(),
		);
	}//end listener()

	/**
	 * A routed message opens a case and answers the slot.
	 *
	 * @return void
	 */
	public function testARoutedMessageOpensACaseAndAnswersTheSlot(): void {
		$event = $this->event();
		$this->listener($this->intake())->handle($event);

		$this->assertCount(1, ($this->written['case'] ?? []));
		$case = $this->written['case'][0];
		$this->assertSame('ct-mor', $case['caseType']);
		// The case's intakeChannel enum has no word for integriq's 'teams'
		// channel, so it reads 'other'; the channel id stays on the intake log (#9371).
		$this->assertSame('other', $case['intakeChannel']);
		$this->assertSame('2026-09-18', $case['startDate']);
		$this->assertSame(
			'2026-09-18T08:30:00+00:00',
			$case['receivedAt'],
			'The term starts when the message arrived, not when the case row was written (REQ-TERM-043).'
		);
		$this->assertSame('Lantaarnpaal kapot', $case['title']);
		$this->assertSame('status-ontvangen', ($case['status'] ?? ''), 'The case opens in its type\'s initial status.');
		$this->assertSame('case-1', $event->getCreatedRef());
	}//end testARoutedMessageOpensACaseAndAnswersTheSlot()

	/**
	 * The status comes from the case type, and the case is not left without one.
	 *
	 * @return void
	 */
	public function testTheStatusComesFromTheCaseType(): void {
		$this->listener($this->intake())->handle($this->event());

		$this->assertSame('status-ontvangen', ($this->written['case'][0]['status'] ?? ''));
	}//end testTheStatusComesFromTheCaseType()

	/**
	 * The message may not name who holds the case, nor where it is.
	 *
	 * The least privileged principal probe on the data side: everything that
	 * decides access or lifecycle is dossiq's, because the write runs
	 * elevated and these values arrived on a webhook.
	 *
	 * @return void
	 */
	public function testAMessageCannotNameTheAssigneeTheStatusOrTheGrants(): void {
		$this->listener($this->intake())->handle(
			$this->event(
				payload: [
					'assignee' => 'admin',
					'status' => 'status-afgehandeld',
					'grants' => ['admin' => 'manage'],
					'register' => 'other',
				]
			)
		);

		$case = ($this->written['case'][0] ?? []);
		$this->assertArrayNotHasKey('assignee', $case);
		$this->assertArrayNotHasKey('grants', $case);
		$this->assertArrayNotHasKey('register', $case);
		$this->assertSame('status-ontvangen', ($case['status'] ?? ''));
	}//end testAMessageCannotNameTheAssigneeTheStatusOrTheGrants()

	/**
	 * The correspondent is written where code can read it, and nothing else.
	 *
	 * @return void
	 */
	public function testTheCorrespondentIsWrittenOntoTheCase(): void {
		$this->listener($this->intake())->handle($this->event());

		$case = ($this->written['case'][0] ?? []);
		$this->assertSame('jan@example.org', ($case['initiatorSourceId'] ?? ''));
		$this->assertSame('contact', ($case['initiatorType'] ?? ''));
		$this->assertSame(
			['case', 'mailIntakeEntry'],
			array_keys($this->written),
			'Only the case and its intake-log entry are written: no person record is created for the correspondent.'
		);
	}//end testTheCorrespondentIsWrittenOntoTheCase()

	/**
	 * A rule that mapped the initiator itself is not overwritten.
	 *
	 * @return void
	 */
	public function testAMappedInitiatorWins(): void {
		$this->listener($this->intake())->handle(
			$this->event(payload: ['initiatorSourceId' => 'bsn-123'])
		);

		$this->assertSame('bsn-123', ($this->written['case'][0]['initiatorSourceId'] ?? ''));
	}//end testAMappedInitiatorWins()

	/**
	 * A second delivery of the same message opens no second case.
	 *
	 * What makes it the same message is the channel plus the channel's own id
	 * for it. integriq mints a fresh `intake_message` uuid per delivery, so
	 * the second event carries a different one, and a check on the uuid would
	 * open a second case here.
	 *
	 * @return void
	 */
	public function testASecondDeliveryOpensNoSecondCase(): void {
		$intake = $this->intake();
		$first = $this->event(uuid: 'im-1');
		$second = $this->event(uuid: 'im-2-fresh-row');

		$listener = $this->listener($intake);
		$listener->handle($first);
		$listener->handle($second);

		$this->assertCount(1, ($this->written['case'] ?? []));
		$this->assertSame($first->getCreatedRef(), $second->getCreatedRef());
	}//end testASecondDeliveryOpensNoSecondCase()

	/**
	 * A refusal is written where the intake worker reads it.
	 *
	 * @return void
	 */
	public function testARefusalIsRecordedOnTheIntakeLogWithItsReason(): void {
		$this->caseTypeExists = false;

		$event = $this->event();
		$this->listener($this->intake())->handle($event);

		$this->assertSame([], ($this->written['case'] ?? []));
		$this->assertNull($event->getCreatedRef());

		$entry = ($this->logRows[0] ?? []);
		$this->assertSame(IntakeLog::OUTCOME_REFUSED, ($entry['outcome'] ?? ''));
		$this->assertSame('teams', ($entry['channel'] ?? ''));
		$this->assertSame('teams-msg-9', ($entry['channelMessageId'] ?? ''));
		$this->assertStringContainsString('Meldingen via Teams', ($entry['reason'] ?? ''));
	}//end testARefusalIsRecordedOnTheIntakeLogWithItsReason()

	/**
	 * An opened case is recorded too, so the log holds every message.
	 *
	 * @return void
	 */
	public function testAnOpenedCaseIsRecordedOnTheIntakeLog(): void {
		$this->listener($this->intake())->handle($this->event());

		$entry = ($this->logRows[0] ?? []);
		$this->assertSame(IntakeLog::OUTCOME_CASE, ($entry['outcome'] ?? ''));
		$this->assertSame('case-1', ($entry['case'] ?? ''));
		$this->assertSame('jan@example.org', ($entry['sender'] ?? ''));
	}//end testAnOpenedCaseIsRecordedOnTheIntakeLog()

	/**
	 * A message with no id of its own is refused rather than opened.
	 *
	 * @return void
	 */
	public function testAMessageWithNoIdOfItsOwnIsRefused(): void {
		$event = $this->event(overrides: ['externalId' => '']);
		$this->listener($this->intake())->handle($event);

		$this->assertSame([], ($this->written['case'] ?? []));
		$this->assertNull($event->getCreatedRef());

		$entry = ($this->logRows[0] ?? []);
		$this->assertSame(IntakeLog::OUTCOME_REFUSED, ($entry['outcome'] ?? ''));
		$this->assertStringContainsString(
			'a second delivery of it could not be told apart from a new message',
			($entry['reason'] ?? ''),
			'The reason says a second delivery could not be recognised.'
		);
	}//end testAMessageWithNoIdOfItsOwnIsRefused()

	/**
	 * A message whose case type is gone is held, and the log names it and what was missing.
	 *
	 * @return void
	 */
	public function testAMessageWhoseCaseTypeIsGoneIsHeldAndLogged(): void {
		$this->caseTypeExists = false;

		$logged = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string|\Stringable $message, array $context = []) use (&$logged): void {
				$logged[] = $context;
			}
		);

		$event = $this->event();
		$this->listener($this->intake(logger: $logger))->handle($event);

		$this->assertSame([], ($this->written['case'] ?? []), 'No case is opened.');
		$this->assertNull($event->getCreatedRef(), 'The slot stays empty, so integriq holds the message.');
		$this->assertCount(1, $logged);
		$this->assertSame('teams-msg-9', ($logged[0]['message'] ?? ''), 'The log names the message.');
		$this->assertStringContainsString('names no case type this instance has', ($logged[0]['reason'] ?? ''), 'The log says what was missing.');
	}//end testAMessageWhoseCaseTypeIsGoneIsHeldAndLogged()

	/**
	 * A rule naming another app's target is left alone.
	 *
	 * @return void
	 */
	public function testAMessageForAnotherAppIsNotAnswered(): void {
		$event = new IntakeMessageRoutedEvent(
			message: ['channelId' => 'teams', 'externalId' => 'x-1'],
			targetSchema: 'invoice',
			targetPayload: ['caseType' => 'ct-mor'],
			files: [],
			messageUuid: 'im-9',
			ruleName: 'Facturen',
		);

		$this->listener($this->intake())->handle($event);

		$this->assertSame([], ($this->written['case'] ?? []));
		$this->assertSame([], $this->logRows);
		$this->assertNull($event->getCreatedRef());
	}//end testAMessageForAnotherAppIsNotAnswered()

	/**
	 * A listener that cannot do its work holds the message instead of throwing.
	 *
	 * An exception escaping here stops integriq's dispatch mid-batch, and the
	 * rest of the batch is other people's messages.
	 *
	 * @return void
	 */
	public function testTheListenerNeverThrows(): void {
		$service = $this->createMock(originalClassName: ChannelIntakeObjectServiceStub::class);
		$service->method('runAsSystem')->willThrowException(new \RuntimeException('the register is on fire'));
		$service->method('saveObject')->willThrowException(new \RuntimeException('the register is on fire'));
		$service->method('searchObjectsBySlug')->willReturn([]);

		$event = $this->event();
		$this->listener($this->intake(service: $service))->handle($event);

		$this->assertNull($event->getCreatedRef());
	}//end testTheListenerNeverThrows()

	/**
	 * The files filer over a documents writer that records what it is asked to write.
	 *
	 * @param array<int, array<string, mixed>> $uploads Receives each upload.
	 *
	 * @return RoutedFilesFiling The filer.
	 */
	private function filer(array &$uploads): RoutedFilesFiling {
		$documents = $this->createMock(originalClassName: CaseDocumentsService::class);
		$documents->method('uploadDocument')->willReturnCallback(
			static function (string $caseId, string $fileName, string $content, array $metadata) use (&$uploads): array {
				$uploads[] = ['case' => $caseId, 'name' => $fileName, 'content' => $content, 'metadata' => $metadata];

				return ['id' => 'doc-' . count($uploads)];
			}
		);
		$types = $this->createMock(originalClassName: DocumentTypeResolver::class);
		$types->method('resolve')->willReturn('');

		return new RoutedFilesFiling(
			documents: $documents,
			types: $types,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end filer()

	/**
	 * The document sent from Word is filed on the permit case it opened (REQ-CRS-25).
	 *
	 * @return void
	 */
	public function testTheMessagesFilesAreFiledOnTheCaseItOpens(): void {
		$uploads = [];
		$event = $this->event(
			overrides: ['channelId' => 'office-document', 'externalId' => 'sha-1', 'text' => 'Aanvraag dakkapel'],
			files: [
				['name' => 'Aanvraag dakkapel.docx', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'size' => 4, 'content' => 'PK..'],
			]
		);
		$this->listener($this->intake(files: $this->filer($uploads)))->handle($event);

		$this->assertSame('case-1', $event->getCreatedRef());
		$this->assertCount(1, $uploads);
		$this->assertSame('case-1', $uploads[0]['case']);
		$this->assertSame('Aanvraag dakkapel.docx', $uploads[0]['name']);
		$this->assertSame('PK..', $uploads[0]['content']);
		$this->assertSame('incoming', $uploads[0]['metadata']['direction']);
		$this->assertSame('Bijlage', $uploads[0]['metadata']['informatieobjecttype']);
		$this->assertSame(['office-document'], $uploads[0]['metadata']['keywords']);
		$this->assertSame('Aanvraag dakkapel', $uploads[0]['metadata']['description']);
	}//end testTheMessagesFilesAreFiledOnTheCaseItOpens()

	/**
	 * A second delivery answers the first case and files nothing a second time.
	 *
	 * @return void
	 */
	public function testASecondDeliveryFilesNothingTwice(): void {
		$uploads = [];
		$files = [['name' => 'foto.jpg', 'mime' => 'image/jpeg', 'size' => 3, 'content' => 'jpg']];
		$listener = $this->listener($this->intake(files: $this->filer($uploads)));
		$listener->handle($this->event(uuid: 'im-1', files: $files));
		$listener->handle($this->event(uuid: 'im-2', files: $files));

		$this->assertCount(1, ($this->written['case'] ?? []));
		$this->assertCount(1, $uploads);
	}//end testASecondDeliveryFilesNothingTwice()

	/**
	 * A refused message files nothing anywhere.
	 *
	 * @return void
	 */
	public function testARefusedMessageFilesNothing(): void {
		$this->caseTypeExists = false;
		$uploads = [];
		$this->listener($this->intake(files: $this->filer($uploads)))->handle(
			$this->event(files: [['name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 1, 'content' => 'x']])
		);

		$this->assertSame([], $uploads);
	}//end testARefusedMessageFilesNothing()

	/**
	 * A service account that runs the operation as whoever is signed in.
	 *
	 * @return BackgroundServiceAccount The pass-through account.
	 */
	private function passThroughAccount(): BackgroundServiceAccount {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAsWhenNobodyIsSignedIn')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return $account;
	}//end passThroughAccount()
}//end class
