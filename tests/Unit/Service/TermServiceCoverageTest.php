<?php

/**
 * TermService: the engine timer armed at the start, the reads it delegates,
 * a completion with a reason of its own and an event about items.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The paths of TermService the store-backed suites do not reach.
 *
 * @covers \OCA\Dossiq\Service\TermService
 * @uses   \OCA\Dossiq\Service\Term\TermStarts
 * @uses   \OCA\Dossiq\Service\TermKind
 */
final class TermServiceCoverageTest extends TestCase {

	/**
	 * The definitions.
	 *
	 * @var TermDefinitions&MockObject
	 */
	private TermDefinitions&MockObject $definitions;

	/**
	 * The instance store.
	 *
	 * @var TermInstanceStore&MockObject
	 */
	private TermInstanceStore&MockObject $store;

	/**
	 * The engine timers.
	 *
	 * @var TermTimerService&MockObject
	 */
	private TermTimerService&MockObject $timers;

	/**
	 * What the store was asked to save, as [schema key, object].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Build the doubles; the store saves whatever it gets, with an id.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->definitions = $this->createMock(originalClassName: TermDefinitions::class);
		$this->store       = $this->createMock(originalClassName: TermInstanceStore::class);
		$this->timers      = $this->createMock(originalClassName: TermTimerService::class);
		$this->store->method('save')->willReturnCallback(
			function (string $schemaConfigKey, array $object): array {
				$this->saved[] = [$schemaConfigKey, $object];
				return $object + ['id' => 'inst-1'];
			}
		);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @param bool $withTimers Whether the engine timers are there.
	 *
	 * @return TermService
	 */
	private function service(bool $withTimers = true): TermService {
		return new TermService(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			timerService: ($withTimers === true ? $this->timers : null),
			definitions: $this->definitions,
			store: $this->store,
		);
	}//end service()

	/**
	 * Starting a term arms the engine timer first and stores the instance once, carrying it.
	 *
	 * The timer is armed on the uuid the instance is then created under, so
	 * the instance is not saved a second time just to carry the timer's uuid.
	 *
	 * @return void
	 */
	public function testAStartArmsTheEngineTimerAndStoresTheInstanceOnce(): void {
		$definitie = ['id' => 'def-1', 'standardDurationDays' => 56, 'legalBasis' => 'AWB 4:13'];
		$this->definitions->method('activeFor')->with('omgevingsvergunning')->willReturn($definitie);
		$this->definitions->method('endDateFor')->willReturn(new DateTimeImmutable('2026-03-01'));
		$this->store->expects($this->never())->method('read');
		$armedOn = '';
		$this->timers->expects($this->once())->method('armBeslistermijn')
			->with(
				$this->callback(
					static function (array $instance) use (&$armedOn): bool {
						$armedOn = (string)$instance['id'];
						return $instance['case'] === 'case-1';
					}
				),
				$definitie
			)
			->willReturn('timer-9');

		$armed = $this->service()->createTermijnInstance(
			caseId: 'case-1',
			caseType: 'omgevingsvergunning',
			startDate: new DateTimeImmutable('2026-01-05T09:00:00+01:00')
		);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $armedOn);
		$this->assertSame(['termijn_instance_schema', 'termijn_gebeurtenis_schema'], array_column($this->saved, 0));
		$stored = $this->saved[0][1];
		$this->assertSame($armedOn, $stored['id']);
		$this->assertSame('timer-9', $stored['engineTimerId']);
		$this->assertTrue($stored['timerBreachesAfterLastDay']);
		$this->assertSame($armedOn, $armed['id']);
		$this->assertSame('timer-9', $armed['engineTimerId']);
	}//end testAStartArmsTheEngineTimerAndStoresTheInstanceOnce()

	/**
	 * A timer that could not be armed leaves the instance without one, stored once.
	 *
	 * @return void
	 */
	public function testAnUnarmedTimerAnswersTheSavedInstance(): void {
		$this->definitions->method('activeFor')->willReturn(['id' => 'def-1', 'standardDurationDays' => 10]);
		$this->definitions->method('endDateFor')->willReturn(new DateTimeImmutable('2026-03-01'));
		$this->timers->method('armBeslistermijn')->willReturn(null);
		$this->timers->expects($this->never())->method('cancelForInstance');

		$saved = $this->service()->createTermijnInstance(caseId: 'case-1', caseType: 'x');

		$this->assertSame($this->saved[0][1]['id'], $saved['id']);
		$this->assertArrayNotHasKey('engineTimerId', $saved);
		$this->assertSame(['termijn_instance_schema', 'termijn_gebeurtenis_schema'], array_column($this->saved, 0));
	}//end testAnUnarmedTimerAnswersTheSavedInstance()

	/**
	 * Without the engine the instance takes its uuid from the store, as before.
	 *
	 * @return void
	 */
	public function testWithoutTheEngineTheStoreNamesTheInstance(): void {
		$this->definitions->method('activeFor')->willReturn(['id' => 'def-1', 'standardDurationDays' => 10]);
		$this->definitions->method('endDateFor')->willReturn(new DateTimeImmutable('2026-03-01'));

		$saved = $this->service(withTimers: false)->createTermijnInstance(caseId: 'case-1', caseType: 'x');

		$this->assertArrayNotHasKey('id', $this->saved[0][1]);
		$this->assertSame('inst-1', $saved['id']);
	}//end testWithoutTheEngineTheStoreNamesTheInstance()

	/**
	 * A store that fails after the timer could not be armed has nothing to cancel,
	 * and the refusal stands.
	 *
	 * @return void
	 */
	public function testAFailedStoreWithoutAnArmedTimerCancelsNothing(): void {
		$store = $this->createMock(originalClassName: TermInstanceStore::class);
		$store->method('save')->willReturn(null);
		$this->store = $store;
		$this->definitions->method('activeFor')->willReturn(['id' => 'def-1', 'standardDurationDays' => 10]);
		$this->definitions->method('endDateFor')->willReturn(new DateTimeImmutable('2026-03-01'));
		$this->timers->method('armBeslistermijn')->willReturn(null);
		$this->timers->expects($this->never())->method('cancelForInstance');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Failed to persist TermijnInstance');

		$this->service()->createTermijnInstance(caseId: 'case-1', caseType: 'x');
	}//end testAFailedStoreWithoutAnArmedTimerCancelsNothing()

	/**
	 * A timer armed for an instance that could not be stored is cancelled, and the refusal stands.
	 *
	 * @return void
	 */
	public function testATimerForAnInstanceThatWasNotStoredIsCancelled(): void {
		$store = $this->createMock(originalClassName: TermInstanceStore::class);
		$store->method('save')->willReturn(null);
		$this->store = $store;
		$this->definitions->method('activeFor')->willReturn(['id' => 'def-1', 'standardDurationDays' => 10]);
		$this->definitions->method('endDateFor')->willReturn(new DateTimeImmutable('2026-03-01'));
		$armedOn = '';
		$this->timers->method('armBeslistermijn')->willReturnCallback(
			static function (array $instance) use (&$armedOn): string {
				$armedOn = (string)$instance['id'];
				return 'timer-9';
			}
		);
		$cancelled = [];
		$this->timers->expects($this->once())->method('cancelForInstance')->willReturnCallback(
			static function (string $instanceId) use (&$cancelled): int {
				$cancelled[] = $instanceId;
				return 1;
			}
		);

		try {
			$this->service()->createTermijnInstance(caseId: 'case-1', caseType: 'x');
			$this->fail('A term that was not stored must not be reported as started.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Failed to persist TermijnInstance', $e->getMessage());
		}

		$this->assertSame([$armedOn], $cancelled);
	}//end testATimerForAnInstanceThatWasNotStoredIsCancelled()

	/**
	 * The case's instances and a case type's definitions are the stores' answers.
	 *
	 * @return void
	 */
	public function testTheReadsAreTheStoresAnswers(): void {
		$instances   = [['id' => 'b'], ['id' => 'a']];
		$definitions = [['id' => 'def-1'], ['id' => 'def-2']];
		$this->store->expects($this->once())->method('allForCase')->with('case-1')->willReturn($instances);
		$this->definitions->expects($this->once())->method('allActiveFor')->with('wob')->willReturn($definitions);

		$this->assertSame($instances, $this->service()->instancesForCase(caseId: 'case-1'));
		$this->assertSame($definitions, $this->service()->definitionsFor(caseType: 'wob'));
	}//end testTheReadsAreTheStoresAnswers()

	/**
	 * The running statutory term skips completed terms and other kinds, and reads an absent kind as statutory.
	 *
	 * @return void
	 */
	public function testTheRunningStatutoryTerm(): void {
		$this->store->method('allForCase')->willReturnCallback(
			static fn (string $caseId): array => match ($caseId) {
				'case-1' => [
					['id' => 'done', 'kind' => 'statutory', 'status' => 'completed'],
					['id' => 'target', 'kind' => 'internal', 'status' => 'lopend'],
					['id' => 'old', 'status' => 'lopend'],
				],
				'case-2' => [['id' => 'done', 'kind' => 'statutory', 'status' => 'completed']],
				default => throw new \RuntimeException('store down'),
			}
		);

		$this->assertSame('old', $this->service()->runningStatutoryTerm(caseId: 'case-1')['id']);
		$this->assertNull($this->service()->runningStatutoryTerm(caseId: 'case-2'));
		$this->assertNull($this->service()->runningStatutoryTerm(caseId: 'case-3'));
	}//end testTheRunningStatutoryTerm()

	/**
	 * Updating an instance that is not there writes nothing.
	 *
	 * @return void
	 */
	public function testUpdatingAMissingInstanceWritesNothing(): void {
		$this->store->method('read')->willReturn(null);

		$this->assertNull($this->service()->updateTermijnInstance(termInstanceId: 'gone', patch: ['status' => 'x']));
		$this->assertNull($this->service()->markTermijnCompleted(termInstanceId: 'gone'));
		$this->assertSame([], $this->saved);
	}//end testUpdatingAMissingInstanceWritesNothing()

	/**
	 * A completion with a reason of its own records it and cancels the timers with it.
	 *
	 * @return void
	 */
	public function testACompletionKeepsItsOwnReason(): void {
		$this->store->method('read')->willReturn(['id' => 'inst-1', 'status' => 'lopend']);
		$this->timers->expects($this->once())->method('cancelForInstance')->with('inst-1', 'Herbinding aan nieuw zaaktype');

		$this->service()->markTermijnCompleted(
			termInstanceId: 'inst-1',
			voltooiDatum: new DateTimeImmutable('2026-02-01'),
			rationale: '  Herbinding aan nieuw zaaktype '
		);

		$event = $this->saved[1][1];
		$this->assertSame('voltooi', $event['type']);
		$this->assertSame('Herbinding aan nieuw zaaktype', $event['rationale']);
	}//end testACompletionKeepsItsOwnReason()

	/**
	 * An event about items carries them as a list; one without carries no items field.
	 *
	 * @return void
	 */
	public function testAnEventCarriesItsItemsAsAList(): void {
		$service = $this->service(withTimers: false);
		$service->recordEvent(
			termInstanceId: 'inst-1',
			event: [
				'type' => 'opschorting',
				'basis' => 'AWB 4:15',
				'rationale' => 'r',
				'daysImpact' => 3,
				'items' => ['k' => 'doc-1', 'j' => 'doc-2'],
			],
		);
		$service->recordEvent(
			termInstanceId: 'inst-1',
			event: [
				'type' => 'opschorting',
				'basis' => 'AWB 4:15',
				'rationale' => 'r',
				'daysImpact' => 3,
			],
		);

		$this->assertSame(['doc-1', 'doc-2'], $this->saved[0][1]['items']);
		$this->assertArrayNotHasKey('items', $this->saved[1][1]);
	}//end testAnEventCarriesItsItemsAsAList()
}//end class
