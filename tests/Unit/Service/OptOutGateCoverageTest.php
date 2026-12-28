<?php

/**
 * OptOutGate unreadable-switch test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/case-message-opt-out/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\OptOutGate;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A switch that cannot be read leaves the check on, so the gate still asks.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\OptOutGate::class)]
#[UsesClass(\OCA\Dossiq\Service\OptOutQuestion::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class OptOutGateCoverageTest extends TestCase {

	/**
	 * An unreadable switch is read as on: the check runs and fails closed without integriq.
	 *
	 * @return void
	 */
	public function testUnreadableSwitchKeepsTheCheckOn(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willThrowException(new RuntimeException('config table missing'));
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains(string: 'integriq could not say'), $this->anything());

		$gate = new OptOutGate(dispatcher: $dispatcher, appConfig: $appConfig, logger: $logger, eventRelative: 'Event\\NoSuchDecisionEvent');
		$decision = $gate->ask(recipient: 'burger@example.nl', category: 'case-update', caseRef: 'case-1');

		$this->assertSame(expected: OptOutGate::CODE_UNAVAILABLE, actual: $decision['code']);
		$this->assertFalse(condition: $decision['send']);
	}//end testUnreadableSwitchKeepsTheCheckOn()
}//end class
