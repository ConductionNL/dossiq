<?php

/**
 * Dossiq RemedyTermTimer and remedy binding test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\LeadTimeClock;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration;
use OCA\Dossiq\Service\Term\RemedyTermTimer;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A remedy term is armed the moment it is bound, so it runs out.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Service\Term\RemedyTermTimer::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\CaseRemedy::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\StoredArray::class)]
#[UsesClass(\OCA\Dossiq\Service\LeadTimeClock::class)]
final class RemedyTermTimerTest extends TestCase {
	/**
	 * The armed timer's id is stored on the instance; no timer leaves it as it was.
	 *
	 * @return void
	 */
	public function testTheTimerIdIsStoredOnTheInstance(): void {
		$timers = $this->createMock(TermTimerService::class);
		$timers->method('armRemedy')->willReturnOnConsecutiveCalls('timer-1', null);
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->expects($this->once())->method('updateTermijnInstance')->with('ti-1', ['engineTimerId' => 'timer-1'])
			->willReturn(['id' => 'ti-1', 'engineTimerId' => 'timer-1']);
		$timer = new RemedyTermTimer(timers: $timers, terms: $terms);

		$this->assertSame(['id' => 'ti-1', 'engineTimerId' => 'timer-1'], $timer->arm(instance: ['id' => 'ti-1'], days: 42));
		$this->assertSame(['id' => 'ti-1'], $timer->arm(instance: ['id' => 'ti-1'], days: 42));
	}//end testTheTimerIdIsStoredOnTheInstance()

	/**
	 * Binding a decision's remedy term arms its timer for the declared days.
	 *
	 * @return void
	 */
	public function testBindingTheRemedyTermArmsItsTimer(): void {
		$store = $this->createMock(CaseStatusStore::class);
		$store->method('loadCase')->willReturn(['id' => 'case-1', 'caseType' => 'ct-woo']);
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn([RemedyClauseDeclaration::DECLARATION => ['kind' => 'bezwaar', 'termDays' => 42, 'body' => 'het college']]);
		$caseTerms = $this->createMock(CaseTermsService::class);
		$caseTerms->expects($this->once())->method('bindLeadTime')
			->with(new LeadTimeClock('case-1', TermKind::REMEDY, 42, new DateTimeImmutable('2027-03-01'), ['decision' => 'dec-1']))
			->willReturn(['id' => 'ti-1', 'kind' => 'remedy']);
		$timer = $this->createMock(RemedyTermTimer::class);
		$timer->expects($this->once())->method('arm')->with(['id' => 'ti-1', 'kind' => 'remedy'], 42)->willReturn(['id' => 'ti-1', 'engineTimerId' => 't']);

		$remedy = new CaseRemedy(
			store: $store,
			caseTypes: $resolver,
			declaration: new RemedyClauseDeclaration(l10n: new SourceL10n()),
			terms: $caseTerms,
			logger: $this->createMock(LoggerInterface::class),
			timer: $timer,
		);

		$this->assertSame(['id' => 'ti-1', 'engineTimerId' => 't'], $remedy->bindTerm(caseId: 'case-1', decisionId: 'dec-1', sentOn: new DateTimeImmutable('2027-03-01')));
	}//end testBindingTheRemedyTermArmsItsTimer()
}//end class
