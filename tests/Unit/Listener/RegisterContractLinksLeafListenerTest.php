<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Listener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\RegisterContractLinksLeafListener;
use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The contract-links leaf reaches OpenRegister's catalogue with the id and render mode its JS half registers.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
class RegisterContractLinksLeafListenerTest extends TestCase {

	/**
	 * A listener whose label is its own source string.
	 *
	 * @param LoggerInterface|null $logger The logger; a silent mock by default.
	 *
	 * @return RegisterContractLinksLeafListener The listener.
	 */
	private function listener(?LoggerInterface $logger = null): RegisterContractLinksLeafListener {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new RegisterContractLinksLeafListener(
			l10n: $l10n,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}

	public function testItRegistersOneMountLeafWithoutAProvider(): void {
		$event = new RegisterLeafProvidersEvent();

		$this->listener()->handle($event);

		$leaves = $event->getLeaves();
		$this->assertCount(1, $leaves);
		$this->assertNull($leaves[0]['provider']);
		$descriptor = $leaves[0]['descriptor'];
		$this->assertInstanceOf(LeafDescriptor::class, $descriptor);
		$this->assertSame('dossiq-contract-links', $descriptor->getId());
		$this->assertSame('Outside links', $descriptor->getLabel());
		$this->assertSame('integriq', $descriptor->getRequiredApp());
		$this->assertSame(LeafDescriptor::RENDER_MODE_MOUNT, $descriptor->getRenderMode());
	}

	public function testTheLeafIdIsTheOneTheCasePageNames(): void {
		$this->assertSame('dossiq-contract-links', RegisterContractLinksLeafListener::LEAF_ID);
	}

	public function testAnotherEventRegistersNothing(): void {
		$event = $this->createMock(Event::class);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->listener($logger)->handle($event);

		$this->addToAssertionCount(1);
	}
}
