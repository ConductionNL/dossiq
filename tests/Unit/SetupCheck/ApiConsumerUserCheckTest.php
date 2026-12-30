<?php

/**
 * Unit tests for ApiConsumerUserCheck: the setup check passes when every
 * OpenRegister API consumer runs as an enabled Nextcloud user, and otherwise
 * names each consumer without one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\SetupCheck;

use OCA\Dossiq\SetupCheck\ApiConsumerUserCheck;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\SetupCheck\SetupResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\SetupCheck\ApiConsumerUserCheck::class)]
#[UsesClass(\OCA\Dossiq\SetupCheck\SetupOutcome::class)]
class ApiConsumerUserCheckTest extends TestCase {

	private const THEIR = 'Their ZGW calls read OpenRegister without a signed-in user, and see nothing once OpenRegister lets only signed-in callers read by default. Link an enabled user to each one on the OpenRegister API keys screen.';

	/**
	 * @param array<int, object>|null $consumers Null when OpenRegister cannot be asked.
	 */
	private function check(?array $consumers): ApiConsumerUserCheck {
		$container = $this->createMock(ContainerInterface::class);
		if ($consumers === null) {
			$container->method('get')->willThrowException(new RuntimeException('no OpenRegister'));
		} else {
			$mapper = new class($consumers) {
				public function __construct(private array $rows) {
				}

				public function findAll(): array {
					return $this->rows;
				}
			};
			$container->method('get')->with('OCA\OpenRegister\Db\ConsumerMapper')->willReturn($mapper);
		}

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $id): ?IUser {
			if ($id === 'ghost') {
				return null;
			}

			$user = $this->createMock(IUser::class);
			$user->method('isEnabled')->willReturn($id !== 'gone');
			return $user;
		});

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		return new ApiConsumerUserCheck($container, $users, $l10n);
	}//end check()

	private static function consumer(int $id, ?string $name, ?string $userId): object {
		return new class($id, $name, $userId) {
			public function __construct(private int $id, private ?string $name, private ?string $userId) {
			}

			public function getId(): int {
				return $this->id;
			}

			public function getName(): ?string {
				return $this->name;
			}

			public function getUserId(): ?string {
				return $this->userId;
			}
		};
	}//end consumer()

	public function testEveryConsumerWithAnEnabledUserPasses(): void {
		$result = $this->check([self::consumer(1, 'Zaakportaal', 'portal-bot')])->run();

		$this->assertSame(SetupResult::SUCCESS, $result->getSeverity());
		$this->assertSame('Every OpenRegister API consumer runs as a Nextcloud user.', $result->getDescription());
	}//end testEveryConsumerWithAnEnabledUserPasses()

	public function testNoConsumersPasses(): void {
		$this->assertSame(SetupResult::SUCCESS, $this->check([])->run()->getSeverity());
	}//end testNoConsumersPasses()

	public function testEachConsumerWithoutAUsableUserIsNamed(): void {
		$result = $this->check([
			self::consumer(1, 'Zaakportaal', 'portal-bot'),
			self::consumer(2, 'Zonder', null),
			self::consumer(3, 'Leeg', ''),
			self::consumer(4, 'Onbekend', 'ghost'),
			self::consumer(5, 'Uit', 'gone'),
			self::consumer(6, null, null),
		])->run();

		$this->assertSame(SetupResult::WARNING, $result->getSeverity());
		$this->assertSame(
			'These API consumers have no usable Nextcloud user: Zonder, Leeg, Onbekend, Uit, 6. ' . self::THEIR,
			$result->getDescription()
		);
	}//end testEachConsumerWithoutAUsableUserIsNamed()

	public function testConsumersThatCannotBeReadWarn(): void {
		$result = $this->check(null)->run();

		$this->assertSame(SetupResult::WARNING, $result->getSeverity());
		$this->assertSame('The OpenRegister API consumers could not be read.', $result->getDescription());
	}//end testConsumersThatCannotBeReadWarn()
	public function testItIsNamedAndFiledUnderSecurity(): void {
		$check = $this->check([]);

		$this->assertSame('Dossiq API consumers', $check->getName());
		$this->assertSame('security', $check->getCategory());
	}//end testItIsNamedAndFiledUnderSecurity()
}//end class
