<?php

/**
 * The case custody chain written past the caller's write rules.
 *
 * A move marked to write past the caller's rules opens the next holding and
 * closes the previous one even where the caller may not write the custody
 * schema; an ordinary move there is refused.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Custody
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Custody;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Custody\CaseCustodyChain;
use OCA\Dossiq\Service\Custody\CustodyMove;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Custody\CaseCustodyChain::class)]
#[UsesClass(\OCA\Dossiq\Tests\Support\InMemoryRegister::class)]
#[UsesClass(\OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\CustodyMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\CustodyRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseCustodyChainCoverageTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The register; the caller may not write its custody schema.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * case-1, open with Vergunningen since March.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->register = new InMemoryRegister();
		$this->register->seed(
			schema: 'caseCustody',
			uuid: 'h-1',
			row: ['caseId' => 'case-1', 'organisationUnit' => 'vergunningen', 'from' => '2026-03-03T09:00:00+01:00', 'until' => '', 'open' => true, 'sequence' => 1],
		);
		$this->register->refusedToCaller = ['caseCustody'];
	}//end setUp()

	/**
	 * The chain under test, its clock frozen.
	 *
	 * @return CaseCustodyChain
	 */
	private function chain(): CaseCustodyChain {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default=''): string => ([
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_custody_schema' => 'caseCustody',
			][$key] ?? $default)
		);

		return new CaseCustodyChain(
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDatesFrozenAt(instant: '2026-05-01T10:00:00+02:00'),
		);
	}//end chain()

	/**
	 * Move case-1 to Toezicht.
	 *
	 * @param bool $pastWriteRules Whether the move writes past the caller's rules.
	 *
	 * @return CustodyMove
	 */
	private static function toToezicht(bool $pastWriteRules): CustodyMove {
		$move = new CustodyMove();
		$move->caseId = 'case-1';
		$move->organisationUnit = 'toezicht';
		$move->handler = 'sofie';
		$move->reason = 'Handhaving';
		$move->movedBy = 'jan';
		$move->movedAt = '2026-04-12T14:30:00+02:00';
		$move->pastWriteRules = $pastWriteRules;

		return $move;
	}//end toToezicht()

	public function testAMovePastTheWriteRulesOpensTheNextAndClosesThePrevious(): void {
		$opened = $this->chain()->moveCase(move: self::toToezicht(pastWriteRules: true));

		self::assertSame('toezicht', $opened['organisationUnit']);
		self::assertSame(2, $opened['sequence']);
		self::assertSame(2, $this->register->writes);
		self::assertFalse($this->register->row('caseCustody', 'h-1')['open']);
		self::assertSame('2026-04-12T14:30:00+02:00', $this->register->row('caseCustody', 'h-1')['until']);
	}//end testAMovePastTheWriteRulesOpensTheNextAndClosesThePrevious()

	public function testAnOrdinaryMoveIsRefusedWhereTheCallerMayNotWrite(): void {
		try {
			$this->chain()->moveCase(move: self::toToezicht(pastWriteRules: false));
			self::fail('must refuse');
		} catch (RefusedException $e) {
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			self::assertSame(0, $this->register->writes);
			self::assertTrue($this->register->row('caseCustody', 'h-1')['open']);
		}
	}//end testAnOrdinaryMoveIsRefusedWhereTheCallerMayNotWrite()
}//end class
