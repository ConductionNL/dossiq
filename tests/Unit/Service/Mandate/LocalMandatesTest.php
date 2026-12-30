<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

require_once __DIR__ . '/../Transitions/SourceL10n.php';

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\LocalMandates;
use OCA\Dossiq\Service\Mandate\MandateCopyToDecidiq;
use OCA\Dossiq\Service\Transitions\DelegatedAuthorityGuard;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Without decidiq, the mandate questions are answered from the local matrix (Ruben, 10 Dec 2026).
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class LocalMandatesTest extends TestCase {

	/**
	 * The local matrix as delegations, the way the copy projects them.
	 *
	 * @param array<int, array<string, mixed>>|null $delegations The delegations, or null for an unreadable matrix.
	 *
	 * @return LocalMandates
	 */
	private function local(?array $delegations): LocalMandates {
		$matrix = $this->createMock(MandateCopyToDecidiq::class);
		$matrix->method('localDelegations')->willReturn($delegations);

		return new LocalMandates($matrix);
	}//end local()

	/**
	 * Two delegations: anna signs subsidies up to 1000 euro, bram has no ceiling; one closed, one not started.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function matrix(): array {
		return [
			['delegateUser' => 'anna', 'acts' => ['subsidy-decision'], 'financialCeiling' => 1000, 'validFrom' => '2026-01-01', 'migratedFromObject' => 'dossiq:mandate/m1/assignment/a1'],
			['delegateUser' => 'bram', 'acts' => ['subsidy-decision', 'woo-decision'], 'validFrom' => '2026-01-01', 'validTo' => '2099-12-31', 'migratedFromObject' => 'dossiq:mandate/m2/assignment/a2'],
			['delegateUser' => 'cor', 'acts' => ['subsidy-decision'], 'validFrom' => '2020-01-01', 'validTo' => '2020-12-31', 'migratedFromObject' => 'dossiq:mandate/m3/assignment/a3'],
			['delegateUser' => 'dirk', 'acts' => ['subsidy-decision'], 'validFrom' => '2099-01-01', 'migratedFromObject' => 'dossiq:mandate/m4/assignment/a4'],
		];
	}//end matrix()

	/**
	 * A container that holds no decidiq service.
	 *
	 * @return ContainerInterface
	 */
	private function noDecidiq(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		return $container;
	}//end noDecidiq()

	/**
	 * A held act under the ceiling is authorised, with the local row as its allocation.
	 *
	 * @return void
	 */
	public function testAnActUnderTheCeilingIsAuthorised(): void {
		$answer = $this->local($this->matrix())->check(actor: 'anna', act: 'subsidy-decision', amountCents: 99900);

		self::assertSame(['authorised' => true, 'allocation' => 'dossiq:mandate/m1/assignment/a1', 'reason' => ''], $answer);
	}//end testAnActUnderTheCeilingIsAuthorised()

	/**
	 * Above the ceiling refuses over-ceiling; an act not held refuses no-allocation.
	 *
	 * @return void
	 */
	public function testOverTheCeilingAndAnUnheldActRefuse(): void {
		$local = $this->local($this->matrix());

		self::assertSame('over-ceiling', $local->check(actor: 'anna', act: 'subsidy-decision', amountCents: 100001)['reason']);
		self::assertFalse($local->check(actor: 'anna', act: 'woo-decision')['authorised']);
		self::assertSame('no-allocation', $local->check(actor: 'anna', act: 'woo-decision')['reason']);
	}//end testOverTheCeilingAndAnUnheldActRefuse()

	/**
	 * A closed or not yet started window grants nothing.
	 *
	 * @return void
	 */
	public function testWindowsOutsideTodayGrantNothing(): void {
		$local = $this->local($this->matrix());

		self::assertFalse($local->check(actor: 'cor', act: 'subsidy-decision')['authorised']);
		self::assertFalse($local->check(actor: 'dirk', act: 'subsidy-decision')['authorised']);
		self::assertSame([], $local->heldBy(actor: 'cor'));
	}//end testWindowsOutsideTodayGrantNothing()

	/**
	 * heldBy answers ceilings in cents; holdersOf names the accounts whose ceiling covers the amount.
	 *
	 * @return void
	 */
	public function testHeldByAndHoldersOf(): void {
		$local = $this->local($this->matrix());

		$held = $local->heldBy(actor: 'anna');
		self::assertCount(1, $held);
		self::assertSame(100000, $held[0]['ceilingCents']);
		self::assertSame(['subsidy-decision'], $held[0]['acts']);

		self::assertSame(['users' => ['anna', 'bram'], 'groups' => []], $local->holdersOf(act: 'subsidy-decision', amountCents: 50000));
		self::assertSame(['users' => ['bram'], 'groups' => []], $local->holdersOf(act: 'subsidy-decision', amountCents: 500000));
	}//end testHeldByAndHoldersOf()

	/**
	 * heldBy answers each mandate whole, in the shape decidiq answers it.
	 *
	 * @return void
	 */
	public function testHeldByAnswersTheWholeMandate(): void {
		self::assertSame(
			[[
				'allocation'    => 'dossiq:mandate/m2/assignment/a2',
				'acts'          => ['subsidy-decision', 'woo-decision'],
				'ceilingCents'  => null,
				'validTo'       => '2099-12-31',
				'delegateGroup' => null,
			]],
			$this->local($this->matrix())->heldBy(actor: 'bram')
		);
	}//end testHeldByAnswersTheWholeMandate()

	/**
	 * A mandate that ends today still holds today; one that starts today holds already.
	 *
	 * @return void
	 */
	public function testAMandateHoldsOnItsFirstAndLastDay(): void {
		$today = date('Y-m-d');
		$local = $this->local(
			[
				['delegateUser' => 'eva', 'acts' => ['woo-decision'], 'validFrom' => '2020-01-01', 'validTo' => $today, 'migratedFromObject' => 'm5'],
				['delegateUser' => 'eva', 'acts' => ['subsidy-decision'], 'validFrom' => $today, 'migratedFromObject' => 'm6'],
			]
		);

		self::assertSame(['m5', 'm6'], array_column($local->heldBy(actor: 'eva'), 'allocation'));
	}//end testAMandateHoldsOnItsFirstAndLastDay()

	/**
	 * An unreadable matrix answers null, so callers keep refusing.
	 *
	 * @return void
	 */
	public function testAnUnreadableMatrixAnswersNull(): void {
		$local = $this->local(null);

		self::assertNull($local->check(actor: 'anna', act: 'subsidy-decision'));
		self::assertNull($local->heldBy(actor: 'anna'));
		self::assertNull($local->holdersOf(act: 'subsidy-decision'));
	}//end testAnUnreadableMatrixAnswersNull()

	/**
	 * DecidiqMandates without decidiq asks the local matrix instead of answering null.
	 *
	 * @return void
	 */
	public function testTheAdapterFallsBackWithoutDecidiq(): void {
		$mandates = new DecidiqMandates($this->noDecidiq(), $this->createMock(LoggerInterface::class), $this->local($this->matrix()));

		self::assertTrue($mandates->check(actor: 'bram', act: 'woo-decision')['authorised']);
		self::assertCount(1, $mandates->heldBy(actor: 'anna'));
		self::assertSame(['anna', 'bram'], $mandates->holdersOf(act: 'subsidy-decision')['users']);

		$closed = new DecidiqMandates($this->noDecidiq(), $this->createMock(LoggerInterface::class));
		self::assertNull($closed->check(actor: 'bram', act: 'woo-decision'));
	}//end testTheAdapterFallsBackWithoutDecidiq()

	/**
	 * The delegated-authority guard without decidiq judges on the local matrix; unreadable still refuses register-absent.
	 *
	 * @return void
	 */
	public function testTheGuardFallsBackWithoutDecidiq(): void {
		$guard = new DelegatedAuthorityGuard($this->noDecidiq(), $this->createMock(LoggerInterface::class), new SourceL10n(), $this->local($this->matrix()));

		$passed = $guard->evaluate(['act' => 'woo-decision'], ['id' => 'c-1'], 'bram');
		self::assertTrue($passed->passed);
		self::assertSame('confirmed', $passed->details['authority']);

		$refused = $guard->evaluate(['act' => 'woo-decision'], ['id' => 'c-1'], 'anna');
		self::assertFalse($refused->passed);
		self::assertSame('no-allocation', $refused->details['authority']);

		$unreadable = new DelegatedAuthorityGuard($this->noDecidiq(), $this->createMock(LoggerInterface::class), new SourceL10n(), $this->local(null));
		self::assertSame('register-absent', $unreadable->evaluate(['act' => 'woo-decision'], ['id' => 'c-1'], 'bram')->details['authority']);
	}//end testTheGuardFallsBackWithoutDecidiq()
	/**
	 * A blank actor holds nothing, though the matrix is readable.
	 *
	 * @return void
	 */
	public function testABlankActorHoldsNothing(): void {
		self::assertSame(expected: [], actual: $this->local(delegations: $this->matrix())->heldBy('   '));
	}//end testABlankActorHoldsNothing()
}//end class
