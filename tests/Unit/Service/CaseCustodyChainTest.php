<?php

/**
 * The chain of holdings a case passes through.
 *
 * What these tests watch for is the failure D-2 names: a chain with a HOLE. A
 * hole is worse than no chain, because a reader takes it for an answer. So the
 * assertions are about the join between two holdings, not about either holding
 * on its own: the moment one ends is the moment the next begins, exactly one is
 * open, and the sequence never repeats.
 *
 * The store is a real in-memory register rather than a per-call stub, because
 * every assertion here is about what came back OUT after a write. A stub that
 * answered the same row whatever was saved would pass a close that never
 * closed anything.
 *
 * MUTATION-CHECKED 2026-09-18: dropping the `$this->close(...)` call from
 * CaseCustodyChain::move() reddens
 * testATransferClosesOneHoldingAndOpensTheNext on the `until` assertion, and
 * testExactlyOneHoldingIsOpenAfterAMove on the count. Restored after.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Custody\CaseCustodyChain;
use OCA\Dossiq\Service\Custody\CustodyMove;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Opening, closing and reading holdings.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Custody\CaseCustodyChain::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Tests\Support\InMemoryRegister::class)]
#[UsesClass(\OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\CustodyMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\CustodyRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseCustodyChainTest extends TestCase {
	use MakesCaseDateNormaliser;


	/**
	 * The store every service under test reads and writes.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Wire a configured instance holding one open case owned by Vergunningen.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(
			schema: 'case',
			uuid: 'case-1',
			row: [
				'title' => 'Dakkapel Prinsengracht 12',
				'assignedGroup' => 'vergunningen',
				'assignee' => 'jan',
				'startDate' => '2026-03-03',
			],
		);
	}//end setUp()

	/**
	 * A move closes the holding that was open and opens the next on the same moment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testATransferClosesOneHoldingAndOpensTheNext(): void {
		$chain = $this->chain();

		$chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);

		$opened = $chain->move(CustodyMove::create(
			holder: ['caseId' => 'case-1', 'organisationUnit' => 'toezicht', 'handler' => 'sofie'],
			credit: ['reason' => 'Dit is handhaving', 'movedBy' => 'jan', 'movedAt' => '2026-04-12T14:30:00+02:00'],
		));

		$holdings = $chain->holdings(caseId: 'case-1');
		self::assertCount(2, $holdings, 'A move adds a holding, it does not replace one.');

		[$first, $second] = $holdings;

		self::assertSame(
			$second['from'],
			$first['until'],
			'The moment the first holding ends is the moment the second begins, or the chain has a gap.',
		);
		self::assertFalse($first['open'], 'The holding that was open must be closed by the move.');
		self::assertTrue($second['open'], 'The holding the case moved into is the one that is open.');
		self::assertSame('toezicht', $second['organisationUnit']);
		self::assertSame('sofie', $second['handler']);
		self::assertSame('Dit is handhaving', $second['reason'], 'The reason for the move is on the new holding.');
		self::assertSame('jan', $second['movedBy'], 'And so is the person who made it.');
		self::assertSame($second, $opened, 'move() returns the holding that is now open.');
	}//end testATransferClosesOneHoldingAndOpensTheNext()

	/**
	 * A holding opened without a unit (a case registered with only a handler) is read back
	 * with a null unit; the move still closes it, writing the empty unit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAHoldingWithoutAUnitIsClosedByTheNextMove(): void {
		$this->store->seed(
			schema: 'caseCustody',
			uuid: 'holding-1',
			row: ['caseId' => 'case-1', 'organisationUnit' => null, 'handler' => 'jan', 'from' => '2026-03-03T09:00:00+01:00', 'until' => '', 'open' => true, 'sequence' => 1],
		);

		$this->chain()->move(CustodyMove::create(
			holder: ['caseId' => 'case-1', 'organisationUnit' => 'toezicht', 'handler' => 'sofie'],
			credit: ['reason' => 'Dit is handhaving', 'movedBy' => 'jan', 'movedAt' => '2026-04-12T14:30:00+02:00'],
		));

		$first = $this->store->row(schema: 'caseCustody', uuid: 'holding-1');
		self::assertFalse($first['open'], 'The holding without a unit is closed by the move.');
		self::assertSame('', $first['organisationUnit'], 'Its unit is written as empty, not as null.');
	}//end testAHoldingWithoutAUnitIsClosedByTheNextMove()

	/**
	 * After any move, exactly one holding is open.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testExactlyOneHoldingIsOpenAfterAMove(): void {
		$chain = $this->chain();
		$chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);

		foreach (['toezicht', 'handhaving', 'juridisch'] as $index => $unit) {
			$chain->move(CustodyMove::create(
				holder: ['caseId' => 'case-1', 'organisationUnit' => $unit, 'handler' => ''],
				credit: ['reason' => 'Move ' . $index, 'movedBy' => 'jan'],
			));
		}

		$open = array_values(
			array_filter(
				$chain->holdings(caseId: 'case-1'),
				static function (array $holding): bool {
					return ($holding['open'] === true);
				},
			)
		);

		self::assertCount(1, $open, 'A case is held by exactly one unit, never by two and never by nobody.');
		self::assertSame('juridisch', $open[0]['organisationUnit'], 'And it is the unit of the last move.');
		self::assertSame($open[0], $chain->openHoldingFor(caseId: 'case-1'));
	}//end testExactlyOneHoldingIsOpenAfterAMove()

	/**
	 * The holdings run in sequence, with no repeat and no gap in the numbering.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testTheHoldingsAreNumberedInOrderFromOne(): void {
		$chain = $this->chain();
		$chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);
		$chain->move(CustodyMove::create(holder: ['caseId' => 'case-1', 'organisationUnit' => 'toezicht', 'handler' => ''], credit: ['reason' => 'One', 'movedBy' => 'jan']));
		$chain->move(CustodyMove::create(holder: ['caseId' => 'case-1', 'organisationUnit' => 'handhaving', 'handler' => ''], credit: ['reason' => 'Two', 'movedBy' => 'jan']));

		$sequences = array_map(
			static function (array $holding): int {
				return (int)$holding['sequence'];
			},
			$chain->holdings(caseId: 'case-1'),
		);

		self::assertSame([1, 2, 3], $sequences, 'Two holdings with the same number cannot be read back in order.');
	}//end testTheHoldingsAreNumberedInOrderFromOne()

	/**
	 * A second begin() on a case that already has an open holding does nothing.
	 *
	 * This is the property the backfill leans on to be re-runnable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testBeginningTwiceDoesNotDuplicateTheFirstHolding(): void {
		$chain = $this->chain();

		$first = $chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);
		$second = $chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered again', 'movedBy' => 'jan'],
		);

		self::assertNotNull($first);
		self::assertNull($second, 'A case that already has an open holding is left alone.');
		self::assertCount(1, $chain->holdings(caseId: 'case-1'));
	}//end testBeginningTwiceDoesNotDuplicateTheFirstHolding()

	/**
	 * With nobody signed in the opening holding is written without RBAC: a case a
	 * resident files on the portal is saved inside OpenRegister's anonymous
	 * evaluation scope, where runAsSystem() does not elevate. A signed-in caller
	 * writes it with their own rights.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-02-a-portal-filed-case-opens-like-a-staff-created-one/tasks.md
	 */
	public function testTheOpeningHoldingSkipsRbacOnlyWithNobodySignedIn(): void {
		foreach (['nobody' => null, 'jan' => $this->createMock(IUser::class)] as $who => $user) {
			$store = new class extends InMemoryRegister {
				/**
				 * The RBAC flag of every save.
				 *
				 * @var list<bool>
				 */
				public array $rbac = [];

				/**
				 * Record the flag, then save.
				 *
				 * @param array<string, mixed> $object        The object.
				 * @param ObjectSaveOptions    $options       The target.
				 * @param bool                 $_rbac         Whether RBAC applies.
				 * @param bool                 $_multitenancy Whether tenancy applies.
				 *
				 * @return array<string, mixed>
				 */
				public function saveObject(
					array $object,
					ObjectSaveOptions $options = new ObjectSaveOptions(),
					bool $_rbac = true,
					bool $_multitenancy = true
				): array {
					$this->rbac[] = $_rbac;
					return parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
				}//end saveObject()
			};
			$this->store = $store;
			$session = $this->createMock(IUserSession::class);
			$session->method('getUser')->willReturn($user);
			$chain = new CaseCustodyChain(
				settingsService: $this->settings(),
				logger: $this->createMock(LoggerInterface::class),
				dates: $this->caseDates(),
				userSession: $session,
			);

			$chain->begin(caseId: 'case-1', holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'], credit: ['from' => '2026-03-03T09:00:00+01:00', 'reason' => 'Registered', 'movedBy' => 'jan']);

			self::assertSame(expected: [$user !== null], actual: $store->rbac, message: $who);
		}
	}//end testTheOpeningHoldingSkipsRbacOnlyWithNobodySignedIn()

	/**
	 * A case with no holdings has no open one, and reads as an empty chain.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAnEmptyChainAnswersNothingRatherThanGuessing(): void {
		$chain = $this->chain();

		self::assertSame([], $chain->holdings(caseId: 'case-1'));
		self::assertNull($chain->openHoldingFor(caseId: 'case-1'));
	}//end testAnEmptyChainAnswersNothingRatherThanGuessing()

	/**
	 * A blank case id answers no holdings and reads nothing, even when a stored holding names no case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testABlankCaseIdAnswersNoHoldings(): void {
		$this->store->seed(schema: 'caseCustody', uuid: 'stray', row: ['caseId' => '', 'sequence' => 1, 'holder' => 'vergunningen']);

		self::assertSame(expected: [], actual: $this->chain()->holdings(caseId: '   '));
	}//end testABlankCaseIdAnswersNoHoldings()

	/**
	 * A move without a case is refused and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAMoveWithoutACaseIsRefused(): void {
		try {
			$this->chain()->move(CustodyMove::create(holder: ['caseId' => '  ', 'organisationUnit' => 'toezicht', 'handler' => ''], credit: ['reason' => 'x', 'movedBy' => 'jan']));
			self::fail('A move without a case must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('A holding needs a case, so nothing was recorded.', $e->getSentence());
			self::assertSame(CaseCustodyChain::CUSTODY_UNWRITABLE, $e->getRule());
		}

		self::assertNull($this->chain()->begin(caseId: ' ', holder: ['organisationUnit' => 'a', 'handler' => ''], credit: ['from' => '', 'reason' => 'r', 'movedBy' => 'jan']));
	}//end testAMoveWithoutACaseIsRefused()

	/**
	 * The first move on an empty chain opens holding one with trimmed values and logs the untrimmed target.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAFirstMoveOpensHoldingOneTrimmedAndLogsIt(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Dossiq custody: a case changed hands',
			['caseId' => 'case-1', 'to' => ' toezicht ', 'sequence' => 1, 'movedBy' => ' jan '],
		);
		$chain = new CaseCustodyChain(settingsService: $this->settings(), logger: $logger, dates: $this->caseDates());

		$opened = $chain->move(CustodyMove::create(
			holder: ['caseId' => ' case-1 ', 'organisationUnit' => ' toezicht ', 'handler' => ' sofie '],
			credit: ['reason' => ' Handhaving ', 'movedBy' => ' jan ', 'movedAt' => '2026-04-12T14:30:00+02:00'],
		));

		self::assertSame('case-1', $opened['caseId']);
		self::assertSame('toezicht', $opened['organisationUnit']);
		self::assertSame('sofie', $opened['handler']);
		self::assertSame('Handhaving', $opened['reason']);
		self::assertSame('jan', $opened['movedBy']);
		self::assertSame(1, $opened['sequence']);
		self::assertSame('', $opened['until']);
		self::assertTrue($opened['open']);
	}//end testAFirstMoveOpensHoldingOneTrimmedAndLogsIt()

	/**
	 * Without a register the chain reads as empty after a warning, and a move is refused as indeterminate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testWithoutARegisterTheChainIsEmptyAndAMoveIsRefused(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with(
			'Dossiq custody: the chain could not be read',
			['caseId' => 'case-1', 'exception' => 'OpenRegister is not available'],
		);
		$logger->expects($this->never())->method('info');
		$chain = new CaseCustodyChain(settingsService: $settings, logger: $logger, dates: $this->caseDates());

		self::assertSame([], $chain->holdings(caseId: ' case-1 '));

		try {
			$chain->move(CustodyMove::create(holder: ['caseId' => 'case-1', 'organisationUnit' => 'toezicht', 'handler' => ''], credit: ['reason' => 'x', 'movedBy' => 'jan']));
			self::fail('A move that cannot be written must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('The chain of custody could not be written, so the case was not moved.', $e->getSentence());
			self::assertSame(CaseCustodyChain::CUSTODY_UNWRITABLE, $e->getRule());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
		}
	}//end testWithoutARegisterTheChainIsEmptyAndAMoveIsRefused()

	/**
	 * A case whose start date lies ahead is held from now, not from that date.
	 *
	 * Seen live: a case registered on 12 Dec with start date 14 Dec opened a
	 * holding from 14 Dec, and its first handover closed it on 12 Dec, so the
	 * holding ended before it began.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAFirstHoldingNeverBeginsAfterNow(): void {
		$chain = $this->chainAt(instant: '2026-12-12T16:21:00+00:00');

		$opened = $chain->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-12-14', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);
		self::assertNotNull(actual: $opened);
		self::assertSame(expected: '2026-12-12T17:21:00+01:00', actual: $opened['from'], message: 'A holding cannot begin after the moment it is written.');

		$chain->move(CustodyMove::create(holder: ['caseId' => 'case-1', 'organisationUnit' => 'toezicht', 'handler' => ''], credit: ['reason' => 'Overdracht', 'movedBy' => 'jan']));
		[$first] = $chain->holdings(caseId: 'case-1');
		self::assertSame(expected: $first['from'], actual: $first['until'], message: 'The first holding ends no earlier than it began.');
	}//end testAFirstHoldingNeverBeginsAfterNow()

	/**
	 * A start date in the past still dates the first holding back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function testAFirstHoldingFromThePastKeepsItsDate(): void {
		$opened = $this->chainAt(instant: '2026-12-12T16:21:00+00:00')->begin(
			caseId: 'case-1',
			holder: ['organisationUnit' => 'vergunningen', 'handler' => 'jan'],
			credit: ['from' => '2026-03-03', 'reason' => 'Registered', 'movedBy' => 'jan'],
		);
		self::assertNotNull(actual: $opened);
		self::assertSame(expected: '2026-03-03T00:00:00+01:00', actual: $opened['from']);
	}//end testAFirstHoldingFromThePastKeepsItsDate()

	/**
	 * The chain under test, its clock frozen at one instant.
	 *
	 * @param string $instant The moment the clock reports.
	 *
	 * @return CaseCustodyChain The chain.
	 */
	private function chainAt(string $instant): CaseCustodyChain {
		return new CaseCustodyChain(
			settingsService: $this->settings(),
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(clock: $this->clockFixedAt(instant: $instant)),
		);
	}//end chainAt()

	/**
	 * The chain under test, wired to the in-memory store.
	 *
	 * @return CaseCustodyChain The chain.
	 */
	private function chain(): CaseCustodyChain {
		return new CaseCustodyChain(
			settingsService: $this->settings(),
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(),
		);
	}//end chain()

	/**
	 * A settings service that answers the in-memory store and the slugs it holds.
	 *
	 * @return SettingsService The settings service.
	 */
	private function settings(): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				$map = [
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_custody_schema' => 'caseCustody',
				];

				return ($map[$key] ?? $default);
			}
		);

		return $settings;
	}//end settings()
}//end class
