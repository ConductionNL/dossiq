<?php

/**
 * OpenRegisterBridge party role service resolution tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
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
 * @spec openspec/specs/roles-decisions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Settings\OpenRegisterBridge::class)]
class OpenRegisterBridgeCoverageTest extends TestCase {

	/**
	 * The container id of the party role service.
	 *
	 * @var string
	 */
	private const PARTY_ROLE = 'OCA\OpenRegister\Service\Party\PartyRoleServiceInterface';

	/**
	 * App manager mock.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * Container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Bridge under test.
	 *
	 * @var OpenRegisterBridge
	 */
	private OpenRegisterBridge $bridge;

	/**
	 * Builds the bridge with OpenRegister installed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appManager = $this->createMock(originalClassName: IAppManager::class);
		$this->container  = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);
		$this->bridge     = new OpenRegisterBridge(appManager: $this->appManager, container: $this->container, logger: $this->logger);
	}//end setUp()

	/**
	 * With OpenRegister installed the party role service is resolved by its interface id.
	 *
	 * @return void
	 */
	public function testPartyRoleServiceResolves(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(true);
		$service = new stdClass();
		$this->container->expects($this->once())->method('get')->with(self::PARTY_ROLE)->willReturn($service);
		$this->logger->expects($this->never())->method('error');

		$this->assertSame(expected: $service, actual: $this->bridge->partyRoleService());
	}//end testPartyRoleServiceResolves()

	/**
	 * A failing resolution is logged and answers null.
	 *
	 * @return void
	 */
	public function testPartyRoleServiceFailureIsLogged(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('no such service'));
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: Could not access OpenRegister PartyRoleService',
			['exception' => 'no such service']
		);

		$this->assertNull(actual: $this->bridge->partyRoleService());
	}//end testPartyRoleServiceFailureIsLogged()

	/**
	 * Without OpenRegister the container is never asked.
	 *
	 * @return void
	 */
	public function testPartyRoleServiceWithoutOpenRegister(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->container->expects($this->never())->method('get');

		$this->assertNull(actual: $this->bridge->partyRoleService());
	}//end testPartyRoleServiceWithoutOpenRegister()
}//end class
