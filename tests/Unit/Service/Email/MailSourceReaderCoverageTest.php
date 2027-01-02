<?php

/**
 * MailSourceReader coverage tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\MailSourceReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Reading a message source through Mail 4's and Mail 5's getSource() forms.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Email\MailSourceReader::class)]
class MailSourceReaderCoverageTest extends TestCase {

	/**
	 * A Mail 5 manager: getSource() takes the IMAP client first and records its arguments.
	 *
	 * @return object
	 */
	private function clientManager(): object {
		return new class {
			/**
			 * The arguments of the last call.
			 *
			 * @var array<int, mixed>
			 */
			public array $calls = [];

			/**
			 * Whether getSource() throws.
			 *
			 * @var boolean
			 */
			public bool $fail = false;

			/**
			 * Read a source.
			 *
			 * @param object  $client  The IMAP client.
			 * @param object  $account The account.
			 * @param string  $mailbox The folder.
			 * @param integer $uid     The uid.
			 *
			 * @return string
			 */
			public function getSource(object $client, object $account, string $mailbox, int $uid): string {
				$this->calls = [$client, $account, $mailbox, $uid];
				if ($this->fail === true) {
					throw new RuntimeException('imap down');
				}

				return 'raw-source';
			}//end getSource()
		};
	}//end clientManager()

	/**
	 * A client factory handing out the given client.
	 *
	 * @param object $client The client.
	 *
	 * @return object
	 */
	private function factory(object $client): object {
		return new class($client) {
			/**
			 * The account the client was asked for.
			 *
			 * @var object|null
			 */
			public ?object $account = null;

			/**
			 * Constructor.
			 *
			 * @param object $client The client.
			 */
			public function __construct(private object $client) {
			}//end __construct()

			/**
			 * The client.
			 *
			 * @param object $account The account.
			 *
			 * @return object
			 */
			public function getClient(object $account): object {
				$this->account = $account;
				return $this->client;
			}//end getClient()
		};
	}//end factory()

	/**
	 * A client that counts its logouts.
	 *
	 * @return object
	 */
	private function loggingClient(): object {
		return new class {
			/**
			 * The logout count.
			 *
			 * @var integer
			 */
			public int $logouts = 0;

			/**
			 * Log out.
			 *
			 * @return void
			 */
			public function logout(): void {
				$this->logouts++;
			}//end logout()
		};
	}//end loggingClient()

	/**
	 * Mail 5 without a client factory answers an empty source.
	 *
	 * @return void
	 */
	public function testMissingFactoryAnswersEmptySource(): void {
		$manager = $this->clientManager();

		$result = (new MailSourceReader())->read(
			['manager' => $manager, 'clientFactory' => static fn () => null, 'account' => new stdClass()],
			['mailbox' => 'INBOX', 'uid' => 4]
		);

		$this->assertSame(expected: '', actual: $result);
		$this->assertSame(expected: [], actual: $manager->calls);
	}//end testMissingFactoryAnswersEmptySource()

	/**
	 * A factory without getClient() also answers an empty source.
	 *
	 * @return void
	 */
	public function testFactoryWithoutGetClientAnswersEmptySource(): void {
		$manager = $this->clientManager();

		$result = (new MailSourceReader())->read(
			['manager' => $manager, 'clientFactory' => static fn () => new stdClass(), 'account' => new stdClass()],
			['mailbox' => 'INBOX', 'uid' => 4]
		);

		$this->assertSame(expected: '', actual: $result);
		$this->assertSame(expected: [], actual: $manager->calls);
	}//end testFactoryWithoutGetClientAnswersEmptySource()

	/**
	 * Mail 5 reads through the account's client and logs it out afterwards.
	 *
	 * @return void
	 */
	public function testClientIsOpenedPassedAndLoggedOut(): void {
		$manager = $this->clientManager();
		$client  = $this->loggingClient();
		$factory = $this->factory(client: $client);
		$account = new stdClass();

		$result = (new MailSourceReader())->read(
			['manager' => $manager, 'clientFactory' => static fn () => $factory, 'account' => $account],
			['mailbox' => 'Archive', 'uid' => 17]
		);

		$this->assertSame(expected: 'raw-source', actual: $result);
		$this->assertSame(expected: [$client, $account, 'Archive', 17], actual: $manager->calls);
		$this->assertSame(expected: $account, actual: $factory->account);
		$this->assertSame(expected: 1, actual: $client->logouts);
	}//end testClientIsOpenedPassedAndLoggedOut()

	/**
	 * The client is logged out even when reading fails, and the failure propagates.
	 *
	 * @return void
	 */
	public function testClientIsLoggedOutWhenReadingFails(): void {
		$manager       = $this->clientManager();
		$manager->fail = true;
		$client        = $this->loggingClient();
		$factory       = $this->factory(client: $client);

		try {
			(new MailSourceReader())->read(
				['manager' => $manager, 'clientFactory' => static fn () => $factory, 'account' => new stdClass()],
				['mailbox' => 'INBOX', 'uid' => 1]
			);
			$this->fail(message: 'The read failure should propagate.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'imap down', actual: $e->getMessage());
		}

		$this->assertSame(expected: 1, actual: $client->logouts);
	}//end testClientIsLoggedOutWhenReadingFails()

	/**
	 * A client without logout() is simply not logged out.
	 *
	 * @return void
	 */
	public function testClientWithoutLogoutIsLeftAlone(): void {
		$manager = $this->clientManager();
		$client  = new stdClass();

		$result = (new MailSourceReader())->read(
			['manager' => $manager, 'clientFactory' => fn () => $this->factory(client: $client), 'account' => new stdClass()],
			['mailbox' => 'INBOX', 'uid' => 2]
		);

		$this->assertSame(expected: 'raw-source', actual: $result);
		$this->assertSame(expected: $client, actual: $manager->calls[0]);
	}//end testClientWithoutLogoutIsLeftAlone()
}//end class
