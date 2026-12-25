<?php

/**
 * Unit tests for RemedyLodging.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Remedy;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\RoleLinkServiceInterface;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\Remedy\RemedyLodging;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A remedy opens its own case, linked, with its objection, or nothing at all.
 */
class RemedyLodgingTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * @var RemedyObjectServiceDouble
	 */
	private RemedyObjectServiceDouble $objects;

	/**
	 * @var RoleLinkServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private RoleLinkServiceInterface $links;

	/**
	 * The case remedy double of the last lodging built.
	 *
	 * @var CaseRemedy&MockObject
	 */
	private CaseRemedy $remedy;

	/**
	 * Build the service around a decided Woo case whose case type declares bezwaar, 42 days.
	 *
	 * @param string      $remedyCaseType The case type the remedy opens.
	 * @param string|null $role           The role that case type contests a decision by.
	 *
	 * @return RemedyLodging
	 */
	private function lodging(string $remedyCaseType = 'bezwaar-type', ?string $role = 'contests'): RemedyLodging {
		$this->objects = new RemedyObjectServiceDouble();
		$this->objects->decisions = [
			['id' => 'decision-old', 'case' => 'woo-1', 'decisionDate' => '2026-09-01'],
			['id' => 'decision-1', 'case' => 'woo-1', 'decisionDate' => '2026-10-30', 'publicationDate' => '2026-11-02'],
		];

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', 'dossiq'],
			['case_schema', '', 'case'],
			['decision_schema', '', 'decision'],
		]);

		$remedy = $this->createMock(CaseRemedy::class);
		$this->remedy = $remedy;
		$remedy->method('declarationOf')->willReturn(['kind' => 'bezwaar', 'termDays' => 42, 'body' => 'het college', 'enabled' => true, 'caseType' => $remedyCaseType]);

		$this->links = $this->createMock(originalClassName: RoleLinkServiceInterface::class);
		$this->links->method('roleTo')->willReturn($role);

		return new RemedyLodging(
			settingsService: $settings,
			caseRemedy: $remedy,
			links: $this->links,
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(),
		);
	}//end lodging()

	/**
	 * The remedy opens a case of the declared type, linked to the decided case, with its objection.
	 *
	 * @return void
	 */
	public function testAnObjectionOpensItsOwnCase(): void {
		$lodging = $this->lodging();
		$this->links->expects($this->once())->method('link')
			->with(
				'bezwaar-1',
				'contests',
				'decision-1',
				$this->callback(callback: static fn (array $p): bool => $p['grounds'] === 'Onevenredig' && $p['isTimely'] === true)
			)
			->willReturn(['linkedCase' => 'woo-1', 'record' => ['id' => 'objection-1']]);

		$answer = $lodging->lodge('woo-1', ['receivedDate' => '2026-12-01', 'receivedChannel' => 'brief', 'grounds' => 'Onevenredig']);

		$this->assertSame(['caseId' => 'bezwaar-1', 'objectionId' => 'objection-1', 'deadline' => '2027-01-26', 'isTimely' => true], $answer);
		$this->assertSame('case', $this->objects->saved[0][0]);
		$this->assertSame('bezwaar-type', $this->objects->saved[0][1]['caseType']);
		$this->assertSame('2026-12-01', $this->objects->saved[0][1]['startDate']);
		// The link to the decided case is the objection path's, through CaseRelationService (typed, symmetric).
		$this->assertArrayNotHasKey('relatedCases', $this->objects->saved[0][1]);
		$this->assertSame('Bezwaar: Verlichting fietspad Lindelaan', $this->objects->saved[0][1]['title']);
	}//end testAnObjectionOpensItsOwnCase()

	/**
	 * An objection in time completes the remedy term of that decision, so its expiry acts never run; a late one does not.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 *
	 * @return void
	 */
	public function testATimelyObjectionCompletesTheRemedyTerm(): void {
		$lodging = $this->lodging();
		$this->remedy->expects($this->once())->method('completeTerm')->with('woo-1', 'decision-1')->willReturn(1);
		$this->links->method('link')->willReturn(['linkedCase' => 'woo-1', 'record' => ['id' => 'objection-1']]);
		$lodging->lodge('woo-1', ['receivedDate' => '2026-12-01', 'receivedChannel' => 'brief', 'grounds' => 'Onevenredig']);

		$lodging = $this->lodging();
		$this->remedy->expects($this->never())->method('completeTerm');
		$this->links->method('link')->willReturn(['linkedCase' => 'woo-1', 'record' => ['id' => 'objection-2']]);
		$lodging->lodge('woo-1', ['receivedDate' => '2026-12-21', 'receivedChannel' => 'balie', 'grounds' => 'x']);
	}//end testATimelyObjectionCompletesTheRemedyTerm()

	/**
	 * No decision answers 409 and creates nothing.
	 *
	 * @return void
	 */
	public function testNoDecisionAnswers409AndCreatesNothing(): void {
		$lodging = $this->lodging();
		$this->objects->decisions = [];
		$this->links->expects($this->never())->method('link');

		try {
			$lodging->lodge('woo-1', ['receivedChannel' => 'brief', 'grounds' => 'x']);
			$this->fail('a case without a decision was lodged against');
		} catch (RefusedException $e) {
			$this->assertSame(409, $e->getStatus());
			$this->assertSame('remedy-no-decision', $e->getRule());
		}

		$this->assertSame([], $this->objects->saved);
	}//end testNoDecisionAnswers409AndCreatesNothing()

	/**
	 * A decision recorded but not made known (no decisionSentOn) answers 409 and creates nothing (dossiq #5387).
	 *
	 * The menu entry shows on the same rule, so it is never a form the server can only refuse.
	 *
	 * @return void
	 */
	public function testAnUnsentDecisionAnswers409AndCreatesNothing(): void {
		$lodging = $this->lodging();
		$this->objects->case = ['id' => 'woo-1', 'title' => 'Verlichting fietspad Lindelaan', 'decisionSentOn' => ''];
		$this->links->expects($this->never())->method('link');

		try {
			$lodging->lodge('woo-1', ['receivedChannel' => 'brief', 'grounds' => 'x']);
			$this->fail('a case whose decision was not made known was lodged against');
		} catch (RefusedException $e) {
			$this->assertSame(409, $e->getStatus());
			$this->assertSame('remedy-no-decision', $e->getRule());
			$this->assertStringContainsString('not been made known', $e->getSentence());
		}

		$this->assertSame([], $this->objects->saved);
	}//end testAnUnsentDecisionAnswers409AndCreatesNothing()

	/**
	 * A case type that names no remedy case type answers 409 and creates nothing.
	 *
	 * @return void
	 */
	public function testNoRemedyCaseTypeAnswers409(): void {
		$lodging = $this->lodging(remedyCaseType: '');

		try {
			$lodging->lodge('woo-1', ['receivedChannel' => 'brief', 'grounds' => 'x']);
			$this->fail(message: 'A case type without a remedy case type must refuse the lodging.');
		} catch (RefusedException $refusal) {
			$this->assertSame(expected: 'remedy-no-case-type', actual: $refusal->getRule());
			$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $refusal->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->objects->saved, message: 'No case is opened.');
	}//end testNoRemedyCaseTypeAnswers409()

	/**
	 * A failed objection record deletes the case it opened.
	 *
	 * @return void
	 */
	public function testAFailedObjectionRecordLeavesNoCase(): void {
		$lodging = $this->lodging();
		$this->links->method('link')->willThrowException(new RuntimeException('objection schema refused the payload'));

		try {
			$lodging->lodge('woo-1', ['receivedDate' => '2026-12-01', 'receivedChannel' => 'email', 'grounds' => 'x']);
			$this->fail('a failed objection was answered as lodged');
		} catch (RuntimeException $e) {
			$this->assertSame('objection schema refused the payload', $e->getMessage());
		}

		$this->assertSame(['bezwaar-1'], $this->objects->deleted);
	}//end testAFailedObjectionRecordLeavesNoCase()

	/**
	 * A remedy case type that declares no role contesting a decision records no
	 * objection and keeps no case.
	 *
	 * @return void
	 */
	public function testARemedyCaseTypeWithoutAContestingRoleLeavesNoCase(): void {
		$lodging = $this->lodging(role: null);
		$this->links->expects($this->never())->method('link');

		try {
			$lodging->lodge('woo-1', ['receivedDate' => '2026-12-01', 'receivedChannel' => 'brief', 'grounds' => 'x']);
			$this->fail(message: 'a remedy case without its objection was answered as lodged');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'The remedy case type declares no role that contests a decision.', actual: $e->getMessage());
		}

		$this->assertSame(expected: ['bezwaar-1'], actual: $this->objects->deleted);
	}//end testARemedyCaseTypeWithoutAContestingRoleLeavesNoCase()

	/**
	 * Received within six weeks of the day after the decision was made known: timely.
	 *
	 * @return void
	 */
	public function testATimelyObjection(): void {
		$lodging = $this->lodging();
		$decision = ['decisionDate' => '2026-10-30', 'publicationDate' => '2026-11-02'];

		$this->assertTrue($lodging->isTimely($decision, 42, new DateTimeImmutable('2026-12-01')));
		$this->assertTrue($lodging->isTimely($decision, 42, new DateTimeImmutable('2026-12-14')));
	}//end testATimelyObjection()

	/**
	 * A term that ends in a weekend runs to the next working day (Algemene
	 * termijnenwet art. 1): the end goes through the engine calendar.
	 *
	 * @return void
	 */
	public function testATermEndingInAWeekendRunsToTheNextWorkingDay(): void {
		// 2026-11-07 plus 42 days is Saturday 2026-12-19.
		$timer = $this->createMock(originalClassName: \OCA\Dossiq\Service\TermTimerService::class);
		$timer->expects($this->atLeastOnce())
			->method('rollTermEndFor')
			->with($this->callback(static fn (DateTimeImmutable $d): bool => $d->format('Y-m-d') === '2026-12-19'))
			->willReturn(new DateTimeImmutable('2026-12-21'));
		$lodging = new RemedyLodging(
			settingsService: $this->createMock(\OCA\Dossiq\Service\SettingsService::class),
			caseRemedy: $this->createMock(originalClassName: \OCA\Dossiq\Service\DecisionDocument\CaseRemedy::class),
			links: $this->createMock(originalClassName: RoleLinkServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(),
			timerService: $timer,
		);

		$decision = ['publicationDate' => '2026-11-07'];
		$this->assertTrue($lodging->isTimely($decision, 42, new DateTimeImmutable('2026-12-21')));
		$this->assertFalse($lodging->isTimely($decision, 42, new DateTimeImmutable('2026-12-22')));
	}//end testATermEndingInAWeekendRunsToTheNextWorkingDay()

	/**
	 * A late objection is still registered, marked untimely.
	 *
	 * @return void
	 */
	public function testALateObjectionIsRegisteredAndMarked(): void {
		$lodging = $this->lodging();
		$this->links->expects($this->once())->method('link')
			->with('bezwaar-1', 'contests', 'decision-1', $this->callback(callback: static fn (array $p): bool => $p['isTimely'] === false))
			->willReturn(['linkedCase' => 'woo-1', 'record' => ['id' => 'objection-2']]);

		$answer = $lodging->lodge('woo-1', ['receivedDate' => '2026-12-21', 'receivedChannel' => 'balie', 'grounds' => 'x']);

		$this->assertFalse($answer['isTimely']);
		$this->assertSame('bezwaar-1', $answer['caseId']);
		$this->assertFalse($lodging->isTimely(['publicationDate' => '2026-11-02'], 42, new DateTimeImmutable('2026-12-15')));
	}//end testALateObjectionIsRegisteredAndMarked()

	/**
	 * An objection received inside the six weeks is registered as timely.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md#scenario-a-timely-objection
	 */
	public function testATimelyObjectionIsRegisteredAsTimely(): void {
		$lodging = $this->lodging();
		$this->links->expects($this->once())->method('link')
			->with('bezwaar-1', 'contests', 'decision-1', $this->callback(callback: static fn (array $p): bool => $p['isTimely'] === true))
			->willReturn(['linkedCase' => 'woo-1', 'record' => ['id' => 'objection-1']]);

		$answer = $lodging->lodge('woo-1', ['receivedDate' => '2026-12-01', 'receivedChannel' => 'balie', 'grounds' => 'x']);

		$this->assertTrue($answer['isTimely']);
		$this->assertSame('bezwaar-1', $answer['caseId']);
		$this->assertTrue($lodging->isTimely(['publicationDate' => '2026-11-02'], 42, new DateTimeImmutable('2026-12-01')));
	}//end testATimelyObjectionIsRegisteredAsTimely()

	/**
	 * An objection the objection schema would refuse opens no case.
	 *
	 * @return void
	 */
	public function testAnIncompleteObjectionOpensNoCase(): void {
		$lodging = $this->lodging();

		foreach ([['grounds' => 'x', 'receivedChannel' => 'post'], ['receivedChannel' => 'brief']] as $objection) {
			try {
				$lodging->lodge('woo-1', $objection);
				$this->fail('an incomplete objection was lodged');
			} catch (RefusedException $e) {
				$this->assertSame(422, $e->getStatus());
			}
		}

		$this->assertSame([], $this->objects->saved);
	}//end testAnIncompleteObjectionOpensNoCase()
}//end class
