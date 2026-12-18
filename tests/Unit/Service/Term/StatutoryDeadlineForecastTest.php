<?php

/**
 * Unit tests for StatutoryDeadlineForecast.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Exception\NoTermDefinitionException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Service\Term\StatutoryDeadlineForecast;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\Term\TermStarts;
use PHPUnit\Framework\TestCase;

/**
 * The forecast is the end the stored statutory term gets.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class StatutoryDeadlineForecastTest extends TestCase {

	private const START = '2026-11-02T09:00:00+01:00';

	/**
	 * The instance the binding stores, captured from the term store.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * Term starts over a definitions double that counts calendar days.
	 *
	 * @param array<string, mixed>|null $active The case type's active definition.
	 *
	 * @return TermStarts
	 */
	private function starts(?array $active): TermStarts {
		$definitions = $this->createMock(TermDefinitions::class);
		$definitions->method('activeFor')->willReturn($active);
		$definitions->method('endDateFor')->willReturnCallback(
			static fn (DateTimeImmutable $start, int $days, array $definitie): DateTimeImmutable => $start->modify('+' . $days . ' days')
		);
		$store = $this->createMock(TermInstanceStore::class);
		$store->method('save')->willReturnCallback(
			function (string $schemaConfigKey, array $object): array {
				$this->stored = $object;
				return $object + ['id' => 'inst-1'];
			}
		);

		return new TermStarts(definitions: $definitions, store: $store);
	}//end starts()

	/**
	 * The forecast over these doubles.
	 *
	 * @param TermStarts                   $starts     Term starts.
	 * @param string                       $slug       What the case type reference resolves to.
	 * @param TermResolutionInterface|null $resolution The resolution, if any.
	 *
	 * @return StatutoryDeadlineForecast
	 */
	private function forecast(TermStarts $starts, string $slug = 'bezwaar', ?TermResolutionInterface $resolution = null): StatutoryDeadlineForecast {
		$slugs = $this->createMock(CaseTypeSlugResolverInterface::class);
		$slugs->method('toSlug')->willReturn($slug);
		$intake = $this->createMock(IntakeTermStartInterface::class);
		$intake->method('termStartFor')->willReturnCallback(
			static fn (array $case): DateTimeImmutable => new DateTimeImmutable((string)$case['termStartsAt'])
		);

		return new StatutoryDeadlineForecast(
			starts: $starts,
			caseTypeSlugs: $slugs,
			resolution: $resolution,
			intake: $intake,
		);
	}//end forecast()

	/**
	 * The forecast equals the end of the instance the binding stores for the same case.
	 *
	 * @return void
	 */
	public function testTheForecastIsTheEndTheStoredTermGets(): void {
		$starts = $this->starts(active: ['id' => 'def-1', 'standardDurationDays' => 42]);
		$case = ['caseType' => 'ct-uuid', 'termStartsAt' => self::START];

		$forecast = $this->forecast(starts: $starts)->forCase(case: $case);

		$starts->store(
			start: $starts->begin(caseId: 'case-1', start: ['caseType' => 'bezwaar', 'startDate' => new DateTimeImmutable(self::START), 'resolution' => null])
		);
		self::assertSame('2026-12-14', $forecast);
		self::assertSame($this->stored['endDateCurrent'], $forecast);
	}//end testTheForecastIsTheEndTheStoredTermGets()

	/**
	 * A resolved definition wins, resolved with the case's own context.
	 *
	 * @return void
	 */
	public function testTheResolvedDefinitionWins(): void {
		$resolution = $this->createMock(TermResolutionInterface::class);
		$resolution->expects($this->once())->method('resolve')
			->with('bezwaar', $this->callback(static fn (array $context): bool => $context['organisation'] === 'org-1' && $context['caseTypeId'] === 'ct-uuid'))
			->willReturn(['definition' => ['id' => 'def-r', 'standardDurationDays' => 14]]);
		$case = ['caseType' => 'ct-uuid', 'competentAuthority' => 'org-1', 'termStartsAt' => self::START];

		self::assertSame('2026-11-16', $this->forecast(starts: $this->starts(active: null), resolution: $resolution)->forCase(case: $case));
	}//end testTheResolvedDefinitionWins()

	/**
	 * No case type or an unknown case type: no forecast. No definition refuses as the binding does.
	 *
	 * @return void
	 */
	public function testNoTermMeansNoForecast(): void {
		$withDefinition = $this->starts(active: ['id' => 'def-1', 'standardDurationDays' => 42]);
		self::assertNull($this->forecast(starts: $withDefinition)->forCase(case: ['termStartsAt' => self::START]));
		self::assertNull($this->forecast(starts: $withDefinition, slug: '')->forCase(case: ['caseType' => 'x', 'termStartsAt' => self::START]));

		$this->expectException(NoTermDefinitionException::class);
		$this->forecast(starts: $this->starts(active: null))->forCase(case: ['caseType' => 'x', 'termStartsAt' => self::START]);
	}//end testNoTermMeansNoForecast()
}//end class
