<?php

/**
 * PortalReportRevealedListener failure coverage tests.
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
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\PortalReportRevealedListener;
use OCA\Dossiq\Portal\PortalReportReveal;
use OCA\Dossiq\Portal\PortalReportRevealRecorder;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A reveal that cannot be written on the case is logged, not thrown.
 */
#[CoversClass(\OCA\Dossiq\Listener\PortalReportRevealedListener::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalReportReveal::class)]
class PortalReportRevealedListenerCoverageTest extends TestCase {

	/**
	 * The recorder's failure is logged with its message.
	 *
	 * @return void
	 */
	public function testFailingRecordIsLogged(): void {
		$recorder = $this->createMock(originalClassName: PortalReportRevealRecorder::class);
		$recorder->expects($this->once())->method('record')->with(
			$this->callback(
				callback: static fn (PortalReportReveal $reveal): bool => $reveal->reportId === 'r-1' && $reveal->revealedFields === ['name', 'phone']
			)
		)->willThrowException(new RuntimeException('case gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'PortalReportRevealedListener: a reveal could not be written on the case',
			['error' => 'case gone']
		);

		$event = new class extends Event {
			/**
			 * The report.
			 *
			 * @return string
			 */
			public function getReportId(): string {
				return 'r-1';
			}//end getReportId()

			/**
			 * The requester.
			 *
			 * @return string
			 */
			public function getRequestedBy(): string {
				return 'handler';
			}//end getRequestedBy()

			/**
			 * The custodian.
			 *
			 * @return string
			 */
			public function getCustodian(): string {
				return 'privacy-officer';
			}//end getCustodian()

			/**
			 * The motivation.
			 *
			 * @return string
			 */
			public function getMotivation(): string {
				return 'Follow-up call';
			}//end getMotivation()

			/**
			 * The fields.
			 *
			 * @return array<int, string>
			 */
			public function getRevealedFields(): array {
				return ['a' => 'name', 'b' => 'phone'];
			}//end getRevealedFields()

			/**
			 * When.
			 *
			 * @return string
			 */
			public function getOccurredAt(): string {
				return '2026-12-07T10:00:00Z';
			}//end getOccurredAt()
		};

		(new PortalReportRevealedListener(recorder: $recorder, logger: $logger))->handle(event: $event);
	}//end testFailingRecordIsLogged()
}//end class
