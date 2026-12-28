<?php

/**
 * Dossiq TermNotExceededGuard test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Lifecycle\TermNotExceededGuard;
use OCA\Dossiq\Service\TermKind;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A transition refuses once the case's term of one kind ran out, and allows again after an extension.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-a-transition-can-refuse-once-a-term-ran-out-req-term-one-03
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\TermNotExceededGuard::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\GuardVerdict::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
final class TermNotExceededGuardTest extends TestCase {
	private const REFUSAL = 'The term of this case has run out. Record an extension or a suspension before you go on.';

	/**
	 * A running term whose end is today or later allows; the last day itself still counts.
	 *
	 * @return void
	 */
	public function testARunningTermAllows(): void {
		$guard = $this->guard(instances: [['kind' => TermKind::STATUTORY, 'status' => 'lopend', 'endDateCurrent' => '2027-04-27']]);

		$result = $guard->check(['case' => 'case-1'], 'beslissen', 'bob');

		$this->assertTrue($result->isAllowed());
	}//end testARunningTermAllows()

	/**
	 * A breached term refuses with the guard's sentence.
	 *
	 * @return void
	 */
	public function testAnExceededTermRefuses(): void {
		$guard = $this->guard(instances: [['kind' => TermKind::STATUTORY, 'status' => 'exceeded', 'endDateCurrent' => '2027-04-01']]);

		$result = $guard->check(['case' => 'case-1'], 'beslissen', 'bob');

		$this->assertFalse($result->isAllowed());
		$this->assertSame(self::REFUSAL, $result->getMessage());
	}//end testAnExceededTermRefuses()

	/**
	 * A counting term past its end refuses before the engine marked it.
	 *
	 * @return void
	 */
	public function testACountingTermPastItsEndRefuses(): void {
		$guard = $this->guard(instances: [['kind' => TermKind::STATUTORY, 'status' => 'lopend', 'endDateCurrent' => '2027-04-26']]);

		$this->assertFalse($guard->check(['case' => 'case-1'], 'beslissen', 'bob')->isAllowed());
	}//end testACountingTermPastItsEndRefuses()

	/**
	 * An extension recorded after the breach moves the end and allows again.
	 *
	 * @return void
	 */
	public function testAnExceededThenExtendedTermAllows(): void {
		$guard = $this->guard(
			instances: [['kind' => TermKind::STATUTORY, 'status' => 'verlengd', 'endDateCurrent' => '2027-06-08', 'countExtensions' => 1]]
		);

		$this->assertTrue($guard->check(['case' => 'case-1'], 'beslissen', 'bob')->isAllowed());
	}//end testAnExceededThenExtendedTermAllows()

	/**
	 * Only the guard's own kind counts; a paused, completed or unreadable term blocks nothing.
	 *
	 * @return void
	 */
	public function testOtherKindsAndStatusesBlockNothing(): void {
		$instances = [
			['kind' => TermKind::PLANNED, 'status' => 'exceeded'],
			['kind' => TermKind::STATUTORY, 'status' => 'paused', 'endDateCurrent' => '2027-01-01'],
			['kind' => TermKind::STATUTORY, 'status' => 'completed', 'endDateCurrent' => '2027-01-01'],
			['kind' => TermKind::STATUTORY, 'status' => 'lopend', 'endDateCurrent' => 'not a date'],
		];

		$this->assertTrue($this->guard(instances: $instances)->check(['case' => 'case-1'], 'beslissen', 'bob')->isAllowed());
		$this->assertFalse(
			$this->guard(instances: $instances, kind: TermKind::PLANNED)->check(['case' => 'case-1'], 'beslissen', 'bob')->isAllowed()
		);
	}//end testOtherKindsAndStatusesBlockNothing()

	/**
	 * The case is the object's `case` reference, else the object itself; none allows without a lookup.
	 *
	 * @return void
	 */
	public function testTheCaseIsReadFromTheObject(): void {
		$terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$terms->expects($this->exactly(3))->method('instancesForCase')
			->willReturnCallback(fn (string $caseId): array => ($caseId === 'case-1') ? [['kind' => TermKind::STATUTORY, 'status' => 'exceeded']] : []);
		$guard = $this->guard(instances: [], terms: $terms);

		$this->assertFalse($guard->check(['case' => ['id' => 'case-1']], 'beslissen', 'bob')->isAllowed());
		$this->assertFalse($guard->check(['id' => 'case-1'], 'beslissen', 'bob')->isAllowed());
		$this->assertTrue($guard->check(['case' => ' other '], 'beslissen', 'bob')->isAllowed());
		$this->assertTrue($guard->check([], 'beslissen', 'bob')->isAllowed());
	}//end testTheCaseIsReadFromTheObject()

	/**
	 * An object whose own id is not text names no case, so nothing is looked up.
	 *
	 * @return void
	 */
	public function testANonTextIdNamesNoCase(): void {
		$terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$terms->expects($this->never())->method('instancesForCase');

		$this->assertTrue($this->guard(instances: [], terms: $terms)->check(['id' => 42], 'beslissen', 'bob')->isAllowed());
	}//end testANonTextIdNamesNoCase()

	/**
	 * Unpinned, the guard measures against the real today: a long-past end refuses, a far-future one allows.
	 *
	 * @return void
	 */
	public function testTheRealTodayIsTheMeasure(): void {
		$terms = $this->createMock(originalClassName: TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturnCallback(
			static fn (string $caseId): array => [['kind' => TermKind::STATUTORY, 'status' => 'lopend', 'endDateCurrent' => ($caseId === 'past' ? '2000-01-01' : '2999-12-31')]]
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$guard = new TermNotExceededGuard(terms: $terms, l10n: $l10n);

		$this->assertFalse($guard->check(['id' => 'past'], 'beslissen', 'bob')->isAllowed());
		$this->assertTrue($guard->check(['id' => 'future'], 'beslissen', 'bob')->isAllowed());
	}//end testTheRealTodayIsTheMeasure()

	/**
	 * A guard pinned to 27 April 2027 over these term instances.
	 *
	 * @param array<int, array<string, mixed>> $instances The case's term instances.
	 * @param string                           $kind      The kind the guard reads.
	 * @param TermServiceInterface|null        $terms     A store to use instead.
	 *
	 * @return TermNotExceededGuard The guard.
	 */
	private function guard(array $instances, string $kind = TermKind::STATUTORY, ?TermServiceInterface $terms = null): TermNotExceededGuard {
		if ($terms === null) {
			$terms = $this->createMock(originalClassName: TermServiceInterface::class);
			$terms->method('instancesForCase')->willReturn($instances);
		}

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new class($terms, $l10n, $kind) extends TermNotExceededGuard {
			/**
			 * Today, pinned.
			 *
			 * @return DateTimeImmutable 27 April 2027.
			 */
			protected function today(): DateTimeImmutable {
				return new DateTimeImmutable('2027-04-27');
			}
		};
	}//end guard()
}//end class
