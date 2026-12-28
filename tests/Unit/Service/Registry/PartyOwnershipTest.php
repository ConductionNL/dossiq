<?php

/**
 * Unit tests for PartyOwnership.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Registry
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Registry;

use OCA\Dossiq\Service\Registry\PartyOwnership;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Who owns a party: integriq's answer with `sourceOwned`, or `local` without integriq.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-a-party-says-which-source-owns-it-and-a-source-owned-party-offers-no-plain-delete
 */
#[CoversClass(\OCA\Dossiq\Service\Registry\PartyOwnership::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class PartyOwnershipTest extends TestCase {

	/**
	 * Build the read.
	 *
	 * @param bool        $installed Whether integriq is installed.
	 * @param object|null $read      Integriq's ownership read, when registered.
	 *
	 * @return PartyOwnership The read.
	 */
	private function ownership(bool $installed, ?object $read = null): PartyOwnership {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => $installed === true && $app === 'integriq'
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($read): object {
				if ($read === null || str_ends_with(haystack: $id, needle: PartyOwnership::READ) === false) {
					throw new RuntimeException('no ' . $id);
				}

				return $read;
			}
		);

		return new PartyOwnership(container: $container, appManager: $appManager);
	}//end ownership()

	/**
	 * Integriq's read answering one mode.
	 *
	 * @param array<string, mixed> $answer The state's toArray().
	 *
	 * @return object The read.
	 */
	private function read(array $answer): object {
		$state = new class ($answer) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $answer The answer.
			 */
			public function __construct(private readonly array $answer) {
			}//end __construct()

			/**
			 * The answer.
			 *
			 * @return array<string, mixed> The answer.
			 */
			public function toArray(): array {
				return $this->answer;
			}//end toArray()
		};

		return new class ($state) {
			/**
			 * Ids asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param object $state The state to answer.
			 */
			public function __construct(private readonly object $state) {
			}//end __construct()

			/**
			 * The state for an object.
			 *
			 * @param string $id The object id.
			 *
			 * @return object The state.
			 */
			public function forObject(string $id): object {
				$this->asked[] = $id;
				return $this->state;
			}//end forObject()
		};
	}//end read()

	/**
	 * Without integriq the party is local and integriq is not asked.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqThePartyIsLocal(): void {
		$answer = $this->ownership(installed: false)->forObject(id: 'p-1');

		self::assertSame(expected: 'local', actual: $answer['mode']);
		self::assertFalse(condition: $answer['sourceOwned']);
		self::assertSame(expected: 'integriq-not-installed', actual: $answer['reason']);
	}//end testWithoutIntegriqThePartyIsLocal()

	/**
	 * Integriq without the ownership read answers local with its own reason.
	 *
	 * @return void
	 */
	public function testIntegriqWithoutTheReadAnswersLocal(): void {
		$answer = $this->ownership(installed: true)->forObject(id: 'p-1');

		self::assertFalse(condition: $answer['sourceOwned']);
		self::assertSame(expected: 'ownership-read-missing', actual: $answer['reason']);
	}//end testIntegriqWithoutTheReadAnswersLocal()

	/**
	 * Both source modes count as source-owned; integriq's facts pass through.
	 *
	 * @return void
	 */
	public function testSourceModesAreSourceOwned(): void {
		foreach (['source', 'source with local additions'] as $mode) {
			$read   = $this->read(answer: ['mode' => $mode, 'source' => 'BRP', 'synchronization' => ['id' => 's-1', 'name' => 'BRP personen']]);
			$answer = $this->ownership(installed: true, read: $read)->forObject(id: 'p-1');

			self::assertTrue(condition: $answer['sourceOwned'], message: $mode);
			self::assertSame(expected: 'BRP', actual: $answer['source']);
			self::assertSame(expected: 'BRP personen', actual: $answer['synchronization']['name']);
			self::assertSame(expected: ['p-1'], actual: $read->asked);
		}
	}//end testSourceModesAreSourceOwned()

	/**
	 * A local answer from integriq is not source-owned.
	 *
	 * @return void
	 */
	public function testIntegriqLocalIsNotSourceOwned(): void {
		$answer = $this->ownership(installed: true, read: $this->read(answer: ['mode' => 'local']))->forObject(id: 'p-1');

		self::assertSame(expected: 'local', actual: $answer['mode']);
		self::assertFalse(condition: $answer['sourceOwned']);
	}//end testIntegriqLocalIsNotSourceOwned()

	/**
	 * An answer without a mode is read as local, never as source-owned.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutAModeIsLocal(): void {
		$answer = $this->ownership(installed: true, read: $this->read(answer: ['source' => 'BRP']))->forObject(id: 'p-1');

		self::assertFalse(condition: $answer['sourceOwned']);
		self::assertSame(expected: 'ownership-answer-unreadable', actual: $answer['reason']);
	}//end testAnAnswerWithoutAModeIsLocal()
}//end class
