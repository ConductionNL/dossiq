<?php

/**
 * TermTimerService remedy-term arming tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A remedy term arms one engine timer from the day the decision went out, or none.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TermTimerService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\ThresholdShares::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermEndRoll::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\TermTimerFields::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\EngineTimerCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermTimerConfigs::class)]
class TermTimerServiceCoverageTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The engine fake.
	 *
	 * @var FlowTimerEngineFake
	 */
	private FlowTimerEngineFake $engine;

	/**
	 * The service under test.
	 *
	 * @var TermTimerService
	 */
	private TermTimerService $service;

	/**
	 * Build the service over the engine fake.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->engine = new FlowTimerEngineFake();
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($this->engine);

		$this->service = new TermTimerService(
			settingsService: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			dates: $this->caseDates(),
		);
	}//end setUp()

	/**
	 * A remedy term arms a calendar-day timer anchored on the decision going out.
	 *
	 * @return void
	 */
	public function testARemedyTermArmsItsTimer(): void {
		$uuid = $this->service->armRemedy(
			instance: ['id' => 'ti-9', 'case' => 'Z/2026/9', 'startDate' => '2026-06-01T10:00:00+00:00'],
			days: 42
		);

		$this->assertSame(expected: 'timer-1', actual: $uuid);
		$config = $this->engine->calls['arm'][0]['config'];
		$this->assertSame(expected: 'ti-9', actual: $config['subjectUuid']);
		$this->assertSame(expected: ['value' => 42, 'unit' => 'calendarDays'], actual: $config['sla']);
		$this->assertSame(expected: 'decision_sent', actual: $config['anchorEvent']);
		$this->assertSame(expected: 'none', actual: $config['legalEffect']);
		$this->assertSame(expected: TermTimerServiceInterface::KIND_REMEDY, actual: $config['metadata']['kind']);
	}//end testARemedyTermArmsItsTimer()

	/**
	 * Without an id, a start date or a positive length nothing is armed.
	 *
	 * @return void
	 */
	public function testAnIncompleteRemedyTermArmsNothing(): void {
		$start = '2026-06-01T10:00:00+00:00';

		$this->assertNull(actual: $this->service->armRemedy(instance: ['startDate' => $start], days: 42));
		$this->assertNull(actual: $this->service->armRemedy(instance: ['id' => 'ti-9'], days: 42));
		$this->assertNull(actual: $this->service->armRemedy(instance: ['id' => 'ti-9', 'startDate' => $start], days: 0));
		$this->assertArrayNotHasKey(key: 'arm', array: $this->engine->calls);
	}//end testAnIncompleteRemedyTermArmsNothing()
}//end class
