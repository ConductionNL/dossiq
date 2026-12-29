<?php

/**
 * OfferedTransitions drops malformed and role-hidden transitions.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Status\StatusDeclarations;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\OfferedTransitions;
use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Transitions\OfferedTransitions::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\TransitionLabel::class)]
class OfferedTransitionsFilterTest extends TestCase {

	/**
	 * A non-array transition is skipped, a role-hidden one is neither offered nor withheld.
	 *
	 * @return void
	 */
	public function testMalformedAndRoleHiddenTransitionsAreDropped(): void {
		$hiddenEval = [['type' => 'role', 'passed' => false, 'details' => ['silent' => true]]];
		$openEval = [['type' => 'role', 'passed' => true]];

		$askedFor = [];
		$guards = $this->createMock(GuardRegistry::class);
		$guards->expects($this->exactly(2))
			->method('evaluateAll')
			->willReturnCallback(
				static function (array $guards, array $case, string $userId) use (&$askedFor, $hiddenEval, $openEval): array {
					$askedFor[] = [(string)($case['caseType'] ?? ''), $userId];
					return ($guards === [['type' => 'role', 'id' => 't-hidden']] ? $hiddenEval : $openEval);
				}
			);
		$guards->method('knows')->willReturn(false);

		$spec = $this->createMock(TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturnCallback(
			static fn (array $transition): array => [['type' => 'role', 'id' => (string)$transition['id']]]
		);
		$spec->method('isRoleHidden')->willReturnCallback(static fn (array $evalResults): bool => $evalResults === $hiddenEval);

		$statuses = $this->createMock(StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturn('Besluit');

		$moves = $this->createMock(TransitionDeclarations::class);
		$moves->expects($this->once())->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);

		$offer = new OfferedTransitions(guardRegistry: $guards, specReader: $spec, statuses: $statuses, moves: $moves);
		$result = $offer->from(
			transitions: [
				'not-a-transition',
				['id' => 't-hidden', 'label' => 'Verborgen', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
				['id' => 't-open', 'label' => 'Besluit', 'fromStatus' => 'st-2', 'toStatus' => 'st-3'],
			],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertSame([], $result['withheld']);
		$this->assertCount(1, $result['transitions']);
		$this->assertSame('t-open', $result['transitions'][0]['id']);
		$this->assertTrue($result['transitions'][0]['guardsPassed']);
		// Every guard is asked about this case, for the user who asked.
		$this->assertSame([['ct-1', 'pieter'], ['ct-1', 'pieter']], $askedFor);
	}//end testMalformedAndRoleHiddenTransitionsAreDropped()

	/**
	 * A transition with a failed guard is offered as blocked, naming only the guard that failed.
	 *
	 * @return void
	 */
	public function testAFailedGuardIsOfferedAsBlocked(): void {
		$failedGuard = ['type' => 'requiredField', 'passed' => false, 'failureMessage' => 'Vul het bedrag in'];
		$guards = $this->createMock(GuardRegistry::class);
		$guards->method('evaluateAll')->willReturn([['type' => 'role', 'passed' => true], $failedGuard]);
		$guards->method('knows')->willReturn(false);

		$spec = $this->createMock(TransitionSpecReader::class);
		$spec->method('guardsWithImplicit')->willReturn([]);
		$spec->method('isRoleHidden')->willReturn(false);

		$statuses = $this->createMock(StatusDeclarations::class);
		$statuses->method('isDerivedStatus')->willReturn(false);
		$statuses->method('nameOf')->willReturn('Besluit');

		$moves = $this->createMock(TransitionDeclarations::class);
		$moves->method('withheldReasons')->willReturn([]);
		$moves->method('explanationOf')->willReturn('');
		$moves->method('closingChoice')->willReturn([]);

		$offer = new OfferedTransitions(guardRegistry: $guards, specReader: $spec, statuses: $statuses, moves: $moves);
		$result = $offer->from(
			transitions: [['id' => 't-1', 'label' => 'Besluit', 'fromStatus' => 'st-2', 'toStatus' => 'st-3']],
			case: ['caseType' => 'ct-1'],
			currentId: 'st-2',
			userId: 'pieter',
		);

		$this->assertCount(1, $result['transitions']);
		$this->assertFalse($result['transitions'][0]['guardsPassed']);
		$this->assertSame([$failedGuard], $result['transitions'][0]['failedGuards']);
	}//end testAFailedGuardIsOfferedAsBlocked()
}//end class
