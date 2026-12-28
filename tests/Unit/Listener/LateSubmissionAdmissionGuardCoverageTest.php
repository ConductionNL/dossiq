<?php

/**
 * LateSubmissionAdmissionGuard unreadable payload test.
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A payload that cannot be read lets the write through and says why at debug level.
 */
#[CoversClass(\OCA\Dossiq\Listener\LateSubmissionAdmissionGuard::class)]
class LateSubmissionAdmissionGuardCoverageTest extends TestCase {

	/**
	 * An unreadable new object is logged and the write is not stopped.
	 *
	 * @return void
	 */
	public function testAnUnreadablePayloadLetsTheWriteThrough(): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willThrowException(new RuntimeException('corrupt object'));
		$event = new ObjectUpdatingEvent($entity);

		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->expects($this->never())->method('getConfigValue');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with('Dossiq: late submission check could not read the payload: corrupt object');

		(new LateSubmissionAdmissionGuard(settingsService: $settings, l10n: $this->createMock(originalClassName: IL10N::class), logger: $logger))
			->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
	}//end testAnUnreadablePayloadLetsTheWriteThrough()
}//end class
