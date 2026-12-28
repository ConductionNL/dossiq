<?php

/**
 * LocationBagValidationListener unreadable-payload test.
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
 * @spec openspec/specs/bag-location-save-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\LocationBagValidationListener;
use OCA\Dossiq\Kernel\Contracts\BagObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\IntegrationModeInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\IL10N;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\LocationBagValidationListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
class LocationBagValidationListenerCoverageTest extends TestCase {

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
		$reader = $this->createMock(originalClassName: BagObjectReaderInterface::class);
		$reader->expects($this->never())->method('read');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Dossiq: location BAG validation could not read the object payload: corrupt payload');

		$event = new ObjectCreatingEvent($entity);
		(new LocationBagValidationListener(
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			integrationMode: $this->createMock(originalClassName: IntegrationModeInterface::class),
			bagReader: $reader,
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $logger,
		))->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
		$this->assertSame(expected: [], actual: $event->getErrors());
	}//end testUnreadablePayloadIsLetThrough()
}//end class
