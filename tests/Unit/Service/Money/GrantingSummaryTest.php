<?php

/**
 * Unit tests for GrantingSummary: the scheme's title and the granting summary of a case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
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

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\GrantingSummary;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The summary sums what was asked and reads the latest standing decision.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Money\GrantingSummary::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class GrantingSummaryTest extends TestCase {

	/**
	 * An object service whose find() answers the given row, or throws.
	 *
	 * @param mixed      $row   What find() answers.
	 * @param array|null $asked Filled with what find() was asked.
	 *
	 * @return object
	 */
	private function objectService(mixed $row, ?array &$asked = null): object {
		$asked = [];
		return new class ($row, $asked) {
			/**
			 * The double.
			 *
			 * @param mixed $row   What find() answers.
			 * @param array $asked What find() was asked.
			 */
			public function __construct(private mixed $row, private array &$asked) {
			}

			/**
			 * Find one object.
			 *
			 * @param string            $id      The id.
			 * @param ObjectFindOptions $options The options.
			 *
			 * @return mixed
			 */
			public function find(string $id, ObjectFindOptions $options): mixed {
				$this->asked = [$id, $options->register, $options->schema];
				if ($this->row instanceof \Throwable) {
					throw $this->row;
				}

				return $this->row;
			}
		};
	}//end objectService()

	/**
	 * The scheme title is the case type's title, read from the dossiq register.
	 *
	 * @return void
	 */
	public function testTheSchemeTitleIsTheCaseTypesTitle(): void {
		$service = $this->objectService(['id' => 'ct-1', 'title' => ['nl' => 'Subsidie sport', 'en' => 'Sports grant']], $asked);

		$this->assertSame('Subsidie sport', (new GrantingSummary())->schemeTitle($service, 'ct-1'));
		$this->assertSame(['ct-1', 'dossiq', 'caseType'], $asked);
	}//end testTheSchemeTitleIsTheCaseTypesTitle()

	/**
	 * No store, no case type, a failing store or a title-less case type give no title.
	 *
	 * @return void
	 */
	public function testNoSchemeTitleWithoutAFoundTitle(): void {
		$summary = new GrantingSummary();

		$this->assertSame('', $summary->schemeTitle(null, 'ct-1'));
		$this->assertSame('', $summary->schemeTitle($this->objectService(['title' => 'x'], $asked), ''));
		$this->assertSame([], $asked);
		$this->assertSame('', $summary->schemeTitle($this->objectService(new RuntimeException('gone')), 'ct-1'));
		$this->assertSame('', $summary->schemeTitle($this->objectService(['id' => 'ct-1']), 'ct-1'));
	}//end testNoSchemeTitleWithoutAFoundTitle()

	/**
	 * The requested amounts are summed to cents; non-numbers are skipped.
	 *
	 * @return void
	 */
	public function testTheRequestedAmountsAreSummed(): void {
		$summary = (new GrantingSummary())->summaryOf(
			[
				['requestedAmount' => 1000],
				['requestedAmount' => '250.255'],
				['requestedAmount' => 0.1],
				['requestedAmount' => 'veel'],
				['requestedAmount' => true],
				[],
			],
			[],
			'Sport'
		);

		$this->assertSame(1250.36, $summary['requestedAmount']);
		$this->assertSame(
			['scheme' => 'Sport', 'requestedAmount' => 1250.36, 'decisionNumber' => '', 'decisionType' => '', 'decisionDate' => '', 'grantedAmount' => null, 'termStart' => '', 'termEnd' => ''],
			$summary
		);
	}//end testTheRequestedAmountsAreSummed()

	/**
	 * Without any numeric request the requested amount is null, not zero.
	 *
	 * @return void
	 */
	public function testNoRequestedAmountIsNull(): void {
		$this->assertNull((new GrantingSummary())->summaryOf([['requestedAmount' => null]], [], '')['requestedAmount']);
	}//end testNoRequestedAmountIsNull()

	/**
	 * The latest standing decision is read: withdrawn ones are passed over, the newest
	 * decision date wins, and the term start breaks a tie.
	 *
	 * @return void
	 */
	public function testTheLatestStandingDecisionIsRead(): void {
		$decisions = [
			['beschikkingnummer' => 'B-1', 'beschikkingtype' => 'verlening', 'decisionDate' => '2026-03-01', 'grantedAmount' => 900, 'termStart' => '2026-01-01', 'termEnd' => '2026-12-31'],
			['beschikkingnummer' => 'B-9', 'status' => 'withdrawn', 'decisionDate' => '2026-09-01', 'grantedAmount' => 5],
			['beschikkingnummer' => 'B-3', 'beschikkingtype' => 'vaststelling', 'signedOn' => '2026-06-01T10:00:00+02:00', 'grantedAmount' => '800.5', 'termStart' => '2026-02-01T00:00:00Z', 'termEnd' => 'later'],
			['beschikkingnummer' => 'B-2', 'beschikkingtype' => 'wijziging', 'decisionDate' => '2026-06-01', 'grantedAmount' => 'n.v.t.', 'termStart' => '2026-01-15'],
		];

		$summary = (new GrantingSummary())->summaryOf([], $decisions, 'Sport');

		$this->assertSame(
			['scheme' => 'Sport', 'requestedAmount' => null, 'decisionNumber' => 'B-3', 'decisionType' => 'vaststelling', 'decisionDate' => '2026-06-01', 'grantedAmount' => 800.5, 'termStart' => '2026-02-01', 'termEnd' => ''],
			$summary
		);
	}//end testTheLatestStandingDecisionIsRead()

	/**
	 * A date that is not a day, or not a scalar, reads as no date.
	 *
	 * @return void
	 */
	public function testANonDayReadsAsNoDate(): void {
		$summary = (new GrantingSummary())->summaryOf([], [['beschikkingnummer' => 'B-1', 'decisionDate' => ['2026-01-01'], 'termStart' => '01-02-2026', 'termEnd' => 20260101]], '');

		$this->assertSame(['B-1', '', '', ''], [$summary['decisionNumber'], $summary['decisionDate'], $summary['termStart'], $summary['termEnd']]);
	}//end testANonDayReadsAsNoDate()
}//end class
