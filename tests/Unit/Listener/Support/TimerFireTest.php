<?php

/**
 * TimerFire Unit Tests.
 *
 * Pins which timer firings belong to a dossiq source, what counts as a breach rung, and how a run under the service account reports failure.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Support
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

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Listener\Support\TimerFire;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Service\Flow\Timer\EscalationNotice;
use OCA\OpenRegister\Service\Flow\Timer\TimerFiring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for TimerFire.
 */
#[CoversClass(\OCA\Dossiq\Listener\Support\TimerFire::class)]
class TimerFireTest extends TestCase {

	/**
	 * A fired-timer event.
	 *
	 * @param string     $appId    The timer's app.
	 * @param array|null $metadata The timer metadata.
	 * @param string|null $rung    The rung key.
	 *
	 * @return FlowTimerFiredEvent
	 */
	private function event(string $appId, ?array $metadata, ?string $rung = null): FlowTimerFiredEvent {
		$timer = new FlowTimer();
		$timer->setAppId($appId);
		$timer->setMetadata($metadata);

		return new FlowTimerFiredEvent(
			timer: $timer,
			firing: new TimerFiring(kind: FlowTimerFiredEvent::KIND_RUNG, transition: 'escalation:' . (string)$rung, rungKey: $rung),
			notice: new EscalationNotice(recipients: [], priority: null, message: 'Reminder')
		);
	}//end event()

	/**
	 * Only a dossiq timer from the asked source yields its metadata.
	 *
	 * @return void
	 */
	public function testMetadataOnlyForADossiqTimerFromTheSource(): void {
		$meta = ['source' => 'termijn', 'caseId' => 'case-1'];

		$fire = new TimerFire();
		$this->assertSame(
			expected: $meta,
			actual: $fire->metadataFrom(event: $this->event(appId: 'dossiq', metadata: $meta), source: 'termijn')
		);
		$this->assertNull(actual: (new TimerFire())->metadataFrom(event: $this->event(appId: 'dossiq', metadata: $meta), source: 'advice'));
		$this->assertNull(actual: (new TimerFire())->metadataFrom(event: $this->event(appId: 'pipelinq', metadata: $meta), source: 'termijn'));
		$this->assertNull(actual: (new TimerFire())->metadataFrom(event: $this->event(appId: 'dossiq', metadata: null), source: 'termijn'));
	}//end testMetadataOnlyForADossiqTimerFromTheSource()

	/**
	 * A breach is a rung key starting with slaBreached:, nothing else.
	 *
	 * @return void
	 */
	public function testABreachIsAnSlaBreachedRung(): void {
		$this->assertTrue(condition: (new TimerFire())->isBreach(event: $this->event(appId: 'dossiq', metadata: [], rung: 'slaBreached:intake')));
		$this->assertFalse(condition: (new TimerFire())->isBreach(event: $this->event(appId: 'dossiq', metadata: [], rung: 'reminder:intake')));
		$this->assertFalse(condition: (new TimerFire())->isBreach(event: $this->event(appId: 'dossiq', metadata: [], rung: 'xslaBreached:intake')));
		$this->assertFalse(condition: (new TimerFire())->isBreach(event: $this->event(appId: 'dossiq', metadata: [], rung: null)));
	}//end testABreachIsAnSlaBreachedRung()

	/**
	 * The operation runs under the account; success and an unavailable account
	 * both report no error, any other failure is handed back.
	 *
	 * @return void
	 */
	public function testRunAsAccountReportsOnlyRealFailures(): void {
		$ran = false;
		$operation = static function () use (&$ran): void {
			$ran = true;
		};

		$working = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$working->expects($this->once())->method('runAsWhenNobodyIsSignedIn')->with($operation)
			->willReturnCallback(static fn (callable $op): mixed => $op());
		$this->assertNull(actual: (new TimerFire())->runAsAccount(account: $working, operation: $operation));
		$this->assertTrue(condition: $ran);

		$unavailable = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$unavailable->method('runAsWhenNobodyIsSignedIn')->willThrowException(new ServiceAccountUnavailableException(message: 'none'));
		$this->assertNull(actual: (new TimerFire())->runAsAccount(account: $unavailable, operation: $operation));

		$failure = new RuntimeException('db down');
		$failing = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$failing->method('runAsWhenNobodyIsSignedIn')->willThrowException($failure);
		$this->assertSame(expected: $failure, actual: (new TimerFire())->runAsAccount(account: $failing, operation: $operation));
	}//end testRunAsAccountReportsOnlyRealFailures()

	/**
	 * The three readings are instance methods, so no listener reaches them statically.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheReadingsAreInstanceMethods(): void {
		foreach (['metadataFrom', 'isBreach', 'runAsAccount'] as $method) {
			$reflection = new \ReflectionMethod(objectOrMethod: TimerFire::class, method: $method);
			$this->assertFalse(condition: $reflection->isStatic(), message: $method.' is static');
		}
	}//end testTheReadingsAreInstanceMethods()
}//end class
