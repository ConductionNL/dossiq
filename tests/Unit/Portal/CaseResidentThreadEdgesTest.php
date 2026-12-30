<?php

/**
 * CaseResidentThread edge-case unit tests
 *
 * The thread a permitted reader gets (contact moments read as the caller,
 * portal messages read as the system and checked against the case), a store
 * that is not configured or cannot answer, the fallbacks of a portal message
 * put in the contact moment's words, and the author name of an outgoing entry
 * that names nobody.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Portal\CaseResidentThread;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of CaseResidentThread.
 */
#[CoversClass(\OCA\Dossiq\Portal\CaseResidentThread::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseResidentThreadEdgesTest extends TestCase {

	/**
	 * The settings mock.
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface $settings;

	/**
	 * The access guard mock.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * The session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The user manager mock.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $users;

	/**
	 * The signed-in reader.
	 *
	 * @var IUser&MockObject
	 */
	private IUser $reader;

	/**
	 * Set up the collaborators: a signed-in reader who may read the case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsServiceInterface::class);
		$this->guard = $this->createMock(CaseAccessQuestionInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->users = $this->createMock(IUserManager::class);
		$this->reader = $this->createMock(IUser::class);

		$this->session->method('getUser')->willReturn($this->reader);
		$this->guard->method('allowsRead')->willReturnCallback(
			fn (string $caseId, IUser $user): bool => ($caseId === 'case-1' && $user === $this->reader)
		);
	}//end setUp()

	/**
	 * The thread under test.
	 *
	 * @return CaseResidentThread The thread.
	 */
	private function thread(): CaseResidentThread {
		return new CaseResidentThread(
			settingsService: $this->settings,
			caseAccessGuard: $this->guard,
			userSession: $this->session,
			logger: $this->logger,
			userManager: $this->users,
		);
	}//end thread()

	/**
	 * Configure the register and the two schemas.
	 *
	 * @param string $register The register setting.
	 * @param string $moments  The contact moment schema setting.
	 * @param string $messages The portal message schema setting.
	 *
	 * @return void
	 */
	private function configure(string $register = '7', string $moments = '11', string $messages = '12'): void {
		$this->settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', $register],
				['contactmoment_schema', '', $moments],
				['portaal_bericht_schema', '', $messages],
			]
		);
	}//end configure()

	/**
	 * A store that answers rows per schema id and records every search.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $bySchema Rows per numeric schema id.
	 *
	 * @return object The store.
	 */
	private function store(array $bySchema): object {
		return new class ($bySchema) {
			/**
			 * The searches made, in order.
			 *
			 * @var list<array{query: array<string, mixed>, rbac: bool, multitenancy: bool}>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<int, array<string, mixed>>> $bySchema Rows per schema id.
			 */
			public function __construct(private array $bySchema) {
			}

			/**
			 * The rows of the schema in the query.
			 *
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];

				return ($this->bySchema[$query['@self']['schema']] ?? []);
			}
		};
	}//end store()

	/**
	 * A permitted reader gets the contact moments (read as them) and the case's portal messages (read as the
	 * system, other cases' rows and logged handler messages left out), each outgoing entry with its author.
	 *
	 * @return void
	 */
	public function testAPermittedReaderGetsMomentsThenUnloggedMessagesWithAuthors(): void {
		$this->configure();
		$store = $this->store(
			[
				11 => [
					['id' => 'cm-1', 'direction' => 'outbound', 'notificationChannel' => 'webformulier', 'startTime' => '2026-11-29T09:00:00Z', 'kccEmployeeId' => 'pieter'],
					['id' => 'cm-2', 'direction' => 'inbound', 'notificationChannel' => 'phone', 'startTime' => '2026-11-29T08:00:00Z'],
				],
				12 => [
					['id' => 'm-1', 'caseId' => 'case-1', 'direction' => 'handler_to_citizen', 'senderRef' => 'pieter', 'sentAt' => '2026-11-29T10:00:00+01:00'],
					['id' => 'm-2', 'caseId' => 'case-1', 'direction' => 'citizen_to_handler', 'senderName' => 'Jan', 'content' => 'Hallo', 'sentAt' => '2026-11-29T11:00:00Z'],
					['id' => 'm-3', 'caseId' => 'case-2', 'direction' => 'citizen_to_handler', 'sentAt' => '2026-11-29T12:00:00Z'],
					['id' => 'm-4', 'direction' => 'citizen_to_handler'],
				],
			]
		);
		$this->settings->method('getObjectService')->willReturn($store);
		$this->users->expects($this->once())->method('getDisplayName')->with('pieter')->willReturn('Pieter Jansen');
		$this->logger->expects($this->never())->method('warning');

		$thread = $this->thread()->forReader(caseId: 'case-1');

		$this->assertSame(['cm-1', 'cm-2', 'm-2'], array_column($thread, 'id'));
		$this->assertSame('Pieter Jansen', $thread[0]['authorName']);
		$this->assertArrayNotHasKey('authorName', $thread[1]);
		$this->assertSame('inbound', $thread[2]['direction']);
		$this->assertSame('Hallo', $thread[2]['message']);
		$this->assertArrayNotHasKey('authorName', $thread[2]);

		$this->assertSame(
			[
				[
					'query' => ['case' => 'case-1', '_limit' => 200, '@self' => ['register' => 7, 'schema' => 11]],
					'rbac' => true,
					'multitenancy' => true,
				],
				[
					'query' => ['caseId' => 'case-1', '_limit' => 200, '@self' => ['register' => 7, 'schema' => 12]],
					'rbac' => false,
					'multitenancy' => false,
				],
			],
			$store->calls
		);
	}//end testAPermittedReaderGetsMomentsThenUnloggedMessagesWithAuthors()

	/**
	 * Without OpenRegister the thread is empty and nothing is configured-read beyond the settings.
	 *
	 * @return void
	 */
	public function testNoObjectServiceGivesAnEmptyThread(): void {
		$this->configure();
		$this->settings->expects($this->exactly(2))->method('getObjectService')->willReturn(null);
		$this->users->expects($this->never())->method('getDisplayName');

		$this->assertSame([], $this->thread()->forReader(caseId: 'case-1'));
	}//end testNoObjectServiceGivesAnEmptyThread()

	/**
	 * An unconfigured register reads nothing.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterReadsNothing(): void {
		$this->configure(register: '');
		$store = $this->store([11 => [['id' => 'cm-1']]]);
		$this->settings->method('getObjectService')->willReturn($store);

		$this->assertSame([], $this->thread()->forReader(caseId: 'case-1'));
		$this->assertSame([], $store->calls);
	}//end testAnUnconfiguredRegisterReadsNothing()

	/**
	 * An unconfigured portal message schema reads only the contact moments.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaReadsOnlyTheOtherSchema(): void {
		$this->configure(messages: '');
		$store = $this->store([11 => [['id' => 'cm-1', 'direction' => 'inbound']], 12 => [['id' => 'm-1', 'caseId' => 'case-1']]]);
		$this->settings->method('getObjectService')->willReturn($store);

		$this->assertSame([['id' => 'cm-1', 'direction' => 'inbound']], $this->thread()->forReader(caseId: 'case-1'));
		$this->assertCount(1, $store->calls);
		$this->assertSame(11, $store->calls[0]['query']['@self']['schema']);
	}//end testAnUnconfiguredSchemaReadsOnlyTheOtherSchema()

	/**
	 * A store that throws is reported per schema and leaves the thread empty.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndGivesAnEmptyThread(): void {
		$this->configure();
		$store = new class {
			/**
			 * Always fails.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return array<int, array<string, mixed>> Never.
			 *
			 * @throws RuntimeException Always.
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new RuntimeException('store down');
			}
		};
		$this->settings->method('getObjectService')->willReturn($store);

		$logged = [];
		$this->logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$this->assertSame([], $this->thread()->forReader(caseId: 'case-1'));
		$this->assertSame(
			[
				['Dossiq: the resident thread could not read contactmoment_schema', ['reason' => 'store down']],
				['Dossiq: the resident thread could not read portaal_bericht_schema', ['reason' => 'store down']],
			],
			$logged
		);
	}//end testAFailingStoreIsLoggedAndGivesAnEmptyThread()

	/**
	 * A message without its own id or send time takes them from `@self`; only string attachments count.
	 *
	 * @return void
	 */
	public function testAMessageFallsBackToItsSelfBlock(): void {
		$moment = CaseResidentThread::asMoment(
			message: [
				'@self' => ['id' => 'self-id', 'created' => '2026-11-28T08:00:00Z'],
				'attachments' => ['doc-1', ['id' => 'doc-2'], 3, 'doc-4'],
				'readByRecipientAt' => '2026-11-28T09:00:00Z',
			]
		);

		$this->assertSame(
			[
				'id' => 'self-id',
				'kind' => 'portaalBericht',
				'direction' => 'inbound',
				'notificationChannel' => 'webformulier',
				'startTime' => '2026-11-28T08:00:00Z',
				'message' => '',
				'subject' => '',
				'attachmentCount' => 2,
				'callerIdentification' => '',
				'kccEmployeeId' => '',
				'readByRecipientAt' => '2026-11-28T09:00:00Z',
			],
			$moment
		);
	}//end testAMessageFallsBackToItsSelfBlock()

	/**
	 * A message with nothing at all is an empty inbound entry.
	 *
	 * @return void
	 */
	public function testAnEmptyMessageIsAnEmptyInboundEntry(): void {
		$moment = CaseResidentThread::asMoment(message: []);

		$this->assertSame('', $moment['id']);
		$this->assertSame('', $moment['startTime']);
		$this->assertSame(0, $moment['attachmentCount']);
		$this->assertNull($moment['readByRecipientAt']);
	}//end testAnEmptyMessageIsAnEmptyInboundEntry()

	/**
	 * A logged moment with no readable time logs nothing, so an outgoing message without a time is still shown.
	 *
	 * @return void
	 */
	public function testMomentsWithoutAReadableTimeHideNothing(): void {
		$entries = CaseResidentThread::messagesNotLogged(
			messages: [
				['id' => 'm-1', 'direction' => 'handler_to_citizen'],
				['id' => 'm-2', 'direction' => 'handler_to_citizen', 'sentAt' => 'no date at all'],
				['id' => 'm-3', 'direction' => 'handler_to_citizen', 'sentAt' => '   '],
			],
			moments: [
				['direction' => 'outbound', 'notificationChannel' => 'webformulier'],
				['direction' => 'outbound', 'notificationChannel' => 'webformulier', 'startTime' => ''],
				['direction' => 'outbound', 'notificationChannel' => 'webformulier', 'startTime' => 'garbage'],
				['direction' => 'outbound', 'notificationChannel' => 'webformulier', 'startTime' => 1764406800],
			]
		);

		$this->assertSame(['m-1', 'm-2', 'm-3'], array_column($entries, 'id'));
		$this->assertSame(['outbound', 'outbound', 'outbound'], array_column($entries, 'direction'));
	}//end testMomentsWithoutAReadableTimeHideNothing()

	/**
	 * An incoming message sent at a logged handler time is still shown: only outgoing messages are deduplicated.
	 *
	 * @return void
	 */
	public function testAnIncomingMessageAtALoggedTimeIsStillShown(): void {
		$entries = CaseResidentThread::messagesNotLogged(
			messages: [['id' => 'm-1', 'direction' => 'citizen_to_handler', 'sentAt' => '2026-11-29T09:00:00Z']],
			moments: [['direction' => 'outbound', 'notificationChannel' => 'webformulier', 'startTime' => '2026-11-29T10:00:00+01:00']]
		);

		$this->assertSame(['m-1'], array_column($entries, 'id'));
	}//end testAnIncomingMessageAtALoggedTimeIsStillShown()

	/**
	 * An outgoing entry that names no employee and is no portal message gets an empty author, and the user
	 * manager is not asked; a portal message without a stored sender name falls back to the sender id.
	 *
	 * @return void
	 */
	public function testAnOutgoingEntryWithoutANameFallsBackToTheId(): void {
		$this->users->expects($this->once())->method('getDisplayName')->with('org-sender')->willReturn(null);

		$nobody = $this->thread()->withAuthorName(entry: ['direction' => 'outbound', 'kccEmployeeId' => '  ', 'callerIdentification' => 'Jan']);
		$this->assertSame('', $nobody['authorName']);

		$portal = $this->thread()->withAuthorName(
			entry: CaseResidentThread::asMoment(message: ['direction' => 'handler_to_citizen', 'senderRef' => ' org-sender ', 'senderName' => ' '])
		);
		$this->assertSame('org-sender', $portal['authorName']);
	}//end testAnOutgoingEntryWithoutANameFallsBackToTheId()

	/**
	 * A portal message the organisation sent, whose sender is no Nextcloud user, is named by its stored sender name.
	 *
	 * @return void
	 */
	public function testAnOrganisationMessageIsNamedByItsStoredSender(): void {
		$this->users->expects($this->once())->method('getDisplayName')->with('gemeente')->willReturn(null);

		$entry = $this->thread()->withAuthorName(
			entry: CaseResidentThread::asMoment(message: ['direction' => 'handler_to_citizen', 'senderRef' => 'gemeente', 'senderName' => ' Gemeente Zuiddrecht '])
		);

		$this->assertSame('Gemeente Zuiddrecht', $entry['authorName']);
	}//end testAnOrganisationMessageIsNamedByItsStoredSender()

	/**
	 * A signed-in user who may not read this case gets no thread, and the store is never touched.
	 *
	 * @return void
	 */
	public function testAReaderWhoMayNotReadThisCaseGetsNoThread(): void {
		$this->settings->expects($this->never())->method('getObjectService');

		$this->assertNull($this->thread()->forReader(caseId: 'case-2'));
	}//end testAReaderWhoMayNotReadThisCaseGetsNoThread()

	/**
	 * An entry without a direction is left exactly as it is.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutADirectionIsUnchanged(): void {
		$this->users->expects($this->never())->method('getDisplayName');

		$this->assertSame(['kccEmployeeId' => 'pieter'], $this->thread()->withAuthorName(entry: ['kccEmployeeId' => 'pieter']));
	}//end testAnEntryWithoutADirectionIsUnchanged()
}//end class
