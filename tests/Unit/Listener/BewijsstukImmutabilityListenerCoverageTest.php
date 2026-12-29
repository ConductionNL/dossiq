<?php

/**
 * BewijsstukImmutabilityListener unreadable-payload test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 * @spec openspec/specs/subsidieverlening-keten/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\BewijsstukImmutabilityListener;
use OCA\Dossiq\Kernel\Contracts\BewijsstukServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\BewijsstukImmutabilityListener::class)]
class BewijsstukImmutabilityListenerCoverageTest extends TestCase {

	/**
	 * An object whose payload cannot be read is let through, with a debug line.
	 *
	 * @return void
	 */
	public function testUnreadablePayloadIsLetThrough(): void {
		$entity = new class extends ObjectEntity {
			/**
			 * Fails.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function jsonSerialize(): array {
				throw new RuntimeException('corrupt payload');
			}//end jsonSerialize()
		};
		$service = $this->createMock(originalClassName: BewijsstukServiceInterface::class);
		$service->expects($this->never())->method('assertMutable');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Dossiq: bewijsstuk immutability listener could not read the stored payload: corrupt payload');

		$event = new ObjectDeletingEvent($entity);
		(new BewijsstukImmutabilityListener(
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			bewijsstukService: $service,
			logger: $logger,
		))->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
		$this->assertSame(expected: [], actual: $event->getErrors());
	}//end testUnreadablePayloadIsLetThrough()
}//end class
