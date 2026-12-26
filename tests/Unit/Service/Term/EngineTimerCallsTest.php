<?php

/**
 * Unit tests for EngineTimerCalls: every call dossiq makes on the engine's timers.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\EngineTimerCalls;
use OCA\Dossiq\Tests\Unit\Service\FlowTimerEngineFake;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The engine timer calls of a term, through EngineTimerCalls.
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class EngineTimerCallsTest extends TestCase {

	/**
	 * The engine the calls go to.
	 *
	 * @var FlowTimerEngineFake
	 */
	private FlowTimerEngineFake $engine;

	/**
	 * A fresh engine per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->engine = new FlowTimerEngineFake();
	}//end setUp()

	/**
	 * Calls over the engine, or over none.
	 *
	 * @param bool                 $withEngine Whether the engine resolves.
	 * @param LoggerInterface|null $logger     The logger.
	 *
	 * @return EngineTimerCalls The calls.
	 */
	private function calls(bool $withEngine = true, ?LoggerInterface $logger = null): EngineTimerCalls {
		$engine = null;
		if ($withEngine === true) {
			$engine = $this->engine;
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->with(TermTimerServiceInterface::ENGINE_CLASS)->willReturn($engine);

		return new EngineTimerCalls(settingsService: $settings, logger: ($logger ?? new NullLogger()));
	}//end calls()

	/**
	 * Arming answers the engine's uuid and passes the configuration as given.
	 *
	 * @return void
	 */
	public function testArmingAnswersTheEnginesUuid(): void {
		$uuid = $this->calls()->arm(config: ['purpose' => 'due'], term: ['kind' => 'beslistermijn', 'instance' => 'ti-1']);

		$this->assertSame(expected: 'timer-1', actual: $uuid);
		$this->assertSame(expected: ['purpose' => 'due'], actual: $this->engine->calls['arm'][0]['config']);
	}//end testArmingAnswersTheEnginesUuid()

	/**
	 * An armed timer is logged with its term kind, instance and uuid.
	 *
	 * @return void
	 */
	public function testAnArmedTimerIsLoggedWithItsTerm(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->anything(),
			['kind' => 'beslistermijn', 'instance' => 'ti-1', 'timer' => 'timer-1']
		);

		$this->calls(logger: $logger)->arm(config: [], term: ['kind' => 'beslistermijn', 'instance' => 'ti-1']);
	}//end testAnArmedTimerIsLoggedWithItsTerm()

	/**
	 * Suspend, resume, extend and cancel reach the engine with what they were given.
	 *
	 * @return void
	 */
	public function testTheLifecycleCallsReachTheEngine(): void {
		$until = new DateTimeImmutable(datetime: '2026-06-15');
		$calls = $this->calls();

		$this->assertTrue(condition: $calls->suspend(timerId: 'timer-1', reason: 'Aanvulling', until: $until));
		$this->assertTrue(condition: $calls->resume(timerId: 'timer-1', reason: 'Aangevuld'));
		$this->assertTrue(condition: $calls->extendBy(timerId: 'timer-1', days: 35, rationale: 'Verdaging', supervisor: false));
		$this->assertTrue(condition: $calls->extendBy(timerId: 'timer-1', days: 30, rationale: 'Lid 3', supervisor: true));
		$this->assertSame(expected: 2, actual: $calls->cancel(instanceId: 'ti-1', reason: 'Afgehandeld'));

		$this->assertSame(expected: 'Awb 4:5', actual: $this->engine->calls['suspend'][0]['basis']);
		$this->assertSame(expected: $until, actual: $this->engine->calls['suspend'][0]['until']);
		$this->assertSame(expected: 'timer-1', actual: $this->engine->calls['resume'][0]['uuid']);
		$this->assertSame(expected: 35, actual: $this->engine->calls['extend'][0]['amount']);
		$this->assertSame(expected: 'supervisor', actual: $this->engine->calls['extendWithOverride'][0]['actor']);
		$this->assertSame(expected: 'ti-1', actual: $this->engine->calls['cancelForSubject'][0]['subjectUuid']);
	}//end testTheLifecycleCallsReachTheEngine()

	/**
	 * Without a timer, without days, or without an engine nothing is called.
	 *
	 * @return void
	 */
	public function testNothingIsCalledWithoutATimerOrAnEngine(): void {
		$this->assertFalse(condition: $this->calls()->suspend(timerId: '', reason: 'x', until: null));
		$this->assertFalse(condition: $this->calls()->resume(timerId: '', reason: 'x'));
		$this->assertFalse(condition: $this->calls()->extendBy(timerId: 'timer-1', days: 0, rationale: 'x', supervisor: false));
		$this->assertSame(expected: 0, actual: $this->calls()->cancel(instanceId: '', reason: 'x'));
		$this->assertSame(expected: [], actual: $this->engine->calls);
		$this->assertNull(actual: $this->calls(withEngine: false)->arm(config: [], term: ['kind' => 'beslistermijn', 'instance' => 'ti-1']));
	}//end testNothingIsCalledWithoutATimerOrAnEngine()

	/**
	 * An absent engine is logged once, naming the engine, and every call
	 * answers as nothing done so the domain flow continues on case data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function testAnAbsentEngineIsLoggedOnceNamingIt(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('timer engine unavailable'),
			['engine' => TermTimerServiceInterface::ENGINE_CLASS]
		);
		$calls = $this->calls(withEngine: false, logger: $logger);

		$this->assertNull(actual: $calls->arm(config: [], term: ['kind' => 'beslistermijn', 'instance' => 'ti-1']));
		$this->assertFalse(condition: $calls->suspend(timerId: 'timer-1', reason: 'x', until: null));
		$this->assertFalse(condition: $calls->resume(timerId: 'timer-1', reason: 'x'));
		$this->assertSame(expected: 0, actual: $calls->cancel(instanceId: 'ti-1', reason: 'x'));
	}//end testAnAbsentEngineIsLoggedOnceNamingIt()

	/**
	 * A refusing engine is logged and answered as nothing done.
	 *
	 * @return void
	 */
	public function testARefusingEngineIsLoggedAndAnsweredAsNothingDone(): void {
		$this->engine->refuse = true;
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: 5))->method('warning');
		$calls = $this->calls(logger: $logger);

		$this->assertNull(actual: $calls->arm(config: [], term: ['kind' => 'beslistermijn', 'instance' => 'ti-1']));
		$this->assertFalse(condition: $calls->suspend(timerId: 'timer-1', reason: 'x', until: null));
		$this->assertFalse(condition: $calls->resume(timerId: 'timer-1', reason: 'x'));
		$this->assertFalse(condition: $calls->extendBy(timerId: 'timer-1', days: 5, rationale: 'x', supervisor: false));
		$this->assertSame(expected: 0, actual: $calls->cancel(instanceId: 'ti-1', reason: 'x'));
	}//end testARefusingEngineIsLoggedAndAnsweredAsNothingDone()
}//end class
