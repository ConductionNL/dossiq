<?php

/**
 * PortalClientWriteListener minimal-event test.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ApplicantPortalActsInterface;
use OCA\Dossiq\Listener\PortalClientWriteListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An event that names only the case and the act is recorded with no fields, moment or mandate.
 */
#[CoversClass(\OCA\Dossiq\Listener\PortalClientWriteListener::class)]
class PortalClientWriteListenerCoverageTest extends TestCase {

	/**
	 * The optional parts of an older event read as empty.
	 *
	 * @return void
	 */
	public function testAMinimalEventIsRecordedWithEmptyExtras(): void {
		$event = new class extends Event {
			/**
			 * The case.
			 *
			 * @return string
			 */
			public function getCaseId(): string {
				return 'case-1';
			}

			/**
			 * The act.
			 *
			 * @return string
			 */
			public function getAct(): string {
				return 'upload';
			}
		};
		$acts = $this->createMock(ApplicantPortalActsInterface::class);
		$acts->expects($this->once())->method('recordWrite')->with('case-1', ['act' => 'upload', 'fields' => [], 'occurredAt' => '', 'mandate' => []]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		(new PortalClientWriteListener(acts: $acts, logger: $logger))->handle(event: $event);
	}//end testAMinimalEventIsRecordedWithEmptyExtras()
}//end class
