<?php

/**
 * CallbackService Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Kcc
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Kcc;

use OCA\Dossiq\Service\Kcc\CallbackService;
use OCA\Dossiq\Service\Kcc\CallbackRetrySchedule;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for CallbackService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Kcc\CallbackService::class)]
#[UsesClass(\OCA\Dossiq\Service\Kcc\CallbackRetrySchedule::class)]
class CallbackServiceTest extends TestCase {

	private CallbackService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$settings = $this->createMock(SettingsService::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->service = new CallbackService($settings, new CallbackRetrySchedule(), $logger);
	}//end setUp()

	/**
	 * @return void
	 */
	public function testBuildPayloadRequiresPhone(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->service->buildPayload(['reason' => 'x'], 'agent1');
	}//end testBuildPayloadRequiresPhone()

	/**
	 * @return void
	 */
	public function testBuildPayloadDefaultsPreferredAgentToCaller(): void {
		$payload = $this->service->buildPayload(['customerPhone' => '+31612345678'], 'agent1');
		$this->assertSame('agent1', $payload['preferredAgent']);
		$this->assertSame('scheduled', $payload['status']);
		$this->assertSame(0, $payload['attemptCount']);
	}//end testBuildPayloadDefaultsPreferredAgentToCaller()

	/**
	 * @return void
	 */
	public function testBuildPayloadRejectsInvalidScheduledFor(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->service->buildPayload(
			['customerPhone' => '+31612345678', 'scheduledFor' => 'not-a-date'],
			'agent1'
		);
	}//end testBuildPayloadRejectsInvalidScheduledFor()

	/**
	 * A missed attempt increments the counter and sets a backoff retry time.
	 *
	 * @return void
	 */
	public function testApplyAttemptMissedSchedulesRetry(): void {
		$now = new \DateTimeImmutable('2026-05-21T14:30:00+00:00');
		$result = $this->service->applyAttempt(['attemptCount' => 0], false, $now);
		$this->assertSame(1, $result['attemptCount']);
		$this->assertSame('attempted', $result['status']);
		$this->assertNotNull($result['nextAttemptAt']);
	}//end testApplyAttemptMissedSchedulesRetry()

	/**
	 * A missed attempt at 14:30 is retried 30 minutes later, backing off per attempt made.
	 *
	 * @return void
	 */
	public function testAMissedAttemptIsRetriedAfterThePlannedBackoff(): void {
		$now = new \DateTimeImmutable('2026-05-21T14:30:00+00:00');

		$first = $this->service->applyAttempt(callback: ['attemptCount' => 0, 'status' => 'scheduled'], succeeded: false, now: $now);
		$this->assertSame(expected: 'attempted', actual: $first['status']);
		$this->assertSame(expected: 1, actual: $first['attemptCount']);
		$this->assertSame(expected: '2026-05-21T15:00:00+00:00', actual: $first['nextAttemptAt']);

		$second = $this->service->applyAttempt(callback: $first, succeeded: false, now: $now);
		$this->assertSame(expected: 'attempted', actual: $second['status']);
		$this->assertSame(expected: '2026-05-21T15:30:00+00:00', actual: $second['nextAttemptAt']);
	}//end testAMissedAttemptIsRetriedAfterThePlannedBackoff()

	/**
	 * A successful attempt completes the callback.
	 *
	 * @return void
	 */
	public function testApplyAttemptSuccessCompletes(): void {
		$result = $this->service->applyAttempt(['attemptCount' => 1], true);
		$this->assertSame(2, $result['attemptCount']);
		$this->assertSame('completed', $result['status']);
		$this->assertNull($result['nextAttemptAt']);
	}//end testApplyAttemptSuccessCompletes()

	/**
	 * After the maximum number of attempts the callback fails.
	 *
	 * @return void
	 */
	public function testApplyAttemptFailsAfterMaxAttempts(): void {
		// Already had 2 attempts; this third miss reaches MAX_ATTEMPTS (3).
		$result = $this->service->applyAttempt(['attemptCount' => 2], false);
		$this->assertSame(3, $result['attemptCount']);
		$this->assertSame('failed', $result['status']);
		$this->assertNull($result['nextAttemptAt']);
	}//end testApplyAttemptFailsAfterMaxAttempts()
}//end class
