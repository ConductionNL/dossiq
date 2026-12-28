<?php

/**
 * PagesSeenGuard unreadable-object test.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\PagesSeenInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\PagesSeenGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An assessment whose fields cannot be read.
 */
#[CoversClass(\OCA\Dossiq\Listener\PagesSeenGuard::class)]
class PagesSeenGuardCoverageTest extends TestCase {

	/**
	 * Unreadable fields are logged at debug level and read as no verdict, so nothing is refused.
	 *
	 * @return void
	 */
	public function testUnreadableFieldsReadAsNoVerdict(): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('getSchema')->willReturn('wooAssessment');
		$entity->method('getObject')->willThrowException(new RuntimeException('corrupt json'));
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturn('wooAssessment');
		$pagesSeen = $this->createMock(originalClassName: PagesSeenInterface::class);
		$pagesSeen->expects($this->never())->method('unseenFor');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Dossiq: the pages-seen guard could not read an object: corrupt json');
		$event = new ObjectCreatingEvent($entity);

		(new PagesSeenGuard(settingsService: $settings, pagesSeen: $pagesSeen, logger: $logger))->handle(event: $event);

		$this->assertFalse(condition: $event->isPropagationStopped());
	}//end testUnreadableFieldsReadAsNoVerdict()
}//end class
