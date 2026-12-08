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

/**
 * Who owns a party: integriq's answer with `sourceOwned`, or `local` without integriq.
 *
 * @covers \OCA\Dossiq\Service\Registry\PartyOwnership
 * @uses \OCA\Dossiq\Support\FleetAppId
 * @spec openspec/changes/party-ownership-from-integriq/specs/party-pages/spec.md
 */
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
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => $installed === true && $app === 'integriq'
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($read): object {
				if ($read === null || str_ends_with($id, PartyOwnership::READ) === false) {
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
		$answer = $this->ownership(installed: false)->forObject('p-1');

		self::assertSame('local', $answer['mode']);
		self::assertFalse($answer['sourceOwned']);
		self::assertSame('integriq-not-installed', $answer['reason']);
	}//end testWithoutIntegriqThePartyIsLocal()

	/**
	 * Integriq without the ownership read answers local with its own reason.
	 *
	 * @return void
	 */
	public function testIntegriqWithoutTheReadAnswersLocal(): void {
		$answer = $this->ownership(installed: true)->forObject('p-1');

		self::assertFalse($answer['sourceOwned']);
		self::assertSame('ownership-read-missing', $answer['reason']);
	}//end testIntegriqWithoutTheReadAnswersLocal()

	/**
	 * Both source modes count as source-owned; integriq's facts pass through.
	 *
	 * @return void
	 */
	public function testSourceModesAreSourceOwned(): void {
		foreach (['source', 'source with local additions'] as $mode) {
			$read   = $this->read(['mode' => $mode, 'source' => 'BRP', 'synchronization' => ['id' => 's-1', 'name' => 'BRP personen']]);
			$answer = $this->ownership(installed: true, read: $read)->forObject('p-1');

			self::assertTrue($answer['sourceOwned'], $mode);
			self::assertSame('BRP', $answer['source']);
			self::assertSame('BRP personen', $answer['synchronization']['name']);
			self::assertSame(['p-1'], $read->asked);
		}
	}//end testSourceModesAreSourceOwned()

	/**
	 * A local answer from integriq is not source-owned.
	 *
	 * @return void
	 */
	public function testIntegriqLocalIsNotSourceOwned(): void {
		$answer = $this->ownership(installed: true, read: $this->read(['mode' => 'local']))->forObject('p-1');

		self::assertSame('local', $answer['mode']);
		self::assertFalse($answer['sourceOwned']);
	}//end testIntegriqLocalIsNotSourceOwned()

	/**
	 * An answer without a mode is read as local, never as source-owned.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutAModeIsLocal(): void {
		$answer = $this->ownership(installed: true, read: $this->read(['source' => 'BRP']))->forObject('p-1');

		self::assertFalse($answer['sourceOwned']);
		self::assertSame('ownership-answer-unreadable', $answer['reason']);
	}//end testAnAnswerWithoutAModeIsLocal()
}//end class
