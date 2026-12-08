<?php

/**
 * Unit tests for PartyOwnershipController.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PartyOwnershipController;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCA\Dossiq\Service\Registry\PartyOwnership;
use OCP\App\IAppManager;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The ownership read answers only for a party the caller may read.
 *
 * @covers \OCA\Dossiq\Controller\PartyOwnershipController
 * @uses \OCA\Dossiq\Service\Registry\PartyOwnership
 * @uses \OCA\Dossiq\Support\FleetAppId
 * @spec openspec/changes/party-ownership-from-integriq/specs/party-pages/spec.md
 */
class PartyOwnershipControllerTest extends TestCase {

	/**
	 * Build the controller.
	 *
	 * @param bool        $caller   Whether a caller is signed in.
	 * @param bool        $readable Whether the caller may read the party.
	 * @param object|null $read     Integriq's ownership read; null means integriq is absent.
	 *
	 * @return PartyOwnershipController The controller.
	 */
	private function controller(bool $caller, bool $readable, ?object $read = null): PartyOwnershipController {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => $read !== null && $app === 'integriq'
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($read): object {
				if ($read === null) {
					throw new RuntimeException('no ' . $id);
				}

				return $read;
			}
		);

		$objects = $this->createMock(ReadableObjectsInterface::class);
		$objects->method('hasCaller')->willReturn($caller);
		$objects->method('findsAsCaller')->willReturn($readable);

		return new PartyOwnershipController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			ownership: new PartyOwnership(container: $container, appManager: $appManager),
			readable: $objects,
		);
	}//end controller()

	/**
	 * Integriq's read that throws.
	 *
	 * @return object The read.
	 */
	private function failingRead(): object {
		return new class {
			/**
			 * Fails.
			 *
			 * @param string $id The object id.
			 *
			 * @return object Never.
			 */
			public function forObject(string $id): object {
				throw new RuntimeException('register down for ' . $id);
			}//end forObject()
		};
	}//end failingRead()

	/**
	 * Without a caller nothing is answered.
	 *
	 * @return void
	 */
	public function testWithoutACallerIs401(): void {
		self::assertSame(401, $this->controller(caller: false, readable: true)->show('p-1')->getStatus());
	}//end testWithoutACallerIs401()

	/**
	 * Only party schemas are asked about.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIs400(): void {
		self::assertSame(400, $this->controller(caller: true, readable: true)->show('p-1', 'case')->getStatus());
	}//end testAnotherSchemaIs400()

	/**
	 * A party the caller may not read answers 404, never its owner.
	 *
	 * @return void
	 */
	public function testAnUnreadablePartyIs404(): void {
		$response = $this->controller(caller: true, readable: false)->show('p-1', 'kvkCompany');

		self::assertSame(404, $response->getStatus());
		self::assertArrayNotHasKey('mode', $response->getData());
	}//end testAnUnreadablePartyIs404()

	/**
	 * Without integriq a readable party is local, so the delete stays.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqAReadablePartyIsLocal(): void {
		$response = $this->controller(caller: true, readable: true)->show('p-1');

		self::assertSame(200, $response->getStatus());
		self::assertSame(false, $response->getData()['sourceOwned']);
	}//end testWithoutIntegriqAReadablePartyIsLocal()

	/**
	 * Integriq failing answers 503 rather than a guess.
	 *
	 * @return void
	 */
	public function testIntegriqFailingIs503(): void {
		self::assertSame(503, $this->controller(caller: true, readable: true, read: $this->failingRead())->show('p-1')->getStatus());
	}//end testIntegriqFailingIs503()
}//end class
