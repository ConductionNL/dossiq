<?php

/**
 * Unit tests for IntakeObligationHolder: who may answer an obligation on someone else's case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Obligations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use OCA\Dossiq\Service\Obligations\IntakeObligationHolder;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The claim code, the refusals, the binding and the holder's view.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Obligations\IntakeObligationHolder::class)]
class IntakeObligationHolderTest extends TestCase {

	private const NOT_HOLDER = ['status' => 403, 'body' => ['error' => 'not_holder']];

	/**
	 * The claim digest ignores case and separators; a code without letters or digits has none.
	 *
	 * @return void
	 */
	public function testTheClaimDigest(): void {
		$this->assertSame(hash('sha256', 'AB12CD'), IntakeObligationHolder::claimDigest('ab-12 cd'));
		$this->assertSame(IntakeObligationHolder::claimDigest('AB12CD'), IntakeObligationHolder::claimDigest(' a.b-1/2c d '));
		$this->assertSame('', IntakeObligationHolder::claimDigest(' - . '));
	}//end testTheClaimDigest()

	/**
	 * The case's own subject may not answer the obligation on their own case.
	 *
	 * @return void
	 */
	public function testTheCasesOwnSubjectIsRefused(): void {
		$refusal = (new IntakeObligationHolder())->refusal(['portalSubject' => ' bsn:1 '], ['holderSubject' => 'bsn:1'], 'bsn:1', '');

		$this->assertSame(['status' => 403, 'body' => ['error' => 'same_subject']], $refusal);
	}//end testTheCasesOwnSubjectIsRefused()

	/**
	 * A bound obligation is answered only by its holder, whatever code is brought.
	 *
	 * @return void
	 */
	public function testABoundObligationIsOnlyItsHolders(): void {
		$holder = new IntakeObligationHolder();
		$entry = ['holderSubject' => ' bsn:2 ', 'claimDigest' => IntakeObligationHolder::claimDigest('CODE1')];

		$this->assertNull($holder->refusal(['portalSubject' => 'bsn:1'], $entry, 'bsn:2', ''));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal(['portalSubject' => 'bsn:1'], $entry, 'bsn:3', 'CODE1'));
	}//end testABoundObligationIsOnlyItsHolders()

	/**
	 * An unbound obligation is claimed with its code: the right code passes, a wrong, empty or
	 * absent code or digest is refused.
	 *
	 * @return void
	 */
	public function testAnUnboundObligationIsClaimedWithItsCode(): void {
		$holder = new IntakeObligationHolder();
		$case = ['portalSubject' => 'bsn:1'];
		$entry = ['claimDigest' => strtoupper(IntakeObligationHolder::claimDigest('CODE1'))];

		$this->assertNull($holder->refusal($case, $entry, 'bsn:2', 'code-1'));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, $entry, 'bsn:2', 'CODE2'));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, $entry, 'bsn:2', '--'));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, ['claimDigest' => 42], 'bsn:2', 'CODE1'));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, [], 'bsn:2', 'CODE1'));
	}//end testAnUnboundObligationIsClaimedWithItsCode()

	/**
	 * An unbound obligation without a digest is never claimed, also not with an empty code:
	 * two empty values must not count as a match.
	 *
	 * @return void
	 */
	public function testAnEmptyDigestAndAnEmptyCodeDoNotMatch(): void {
		$holder = new IntakeObligationHolder();
		$case = ['portalSubject' => 'bsn:1'];

		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, ['claimDigest' => ''], 'bsn:2', ''));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, ['claimDigest' => '  '], 'bsn:2', ' - '));
		$this->assertSame(self::NOT_HOLDER, $holder->refusal($case, [], 'bsn:2', ''));
	}//end testAnEmptyDigestAndAnEmptyCodeDoNotMatch()

	/**
	 * A first claim binds the holder and spends the code; a bound obligation stays as it is.
	 *
	 * @return void
	 */
	public function testAClaimBindsTheHolderOnce(): void {
		$holder = new IntakeObligationHolder();

		$this->assertSame(['holderSubject' => 'bsn:2', 'claimDigest' => null], $holder->bound(['claimDigest' => 'x'], 'bsn:2'));
		$this->assertSame([], $holder->bound(['holderSubject' => 'bsn:2'], 'bsn:3'));
	}//end testAClaimBindsTheHolderOnce()

	/**
	 * The holder sees the obligation's own title or the given one, and the request it belongs to.
	 *
	 * @return void
	 */
	public function testTheHoldersView(): void {
		$holder = new IntakeObligationHolder();
		$case = ['identifier' => ' Z-1 ', 'title' => 'Bouwvergunning', 'description' => ['nl' => 'x'], 'startDate' => '2026-11-01'];

		$this->assertSame(
			[
				'title' => 'Toestemming eigenaar',
				'holderName' => 'Kees Jansen',
				'dueAt' => '2026-12-01',
				'request' => ['reference' => 'Z-1', 'title' => 'Bouwvergunning', 'description' => '', 'receivedAt' => '2026-11-01'],
			],
			$holder->view($case, ['title' => ' Toestemming eigenaar ', 'holderName' => 'Kees Jansen', 'dueAt' => '2026-12-01'], 'Verklaring')
		);
		$this->assertSame('Verklaring', $holder->view([], ['title' => '  '], 'Verklaring')['title']);
		$this->assertSame(['reference' => '', 'title' => '', 'description' => '', 'receivedAt' => ''], $holder->view([], [], 'V')['request']);
	}//end testTheHoldersView()
}//end class
