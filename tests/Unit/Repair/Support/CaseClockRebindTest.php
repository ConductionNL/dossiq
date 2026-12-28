<?php

/**
 * Dossiq CaseClockRebind test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use DateTimeImmutable;
use OCA\Dossiq\Exception\NoTermDefinitionException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\Support\CaseClockRebind;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One open case moved onto its statutory term.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\CaseClockRebind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferencedUuid::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
final class CaseClockRebindTest extends TestCase {
	/**
	 * The term store.
	 *
	 * @var TermServiceInterface&MockObject
	 */
	private TermServiceInterface $terms;

	/**
	 * The slug resolver.
	 *
	 * @var CaseTypeSlugResolverInterface&MockObject
	 */
	private CaseTypeSlugResolverInterface $slugs;

	/**
	 * The resolution.
	 *
	 * @var TermResolutionInterface&MockObject
	 */
	private TermResolutionInterface $resolution;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$this->slugs = $this->createMock(originalClassName: CaseTypeSlugResolverInterface::class);
		$this->slugs->method('toSlug')->willReturn('omgevingsvergunning');
		$this->resolution = $this->createMock(originalClassName: TermResolutionInterface::class);
		$this->resolution->method('resolve')->willReturn(['definition' => ['id' => 'ext'], 'resolvedFrom' => 'caseCondition', 'snapshot' => []]);
	}//end setUp()

	/**
	 * A case that already runs a statutory term keeps it.
	 *
	 * @return void
	 */
	public function testACaseWithATermKeepsIt(): void {
		$this->terms->method('instancesForCase')->willReturn([['kind' => TermKind::PLANNED], ['kind' => TermKind::STATUTORY]]);
		$this->terms->expects($this->never())->method('createTermijnInstance');

		$answer = $this->rebind()->rebind(case: ['id' => 'case-1', 'caseType' => 'ct-1']);

		$this->assertSame(['outcome' => CaseClockRebind::KEPT, 'from' => '', 'to' => ''], $answer);
	}//end testACaseWithATermKeepsIt()

	/**
	 * A case without one gets the resolved term, and a moved date is recorded as rebound.
	 *
	 * @return void
	 */
	public function testACaseWithoutATermIsBoundAndItsMoveRecorded(): void {
		$this->terms->method('instancesForCase')->willReturn([]);
		$this->resolution->expects($this->once())->method('resolve')->with(
			'omgevingsvergunning',
			$this->callback(static fn (array $context): bool => $context['service'] === 'uitgebreide' && $context['case']['id'] === 'case-1')
		);
		$this->terms->expects($this->once())->method('createTermijnInstance')
			->with('case-1', 'omgevingsvergunning', $this->isInstanceOf(DateTimeImmutable::class), $this->arrayHasKey('definition'))
			->willReturn(['id' => 'inst-1', 'endDateCurrent' => '2027-04-27']);
		$this->terms->expects($this->once())->method('recordEvent')->with(
			'inst-1',
			'rebound',
			'one-term-capability',
			"The case's own deadline 2027-04-01 is now the statutory term's end 2027-04-27.",
			26
		);

		$answer = $this->rebind()->rebind(
			case: ['id' => 'case-1', 'caseType' => 'ct-1', 'procedureType' => 'uitgebreide', 'deadlineDate' => '2027-04-01']
		);

		$this->assertSame(['outcome' => CaseClockRebind::BOUND, 'from' => '2027-04-01', 'to' => '2027-04-27'], $answer);
	}//end testACaseWithoutATermIsBoundAndItsMoveRecorded()

	/**
	 * A date that did not move records nothing.
	 *
	 * @return void
	 */
	public function testAnUnmovedDateRecordsNothing(): void {
		$this->terms->method('instancesForCase')->willReturn([]);
		$this->terms->method('createTermijnInstance')->willReturn(['id' => 'inst-1', 'endDateCurrent' => '2027-04-27']);
		$this->terms->expects($this->never())->method('recordEvent');

		$answer = $this->rebind()->rebind(case: ['id' => 'case-1', 'caseType' => 'ct-1', 'deadlineDate' => '2027-04-27']);

		$this->assertSame(CaseClockRebind::BOUND, $answer['outcome']);
		$this->assertSame('', $answer['from']);
	}//end testAnUnmovedDateRecordsNothing()

	/**
	 * No slug, no definition or no id binds nothing.
	 *
	 * @return void
	 */
	public function testACaseThatCannotBindIsUnbound(): void {
		$this->terms->method('instancesForCase')->willReturn([]);
		$this->terms->method('createTermijnInstance')->willThrowException(new NoTermDefinitionException('none'));

		$this->assertSame(CaseClockRebind::UNBOUND, $this->rebind()->rebind(case: ['id' => 'case-1', 'caseType' => 'ct-1'])['outcome']);
		$this->assertSame(CaseClockRebind::UNBOUND, $this->rebind()->rebind(case: [])['outcome']);

		$slugs = $this->createMock(originalClassName: CaseTypeSlugResolverInterface::class);
		$slugs->method('toSlug')->willReturn('');
		$this->slugs = $slugs;
		$this->assertSame(CaseClockRebind::UNBOUND, $this->rebind()->rebind(case: ['id' => 'case-1', 'caseType' => 'gone'])['outcome']);
	}//end testACaseThatCannotBindIsUnbound()

	/**
	 * The rebind over the current doubles; its timer engine is absent, so a cancel is a no-op.
	 *
	 * @return CaseClockRebind The rebind.
	 */
	private function rebind(): CaseClockRebind {
		$intake = $this->createMock(originalClassName: IntakeTermStartInterface::class);
		$intake->method('termStartFor')->willReturn(new DateTimeImmutable('2027-03-02'));
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);

		return new CaseClockRebind(
			terms: $this->terms,
			resolution: $this->resolution,
			slugs: $this->slugs,
			intake: $intake,
			timers: new FlowTimerEngine(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class), owner: 'test', timer: 'test'),
			timerSuffix: ':dso',
		);
	}//end rebind()
}//end class
