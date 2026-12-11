<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MailDraftHandoff against stand-ins for Nextcloud Mail's account, drafts and
 * attachment services: the person's own account, the documents as local
 * attachments, the draft moved to the Drafts folder.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MailDraftHandoff;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use stdClass;

/**
 * The Mail side of a case mail draft.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
 */
class MailDraftHandoffTest extends TestCase {

	/**
	 * A Mail account stand-in.
	 *
	 * @param integer      $id     The id.
	 * @param string       $email  The address.
	 * @param integer|null $drafts The Drafts folder.
	 *
	 * @return object
	 */
	private static function account(int $id, string $email, ?int $drafts): object {
		return new class($id, $email, $drafts) {
			/**
			 * @param integer      $id     The id.
			 * @param string       $email  The address.
			 * @param integer|null $drafts The Drafts folder.
			 */
			public function __construct(private int $id, private string $email, private ?int $drafts) {
			}

			/** @return integer */
			public function getId(): int {
				return $this->id;
			}

			/** @return string */
			public function getEmail(): string {
				return $this->email;
			}

			/** @return object */
			public function getMailAccount(): object {
				// Like Mail's MailAccount entity: the getter exists only through __call.
				return new class($this->drafts) {
					/** @param integer|null $drafts The Drafts folder. */
					public function __construct(private ?int $drafts) {
					}

					/**
					 * @param string            $name The getter.
					 * @param array<int, mixed> $args Its arguments.
					 * @return mixed
					 */
					public function __call(string $name, array $args): mixed {
						if ($name !== 'getDraftsMailboxId') {
							throw new \BadFunctionCallException($name);
						}

						return $this->drafts;
					}
				};
			}
		};
	}//end account()

	/**
	 * Mail's three services, recording what they were asked.
	 *
	 * @param array<int, object> $accounts  The person's accounts.
	 * @param boolean            $moveFails Whether moving to the Drafts folder throws.
	 *
	 * @return array{0: object, 1: object, 2: object}
	 */
	private static function services(array $accounts, bool $moveFails = false): array {
		$accountService = new class($accounts) {
			/** @param array<int, object> $accounts The accounts. */
			public function __construct(private array $accounts) {
			}

			/**
			 * @param string $userId The person.
			 * @return array<int, object>
			 */
			public function findByUserId(string $userId): array {
				return ($userId === 'handler' ? $this->accounts : []);
			}
		};
		$drafts = new class($moveFails) {
			/** @var array<int, array<int, mixed>> */
			public array $saved = [];
			/** @var array<int, object> */
			public array $moved = [];

			/** @param boolean $moveFails Whether moving throws. */
			public function __construct(private bool $moveFails) {
			}

			/**
			 * @param mixed ...$args The call.
			 * @return object
			 */
			public function saveMessage(...$args): object {
				$this->saved[] = $args;
				return $args[1];
			}

			/**
			 * @param object $draft   The draft.
			 * @param object $account The account.
			 * @return void
			 */
			public function sendMessage(object $draft, object $account): void {
				if ($this->moveFails === true) {
					throw new RuntimeException('IMAP down');
				}

				$this->moved[] = $draft;
			}
		};
		$attachments = new class {
			/** @var array<int, array<int, mixed>> */
			public array $added = [];

			/**
			 * @param mixed ...$args The call.
			 * @return object
			 */
			public function addFileFromString(...$args): object {
				$this->added[] = $args;
				return new class(count($this->added) + 40) {
					/** @param integer $id The id. */
					public function __construct(private int $id) {
					}

					/** @return integer */
					public function getId(): int {
						return $this->id;
					}
				};
			}
		};

		return [$accountService, $drafts, $attachments];
	}//end services()

	/**
	 * The handoff, building a plain draft row.
	 *
	 * @return MailDraftHandoff
	 */
	private static function handoff(): MailDraftHandoff {
		return new MailDraftHandoff(
			draftRow: static function (int $accountId, array $message): object {
				$row = new stdClass();
				$row->accountId = $accountId;
				$row->subject   = ($message['subject'] ?? '');
				return $row;
			},
			logger: new NullLogger()
		);
	}//end handoff()

	/**
	 * The documents become the person's Mail attachments on the draft, which lands in the Drafts folder.
	 *
	 * @return void
	 */
	public function testTheDocumentsRideOnTheDraftInTheDraftsFolder(): void {
		$services = self::services([self::account(5, 'handler@gemeente.nl', 31)]);
		$result   = self::handoff()->save(
			userId: 'handler',
			message: [
				'to' => ['burger@example.test'],
				'subject' => 'Uw besluit',
				'attachments' => [
					['name' => 'besluit.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF'],
					['name' => 'kaart.png', 'mimeType' => 'image/png', 'content' => 'PNG'],
				],
			],
			services: $services
		);

		$this->assertSame(['state' => MailDraftHandoff::STATE_DRAFTED, 'accountId' => 5, 'draftsMailboxId' => 31], $result);
		[$accounts, $drafts, $attachments] = $services;
		$this->assertSame(['handler', 'besluit.pdf', 'application/pdf', '%PDF', null, 'attachment'], $attachments->added[0]);
		$this->assertSame('kaart.png', $attachments->added[1][1]);
		$saved = $drafts->saved[0];
		$this->assertSame(5, $saved[1]->accountId);
		$this->assertSame([['label' => 'burger@example.test', 'email' => 'burger@example.test']], $saved[2]);
		$this->assertSame([['type' => 'local', 'id' => 41], ['type' => 'local', 'id' => 42]], $saved[5]);
		$this->assertCount(1, $drafts->moved);
	}//end testTheDocumentsRideOnTheDraftInTheDraftsFolder()

	/**
	 * The account with the preferred address wins over the first one.
	 *
	 * @return void
	 */
	public function testThePreferredAccountIsUsed(): void {
		$services = self::services([self::account(5, 'prive@example.test', 31), self::account(6, 'Zaken@gemeente.nl', 62)]);
		$result   = self::handoff()->save(userId: 'handler', message: ['account' => 'zaken@gemeente.nl'], services: $services);

		$this->assertSame(6, $result['accountId']);
		$this->assertSame(62, $result['draftsMailboxId']);
	}//end testThePreferredAccountIsUsed()

	/**
	 * No account: nothing saved.
	 *
	 * @return void
	 */
	public function testWithoutAnAccountNothingIsSaved(): void {
		$services = self::services([]);
		$result   = self::handoff()->save(userId: 'handler', message: ['subject' => 'x'], services: $services);

		$this->assertSame(MailDraftHandoff::STATE_NO_ACCOUNT, $result['state']);
		$this->assertSame([], $services[1]->saved);
	}//end testWithoutAnAccountNothingIsSaved()

	/**
	 * A Drafts folder that cannot take it now leaves the draft saved in Mail, said as such.
	 *
	 * @return void
	 */
	public function testAFailedMoveIsReportedAsSaved(): void {
		$services = self::services([self::account(5, 'handler@gemeente.nl', null)], moveFails: true);
		$result   = self::handoff()->save(userId: 'handler', message: ['subject' => 'x'], services: $services);

		$this->assertSame(MailDraftHandoff::STATE_SAVED, $result['state']);
		$this->assertNull($result['draftsMailboxId']);
		$this->assertCount(1, $services[1]->saved);
	}//end testAFailedMoveIsReportedAsSaved()
	/**
	 * A Mail account whose entity is missing has no Drafts folder to name; the draft is still made.
	 *
	 * @return void
	 */
	public function testAnAccountWithoutItsEntityNamesNoDraftsFolder(): void {
		$account  = new class {
			/** @return integer */
			public function getId(): int {
				return 8;
			}

			/** @return string */
			public function getEmail(): string {
				return 'handler@gemeente.nl';
			}

			/** @return null */
			public function getMailAccount(): mixed {
				return null;
			}
		};
		$services = self::services([$account]);
		$result   = self::handoff()->save(userId: 'handler', message: ['subject' => 'x'], services: $services);

		$this->assertSame(['state' => MailDraftHandoff::STATE_DRAFTED, 'accountId' => 8, 'draftsMailboxId' => null], $result);
		$this->assertCount(1, $services[1]->moved);
	}//end testAnAccountWithoutItsEntityNamesNoDraftsFolder()
}//end class
