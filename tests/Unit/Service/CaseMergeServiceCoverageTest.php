<?php

/**
 * Dossiq CaseMergeService coverage test: the refusals a merge request can
 * meet, a platform that throws, a chain longer than the hop limit, and the
 * empty-id guards.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseMergeService;
use OCA\Dossiq\Service\Cases\CaseMergeRelink;
use OCA\Dossiq\Service\Cases\CaseMergeRule;
use OCA\Dossiq\Service\Cases\CaseMergeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermService;
use OCA\OpenRegister\Kernel\Contracts\ObjectMergerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The guards around a merge, over doubles of the store.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\CaseMergeService::class)]
class CaseMergeServiceCoverageTest extends TestCase {

	/**
	 * Cases the store answers, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $cases = [];

	/**
	 * The store double.
	 *
	 * @var CaseMergeStore&MockObject
	 */
	private CaseMergeStore $store;

	/**
	 * The relink double.
	 *
	 * @var CaseMergeRelink&MockObject
	 */
	private CaseMergeRelink $relink;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(originalClassName: CaseMergeStore::class);
		$this->store->method('readCase')->willReturnCallback(fn (string $caseId): ?array => ($this->cases[$caseId] ?? null));
		$this->store->method('referencedId')->willReturnCallback(static fn (mixed $value): string => (is_string($value) === true ? $value : ''));
		$this->store->method('mergedIntoOf')->willReturnCallback(fn (string $caseId): string => (string)($this->cases[$caseId]['mergedInto'] ?? ''));
		$this->relink = $this->createMock(originalClassName: CaseMergeRelink::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @param object|null $merger OpenRegister's merge service.
	 *
	 * @return CaseMergeService
	 */
	private function service(?object $merger = null): CaseMergeService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn($merger);

		return new CaseMergeService(
			settingsService: $settings,
			termijnService: $this->createMock(originalClassName: TermService::class),
			store: $this->store,
			rule: $this->createMock(originalClassName: CaseMergeRule::class),
			relink: $this->relink,
			logger: $this->logger
		);
	}//end service()

	/**
	 * A merger that must never be called.
	 *
	 * @return ObjectMergerInterface
	 */
	private function unusedMerger(): ObjectMergerInterface {
		$merger = $this->createMock(originalClassName: ObjectMergerInterface::class);
		$merger->expects($this->never())->method('merge');

		return $merger;
	}//end unusedMerger()

	/**
	 * An empty id resolves to itself without a store read.
	 *
	 * @return void
	 */
	public function testABlankIdResolvesToItself(): void {
		$this->store->expects($this->never())->method('mergedIntoOf');

		$this->assertSame(expected: '  ', actual: $this->service()->resolveSurvivor(caseId: '  '));
	}//end testABlankIdResolvesToItself()

	/**
	 * A chain longer than the hop limit answers the asked id and warns.
	 *
	 * @return void
	 */
	public function testAChainLongerThanTheHopLimitAnswersTheAskedId(): void {
		for ($i = 0; $i < 20; $i++) {
			$this->cases['c' . $i] = ['mergedInto' => 'c' . ($i + 1)];
		}

		$this->logger->expects($this->once())->method('warning')->with('Dossiq: a merged-case chain is longer than 16 hops');

		$this->assertSame(expected: 'c0', actual: $this->service()->resolveSurvivor(caseId: 'c0'));
	}//end testAChainLongerThanTheHopLimitAnswersTheAskedId()

	/**
	 * A chain of exactly the hop limit's length still resolves.
	 *
	 * @return void
	 */
	public function testAChainWithinTheHopLimitResolves(): void {
		for ($i = 0; $i < 15; $i++) {
			$this->cases['c' . $i] = ['mergedInto' => 'c' . ($i + 1)];
		}

		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(expected: 'c15', actual: $this->service()->resolveSurvivor(caseId: 'c0'));
	}//end testAChainWithinTheHopLimitResolves()

	/**
	 * The same, or an empty, id on either side is refused as the same case.
	 *
	 * @return void
	 */
	public function testTheSameCaseIsRefused(): void {
		$service = $this->service(merger: $this->unusedMerger());

		$this->assertSame(expected: ['refused' => 'same-case'], actual: $service->requestMerge(mergedId: 'a', survivorId: 'a', reason: 'r', actor: 'u'));
		$this->assertSame(expected: ['refused' => 'same-case'], actual: $service->requestMerge(mergedId: '', survivorId: 'a', reason: 'r', actor: 'u'));
		$this->assertSame(expected: ['refused' => 'same-case'], actual: $service->requestMerge(mergedId: 'a', survivorId: '', reason: 'r', actor: 'u'));
	}//end testTheSameCaseIsRefused()

	/**
	 * A case that is not there is refused as unknown.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseIsRefused(): void {
		$this->cases['a'] = ['id' => 'a'];
		$service = $this->service(merger: $this->unusedMerger());

		$this->assertSame(expected: ['refused' => 'unknown-case'], actual: $service->requestMerge(mergedId: 'a', survivorId: 'x', reason: 'r', actor: 'u'));
		$this->assertSame(expected: ['refused' => 'unknown-case'], actual: $service->requestMerge(mergedId: 'x', survivorId: 'a', reason: 'r', actor: 'u'));
	}//end testAnUnknownCaseIsRefused()

	/**
	 * A source that may not be merged is refused with its own reason.
	 *
	 * @return void
	 */
	public function testAnUnmergeableSourceIsRefusedWithItsReason(): void {
		$this->cases['a'] = ['id' => 'a', 'isFinalStatus' => true];
		$this->cases['b'] = ['id' => 'b'];

		$outcome = $this->service(merger: $this->unusedMerger())->requestMerge(mergedId: 'a', survivorId: 'b', reason: 'r', actor: 'u');

		$this->assertSame(expected: ['refused' => 'final-status'], actual: $outcome);
	}//end testAnUnmergeableSourceIsRefusedWithItsReason()

	/**
	 * A survivor that itself was merged away is refused.
	 *
	 * @return void
	 */
	public function testAMergedAwaySurvivorIsRefused(): void {
		$this->cases['a'] = ['id' => 'a'];
		$this->cases['b'] = ['id' => 'b', 'mergedInto' => 'c'];

		$outcome = $this->service(merger: $this->unusedMerger())->requestMerge(mergedId: 'a', survivorId: 'b', reason: 'r', actor: 'u');

		$this->assertSame(expected: ['refused' => 'survivor-already-merged'], actual: $outcome);
	}//end testAMergedAwaySurvivorIsRefused()

	/**
	 * A merge the platform throws on is refused and logged.
	 *
	 * @return void
	 */
	public function testAMergeThePlatformThrowsOnIsRefused(): void {
		$this->cases['a'] = ['id' => 'a'];
		$this->cases['b'] = ['id' => 'b'];
		$merger = $this->createMock(originalClassName: ObjectMergerInterface::class);
		$merger->method('merge')->willThrowException(new RuntimeException('locked'));

		$this->logger->expects($this->once())->method('error')->with('Dossiq: OpenRegister refused the merge of "a": locked');

		$outcome = $this->service(merger: $merger)->requestMerge(mergedId: 'a', survivorId: 'b', reason: 'r', actor: 'u');

		$this->assertSame(expected: ['refused' => 'platform-refused'], actual: $outcome);
	}//end testAMergeThePlatformThrowsOnIsRefused()

	/**
	 * Applying a merge onto itself, or with an empty id, writes nothing.
	 *
	 * @return void
	 */
	public function testApplyMergeWithoutTwoCasesWritesNothing(): void {
		$this->relink->expects($this->never())->method('move');
		$this->store->expects($this->never())->method('patchCase');
		$service = $this->service();

		$this->assertFalse($service->applyMerge(mergedId: 'a', survivorId: 'a'));
		$this->assertFalse($service->applyMerge(mergedId: '', survivorId: 'a'));
		$this->assertFalse($service->applyMerge(mergedId: 'a', survivorId: ''));
	}//end testApplyMergeWithoutTwoCasesWritesNothing()

	/**
	 * Reversing a merge without a merged id writes nothing.
	 *
	 * @return void
	 */
	public function testApplyReversalWithoutAMergedIdWritesNothing(): void {
		$this->relink->expects($this->never())->method('moveBack');
		$this->store->expects($this->never())->method('patchCase');

		$this->assertFalse($this->service()->applyReversal(mergedId: '', survivorId: 'a'));
	}//end testApplyReversalWithoutAMergedIdWritesNothing()
}//end class
