<?php

/**
 * NextcloudMailGateway drafts and connected-message unit tests
 *
 * saveDraft() hands a case mail to the person's own Mail account as a draft:
 * it is unavailable unless Mail offers the account, drafts and attachment
 * services with every verb, and otherwise builds Mail's draft row from the
 * message. connectedMessage() reads a connected message only for its owner.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-email-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MailDraftHandoff;
use OCA\Dossiq\Service\Email\MailMessageSource;
use OCA\Dossiq\Service\Email\NextcloudMailGateway;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCA\Mail\Db\LocalMessage;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../../Support/Mail/LocalMessage.php';

/**
 * Drafts and connected messages through the Mail gateway.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Email\NextcloudMailGateway::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailServices::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailEntityValues::class)]
#[CoversClass(\OCA\Dossiq\Service\Email\MailMessageCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailSenderChecks::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailOutboxDelivery::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\ThreadingLookup::class)]
#[CoversClass(\OCA\Dossiq\Service\Email\MailDraftHandoff::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\ConnectedMessageReader::class)]
class NextcloudMailGatewayDraftsTest extends TestCase {

	/**
	 * Mail's account service.
	 */
	private const ACCOUNTS = 'OCA\\Mail\\Service\\AccountService';

	/**
	 * Mail's drafts service.
	 */
	private const DRAFTS = 'OCA\\Mail\\Service\\DraftsService';

	/**
	 * Mail's attachment service.
	 */
	private const ATTACHMENTS = 'OCA\\Mail\\Service\\Attachment\\AttachmentService';

	/**
	 * Mail's manager.
	 */
	private const MANAGER = 'OCA\\Mail\\Service\\MailManager';

	/**
	 * A gateway whose container answers the given services.
	 *
	 * @param array<string, object> $services The services by class name.
	 *
	 * @return NextcloudMailGateway The gateway.
	 */
	private function gateway(array $services): NextcloudMailGateway {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $name) use ($services): object {
				if (isset($services[$name]) === false) {
					throw new RuntimeException('not installed');
				}

				return $services[$name];
			}
		);

		return new NextcloudMailGateway($appManager, $container, $this->createMock(MailMessageSource::class), new NullLogger());
	}//end gateway()

	/**
	 * A Mail account entity.
	 *
	 * @param int    $id     The account id.
	 * @param string $userId Its owner.
	 *
	 * @return object The account.
	 */
	private static function account(int $id, string $userId = 'lars'): object {
		return new class($id, $userId) {
			/**
			 * @param int    $id     The id.
			 * @param string $userId The owner.
			 */
			public function __construct(private int $id, private string $userId) {
			}

			/**
			 * @return int The id.
			 */
			public function getId(): int {
				return $this->id;
			}

			/**
			 * @return string The owner.
			 */
			public function getUserId(): string {
				return $this->userId;
			}
		};
	}//end account()

	/**
	 * Mail's account service, holding one account for lars and answering id 7.
	 *
	 * @return object The service.
	 */
	private static function accounts(): object {
		return new class {
			/**
			 * @param string $userId The person.
			 *
			 * @return array<int, object> Their accounts.
			 */
			public function findByUserId(string $userId): array {
				return $userId === 'lars' ? [NextcloudMailGatewayDraftsTest::accountFor(7)] : [];
			}

			/**
			 * @param int $id The account id.
			 *
			 * @return object|null The account.
			 */
			public function findById(int $id): ?object {
				return $id === 7 ? NextcloudMailGatewayDraftsTest::accountFor(7) : null;
			}
		};
	}//end accounts()

	/**
	 * A Mail account for the anonymous services above.
	 *
	 * @param int $id The account id.
	 *
	 * @return object The account.
	 */
	public static function accountFor(int $id): object {
		return self::account($id);
	}//end accountFor()

	/**
	 * Mail's drafts service, recording the draft it saved; optionally without sendMessage.
	 *
	 * @param bool $withSend Whether it offers sendMessage.
	 *
	 * @return object The service.
	 */
	private static function drafts(bool $withSend = true): object {
		if ($withSend === false) {
			return new class {
				/**
				 * @return void
				 */
				public function saveMessage(): void {
					throw new RuntimeException('must not be asked');
				}
			};
		}

		return new class {
			/**
			 * The saved draft row.
			 *
			 * @var object|null
			 */
			public ?object $saved = null;

			/**
			 * The recipients it was given.
			 *
			 * @var array<int, mixed>
			 */
			public array $to = [];

			/**
			 * @param object            $account     The account.
			 * @param object            $draft       The draft row.
			 * @param array<int, mixed> $to          Recipients.
			 * @param array<int, mixed> $cc          Cc.
			 * @param array<int, mixed> $bcc         Bcc.
			 * @param array<int, mixed> $attachments Attachments.
			 *
			 * @return void
			 */
			public function saveMessage(object $account, object $draft, array $to, array $cc, array $bcc, array $attachments): void {
				$this->saved = $draft;
				$this->to = $to;
			}

			/**
			 * @param object $draft   The draft row.
			 * @param object $account The account.
			 *
			 * @return void
			 */
			public function sendMessage(object $draft, object $account): void {
			}
		};
	}//end drafts()

	/**
	 * Mail's attachment service.
	 *
	 * @return object The service.
	 */
	private static function attachments(): object {
		return new class {
			/**
			 * @return object Never used here.
			 */
			public function addFileFromString(): object {
				throw new RuntimeException('no attachments in these tests');
			}
		};
	}//end attachments()

	/**
	 * A saved draft is Mail's draft row built from the message, moved to the Drafts folder.
	 *
	 * @return void
	 */
	public function testSaveDraftBuildsMailsDraftRow(): void {
		$drafts = self::drafts();
		$before = time();

		$result = $this->gateway([self::ACCOUNTS => self::accounts(), self::DRAFTS => $drafts, self::ATTACHMENTS => self::attachments()])
			->saveDraft('lars', ['to' => ['a@zuiddrecht.nl'], 'subject' => 'Uw aanvraag', 'html' => '<p>Hallo</p>', 'plain' => 'Hallo']);

		self::assertSame(['state' => MailDraftHandoff::STATE_DRAFTED, 'accountId' => 7, 'draftsMailboxId' => null], $result);
		self::assertInstanceOf(LocalMessage::class, $drafts->saved);
		$values = $drafts->saved->values;
		self::assertGreaterThanOrEqual($before, $values['updatedAt']);
		unset($values['updatedAt']);
		self::assertSame(
			[
				'type' => 1,
				'accountId' => 7,
				'subject' => 'Uw aanvraag',
				'bodyHtml' => '<p>Hallo</p>',
				'bodyPlain' => 'Hallo',
				'html' => true,
			],
			$values
		);
		self::assertSame([['label' => 'a@zuiddrecht.nl', 'email' => 'a@zuiddrecht.nl']], $drafts->to);
	}//end testSaveDraftBuildsMailsDraftRow()

	/**
	 * A message without subject or bodies gets empty strings, never null.
	 *
	 * @return void
	 */
	public function testSaveDraftDefaultsMissingFieldsToEmpty(): void {
		$drafts = self::drafts();

		$this->gateway([self::ACCOUNTS => self::accounts(), self::DRAFTS => $drafts, self::ATTACHMENTS => self::attachments()])
			->saveDraft('lars', []);

		self::assertSame('', $drafts->saved->values['subject']);
		self::assertSame('', $drafts->saved->values['bodyHtml']);
		self::assertSame('', $drafts->saved->values['bodyPlain']);
	}//end testSaveDraftDefaultsMissingFieldsToEmpty()

	/**
	 * Without any of the three services, or a drafts service that cannot send, the draft is unavailable.
	 *
	 * @return void
	 */
	public function testSaveDraftIsUnavailableWithoutEveryService(): void {
		$unavailable = ['state' => MailDraftHandoff::STATE_UNAVAILABLE, 'accountId' => null, 'draftsMailboxId' => null];
		$all = [self::ACCOUNTS => self::accounts(), self::DRAFTS => self::drafts(), self::ATTACHMENTS => self::attachments()];

		foreach ([self::ACCOUNTS, self::DRAFTS, self::ATTACHMENTS] as $missing) {
			$services = $all;
			unset($services[$missing]);
			self::assertSame($unavailable, $this->gateway($services)->saveDraft('lars', ['subject' => 'S']), $missing);
		}

		self::assertSame(
			$unavailable,
			$this->gateway([self::ACCOUNTS => self::accounts(), self::DRAFTS => self::drafts(withSend: false), self::ATTACHMENTS => self::attachments()])
				->saveDraft('lars', ['subject' => 'S'])
		);
	}//end testSaveDraftIsUnavailableWithoutEveryService()

	/**
	 * A person without a Mail account gets no draft.
	 *
	 * @return void
	 */
	public function testSaveDraftWithoutAnAccountSaysSo(): void {
		$drafts = self::drafts();

		$result = $this->gateway([self::ACCOUNTS => self::accounts(), self::DRAFTS => $drafts, self::ATTACHMENTS => self::attachments()])
			->saveDraft('gina', ['subject' => 'S']);

		self::assertSame(['state' => MailDraftHandoff::STATE_NO_ACCOUNT, 'accountId' => null, 'draftsMailboxId' => null], $result);
		self::assertNull($drafts->saved);
	}//end testSaveDraftWithoutAnAccountSaysSo()

	/**
	 * A connected message is read only for a known person on a resolvable account that is theirs.
	 *
	 * @return void
	 */
	public function testConnectedMessageIsReadOnlyForItsOwner(): void {
		$manager = new class {
			/**
			 * @return array<int, mixed> Never used here.
			 */
			public function getMailAttachments(): array {
				return [];
			}

			/**
			 * @param string $userId    The person.
			 * @param int    $messageId The message.
			 *
			 * @return object Never: Mail does not know it.
			 */
			public function getMessage(string $userId, int $messageId): object {
				throw new RuntimeException('message '.$messageId.' of '.$userId.' not found');
			}
		};
		$gateway = $this->gateway([self::ACCOUNTS => self::accounts(), self::MANAGER => $manager]);

		self::assertNull($gateway->connectedMessage('', 7, 11));
		self::assertNull($gateway->connectedMessage('lars', 8, 11));
		self::assertNull($gateway->connectedMessage('gina', 7, 11));
		self::assertNull($this->gateway([self::ACCOUNTS => self::accounts()])->connectedMessage('lars', 7, 11));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('message 11 of lars not found');
		$gateway->connectedMessage('lars', 7, 11);
	}//end testConnectedMessageIsReadOnlyForItsOwner()
	/**
	 * Drop any function override a test left in force.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A Mail whose draft row has an editor body gets the HTML body there too.
	 *
	 * @return void
	 */
	public function testSaveDraftFillsTheEditorBodyWhenMailHasOne(): void {
		$drafts = self::drafts();
		FunctionShadow::override(
			'property_exists',
			static fn (mixed $objectOrClass, string $property): bool => $property === 'editorBody' ? true : \property_exists($objectOrClass, $property)
		);

		$this->gateway([self::ACCOUNTS => self::accounts(), self::DRAFTS => $drafts, self::ATTACHMENTS => self::attachments()])
			->saveDraft('lars', ['subject' => 'S', 'html' => '<p>Hallo</p>']);

		self::assertSame('<p>Hallo</p>', $drafts->saved->values['editorBody']);
	}//end testSaveDraftFillsTheEditorBodyWhenMailHasOne()

	/**
	 * When Mail's row class disappears between the check and the build, both row builders refuse.
	 *
	 * @return void
	 */
	public function testRowBuildersRefuseWhenMailMovedItsRowClass(): void {
		$gateway = $this->gateway([]);
		FunctionShadow::override('class_exists', static fn (string $class): bool => $class !== 'OCA\\Mail\\Db\\LocalMessage' && \class_exists($class));

		$messages = [];
		foreach (['localMessage', 'draftRow'] as $builder) {
			try {
				(new ReflectionMethod($gateway, $builder))->invoke($gateway, 7, ['subject' => 'S']);
				self::fail($builder . ' built a row without the class');
			} catch (RuntimeException $e) {
				$messages[] = $e->getMessage();
			}
		}

		self::assertSame(['Nextcloud Mail has no outbox row class', 'Nextcloud Mail has no draft row class'], $messages);
	}//end testRowBuildersRefuseWhenMailMovedItsRowClass()
}//end class
