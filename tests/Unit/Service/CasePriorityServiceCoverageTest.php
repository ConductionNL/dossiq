<?php

/**
 * CasePriorityService: the fallbacks the derivation tests do not reach.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CasePriorityService;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

/**
 * An unreadable matrix cell, an unreadable case type, an unknown priority and a malformed threshold.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CasePriorityService::class)]
class CasePriorityServiceCoverageTest extends TestCase {

	/**
	 * The service over a resolver that answers nothing.
	 *
	 * @return CasePriorityService The service.
	 */
	private function service(): CasePriorityService {
		return new CasePriorityService(
			resolver: $this->createMock(originalClassName: CaseTypeResolver::class),
			logger: new NullLogger()
		);
	}//end service()

	/**
	 * A matrix cell holding no priority value falls back to the default cell, not to nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableCellFallsBackToTheDefaultCell(): void {
		$matrix = ['high' => ['high' => 'critical']];
		self::assertSame(expected: 'urgent', actual: $this->service()->derive(impact: 'high', urgency: 'high', matrix: $matrix));
		self::assertSame(expected: 'low', actual: $this->service()->derive(impact: 'low', urgency: 'low', matrix: $matrix));
	}//end testAnUnreadableCellFallsBackToTheDefaultCell()

	/**
	 * A case type that cannot be read is logged and the instance defaults stand.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseTypeGivesTheInstanceDefaults(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolver::class);
		$resolver->expects($this->once())->method('effectiveCaseType')->with('ct-1')
			->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: could not read case type priority defaults',
			['caseType' => ' ct-1', 'error' => 'gone']
		);

		$service = new CasePriorityService(resolver: $resolver, logger: $logger);
		self::assertSame(
			expected: ['impact' => 'medium', 'urgency' => 'medium'],
			actual: $service->defaultsFor(caseTypeId: ' ct-1')
		);
	}//end testAnUnreadableCaseTypeGivesTheInstanceDefaults()

	/**
	 * Raising a value that is not a priority gives the floor; an unknown floor leaves the current one.
	 *
	 * @return void
	 */
	public function testRaisingAnUnknownPriority(): void {
		self::assertSame(expected: 'high', actual: $this->service()->raise(current: 'bogus', floor: 'high'));
		self::assertSame(expected: 'bogus', actual: $this->service()->raise(current: 'bogus', floor: 'bogus'));
		self::assertSame(expected: 'urgent', actual: $this->service()->raise(current: 'urgent', floor: 'low'));
	}//end testRaisingAnUnknownPriority()

	/**
	 * The pair behind a priority, trimmed, and the normal pair for an unknown one.
	 *
	 * @return void
	 */
	public function testPairFor(): void {
		self::assertSame(expected: ['impact' => 'high', 'urgency' => 'high'], actual: $this->service()->pairFor(priority: ' urgent '));
		self::assertSame(expected: ['impact' => 'medium', 'urgency' => 'low'], actual: $this->service()->pairFor(priority: 'low'));
		self::assertSame(expected: ['impact' => 'medium', 'urgency' => 'medium'], actual: $this->service()->pairFor(priority: 'critical'));
	}//end testPairFor()

	/**
	 * A threshold row that is not a row, or names no priority, sets no floor; the last valid match wins.
	 *
	 * The declared rule is read from a shipped file, which has no malformed row,
	 * so the per-request cache is primed with one.
	 *
	 * @return void
	 */
	public function testMalformedThresholdsSetNoFloor(): void {
		$service = $this->service();
		$rule = new ReflectionProperty(CasePriorityService::class, 'raiseRule');
		$rule->setValue(
			$service,
			[
				'thresholds' => [
					'not a row',
					['daysToTerm' => 7, 'minimumPriority' => 'critical'],
					['daysToTerm' => 7, 'minimumPriority' => 'high'],
					['daysToTerm' => 2, 'minimumPriority' => 'urgent'],
				],
			]
		);

		self::assertSame(expected: 'high', actual: $service->termRaiseFloor(daysToTerm: 7));
		self::assertSame(expected: 'urgent', actual: $service->termRaiseFloor(daysToTerm: 2));
		self::assertSame(expected: '', actual: $service->termRaiseFloor(daysToTerm: 14));
	}//end testMalformedThresholdsSetNoFloor()

	/**
	 * An unreadable raise rule declaration is logged once and read as no rule, so no threshold sets a floor.
	 *
	 * @return void
	 */
	public function testAnUnreadableRaiseRuleDeclarationSetsNoFloor(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the priority raise rule declaration is unreadable',
			$this->callback(static fn (array $context): bool => str_ends_with($context['path'], 'priority_raise_rule.json'))
		);
		$service = new CasePriorityService(resolver: $this->createMock(originalClassName: CaseTypeResolver::class), logger: $logger);

		[$rule, $floor, $again] = FunctionShadow::with(
			'is_readable',
			static fn (string $path): bool => str_ends_with($path, 'priority_raise_rule.json') === false && \is_readable($path),
			static fn (): array => [$service->termRaiseRule(), $service->termRaiseFloor(daysToTerm: 0), $service->termRaiseRule()]
		);

		self::assertSame(expected: [], actual: $rule);
		self::assertSame(expected: '', actual: $floor);
		self::assertSame(expected: [], actual: $again);
		self::assertNotSame(expected: '', actual: (new CasePriorityService(resolver: $this->createMock(originalClassName: CaseTypeResolver::class), logger: new NullLogger()))->termRaiseFloor(daysToTerm: 0));
	}//end testAnUnreadableRaiseRuleDeclarationSetsNoFloor()
}//end class
