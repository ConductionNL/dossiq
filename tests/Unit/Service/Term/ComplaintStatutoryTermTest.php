<?php

/**
 * Complaint Statutory Term Test
 *
 * Resolves the two statutory term definitions dossiq ships for
 * `klacht-behandeling` (Awb 9:11): six weeks by default, ten weeks when the
 * case type picks the complaints-committee term. Reads the shipped seed and the
 * merged register, so a changed duration or a pick shipped on the type fails
 * here.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-case-type-can-pick-a-second-statutory-term-req-cmp-ct-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Term\TermResolution;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Service\Term\TermAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermResolution::class)]
class ComplaintStatutoryTermTest extends TestCase {

	/**
	 * The shipped term definitions of the complaint case type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function shippedDefinitions(): array {
		$seed = json_decode(
			(string)file_get_contents(dirname(__DIR__, 4) . '/lib/Settings/termijnbewaking_seed_data.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);
		$out = [];
		foreach (self::definitionsIn(node: $seed) as $definition) {
			if (($definition['caseType'] ?? '') === 'klacht-behandeling') {
				$out[] = $definition;
			}
		}

		return $out;
	}//end shippedDefinitions()

	/**
	 * Every object with an `id` and a `standardDurationDays` in the seed.
	 *
	 * @param mixed $node The decoded seed, or a part of it.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function definitionsIn(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		if (isset($node['id'], $node['standardDurationDays']) === true) {
			return [$node];
		}

		$found = [];
		foreach ($node as $child) {
			$found = array_merge($found, self::definitionsIn(node: $child));
		}

		return $found;
	}//end definitionsIn()

	/**
	 * The resolution over the shipped complaint definitions.
	 *
	 * @return TermResolution
	 */
	private function resolution(): TermResolution {
		$terms = $this->createMock(originalClassName: TermService::class);
		$terms->method('definitionsFor')->willReturn(self::shippedDefinitions());

		return new TermResolution(terms: $terms);
	}//end resolution()

	/**
	 * The end of a calendar-day term received on the given day.
	 *
	 * @param array<string, mixed> $definition The resolved definition.
	 * @param string               $received   The day the complaint was received.
	 *
	 * @return string
	 */
	private static function endOf(array $definition, string $received): string {
		self::assertSame('calendarDays', $definition['countingMode'] ?? null);

		return (new DateTimeImmutable($received))
			->modify('+' . (int)$definition['standardDurationDays'] . ' days')
			->format('Y-m-d');
	}//end endOf()

	/**
	 * Scenario "A body with a complaints committee gets ten weeks".
	 *
	 * @return void
	 */
	public function testThePickedCommitteeTermEndsTenWeeksLater(): void {
		$picked = $this->resolution()->resolve(
			caseType: 'klacht-behandeling',
			context: ['termDefinition' => 'td-klacht-behandeling-commissie']
		);

		self::assertSame('td-klacht-behandeling-commissie', $picked['definition']['id']);
		self::assertSame(TermResolution::PICKED, $picked['resolvedFrom']);
		self::assertSame('2026-05-10', self::endOf(definition: $picked['definition'], received: '2026-03-01'));
	}//end testThePickedCommitteeTermEndsTenWeeksLater()

	/**
	 * Scenario "Without a pick the default six weeks stays", and the type ships no pick.
	 *
	 * @return void
	 */
	public function testWithoutAPickTheSixWeekDefaultStays(): void {
		$default = $this->resolution()->resolve(caseType: 'klacht-behandeling', context: []);

		self::assertSame('td-klacht-behandeling', $default['definition']['id']);
		self::assertSame(TermResolution::FALLBACK, $default['resolvedFrom']);
		self::assertSame('2026-04-12', self::endOf(definition: $default['definition'], received: '2026-03-01'));

		$settings = dirname(__DIR__, 4) . '/lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$shipped = null;
		foreach (($merged['components']['objects'] ?? []) as $object) {
			if (($object['@self']['schema'] ?? '') === 'caseType' && ($object['@self']['slug'] ?? '') === 'klacht-behandeling') {
				$shipped = $object;
			}
		}

		self::assertNotNull($shipped, 'klacht-behandeling is seeded');
		self::assertEmpty($shipped['statutoryTermDefinition'] ?? null, 'the complaint case type ships with no pick');
	}//end testWithoutAPickTheSixWeekDefaultStays()
}//end class
