<?php

/**
 * A complaint's steps each have their own "What now?" card.
 *
 * A complaint's Hoorgesprek and Oordeel share the status role `in-progress`,
 * so a card keyed on the role stood for both (board DqComplaints draws
 * "Wat nu? Stap 3: hoorgesprek ... Daarna: naar stap 4, oordeel"). Each
 * complaint status names its own `stage`, the case carries it as the
 * materialised `statusStage`, and the complaint case type keys its cards on
 * that field (`nextStep.field`, read by nextcloud-vue's CnDetailPage through
 * `nextStep.stagesFrom`, nextcloud-vue#2687).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-complaint-step-has-its-own-what-now-card-req-cmp-ct-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The complaint's statuses, its case type's cards and the schemas that hold them.
 */
class ComplaintStepsHaveTheirOwnNextStepTest extends TestCase {

	private const CASE_TYPE = 'klacht-behandeling';

	/**
	 * The register as an instance imports it: the base with every fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function register(): array {
		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		return $merged;
	}//end register()

	/**
	 * The shipped objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objects(string $schema): array {
		return array_values(
			array_filter(
				($this->register()['components']['objects'] ?? []),
				static fn (array $object): bool => (($object['@self']['schema'] ?? null) === $schema)
			)
		);
	}//end objects()

	/**
	 * The complaint case type.
	 *
	 * @return array<string, mixed>
	 */
	private function complaintType(): array {
		foreach ($this->objects(schema: 'caseType') as $type) {
			if (($type['@self']['slug'] ?? null) === self::CASE_TYPE) {
				return $type;
			}
		}

		$this->fail(message: 'the complaint case type ships');
	}//end complaintType()

	/**
	 * The complaint's statuses, by order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function complaintStatuses(): array {
		$statuses = array_values(
			array_filter(
				$this->objects(schema: 'statusType'),
				static fn (array $status): bool => (($status['caseType'] ?? null) === '@ref:' . self::CASE_TYPE)
			)
		);
		usort($statuses, static fn (array $a, array $b): int => ((int)$a['order'] <=> (int)$b['order']));

		return $statuses;
	}//end complaintStatuses()

	/**
	 * The schemas hold the stage on the status, the case and the case type's cards.
	 *
	 * @return void
	 */
	public function testTheSchemasHoldTheStage(): void {
		$schemas = $this->register()['components']['schemas'];

		$this->assertSame(expected: 'string', actual: ($schemas['statusType']['properties']['stage']['type'] ?? null));
		$this->assertTrue(condition: ($schemas['case']['properties']['statusStage']['readOnly'] ?? false));
		$calculation = ($schemas['case']['configuration']['x-openregister-calculations']['statusStage'] ?? []);
		$this->assertTrue(condition: ($calculation['materialise'] ?? false), message: 'the case page reads the stage off the case it holds');
		// Coalesced to '': a bare null is an absent operand, and OpenRegister keeps the stored stage then.
		$this->assertSame(expected: ['coalesce' => [['prop' => '@ref.statusType.stage'], '']], actual: ($calculation['expression'] ?? null));
		$this->assertSame(
			expected: ['statusRole', 'statusStage'],
			actual: ($schemas['caseType']['properties']['nextStep']['properties']['field']['enum'] ?? null)
		);
		$this->assertArrayHasKey(key: 'stages', array: $schemas['caseType']['properties']['nextStep']['properties'], message: 'the fragment keeps stages beside field');
	}//end testTheSchemasHoldTheStage()

	/**
	 * Every complaint status names a stage of its own, and the case type keys its cards on it.
	 *
	 * @return void
	 */
	public function testEveryStepHasACardOfItsOwn(): void {
		$nextStep = ($this->complaintType()['nextStep'] ?? []);
		$this->assertSame(expected: 'statusStage', actual: ($nextStep['field'] ?? null));

		$stages = array_map(static fn (array $status): string => (string)($status['stage'] ?? ''), $this->complaintStatuses());
		$this->assertSame(expected: ['ontvangen', 'bevestigd', 'hoorgesprek', 'oordeel', 'antwoordbrief', 'afgehandeld'], actual: $stages);
		$this->assertSame(expected: $stages, actual: array_keys($nextStep['stages']), message: 'one card per step, in step order');
		foreach ($nextStep['stages'] as $stage => $card) {
			$this->assertNotEmpty(actual: ($card['checklist'] ?? []), message: $stage . ': a stage without a checklist shows no card');
		}
	}//end testEveryStepHasACardOfItsOwn()

	/**
	 * The hearing reads as board DqComplaints, and the verdict is a step of its own.
	 *
	 * @return void
	 */
	public function testTheHearingReadsAsTheBoard(): void {
		$stages = $this->complaintType()['nextStep']['stages'];
		$nl     = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/l10n/source/nl.json'), true)['translations'];

		$hearing = $stages['hoorgesprek'];
		$this->assertSame(expected: 'Wat nu? Stap 3: hoorgesprek', actual: $nl[$hearing['title']]);
		$this->assertSame(
			expected: ['Ontvangstbevestiging verstuurd', 'Hoorgesprek gepland', 'Leg het verslag van het hoorgesprek vast'],
			actual: array_map(static fn (array $item): string => $nl[$item['label']], $hearing['checklist'])
		);
		$this->assertSame(
			expected: ['acknowledgementDuty.sentAt', 'sessionPlannedFor', 'sessionMinutesAt'],
			actual: array_column($hearing['checklist'], 'doneField'),
			message: 'each step of the hearing ticks from what the case holds (CaseSessionMarks)'
		);
		$caseFields = $this->register()['components']['schemas']['case']['properties'];
		$this->assertArrayHasKey(key: 'sessionPlannedFor', array: $caseFields);
		$this->assertArrayHasKey(key: 'sessionMinutesAt', array: $caseFields);
		$this->assertSame(expected: 'Daarna: naar stap 4, oordeel', actual: $nl[$hearing['after']]);
		$this->assertNotSame(expected: $hearing['title'], actual: $stages['oordeel']['title'], message: 'the verdict is not the hearing');
	}//end testTheHearingReadsAsTheBoard()

	/**
	 * Every text of the cards is in both catalogues, so a Dutch reader never sees the English key.
	 *
	 * @return void
	 */
	public function testEveryTextIsTranslated(): void {
		$root = dirname(__DIR__, 3);
		$en   = json_decode((string)file_get_contents($root . '/l10n/source/en.json'), true)['translations'];
		$nl   = json_decode((string)file_get_contents($root . '/l10n/source/nl.json'), true)['translations'];
		foreach ($this->complaintType()['nextStep']['stages'] as $stage => $card) {
			$texts = array_merge([$card['title']], array_column($card['checklist'], 'label'), isset($card['after']) === true ? [$card['after']] : []);
			foreach ($texts as $text) {
				$this->assertArrayHasKey(key: $text, array: $en, message: $stage . ': ' . $text);
				$this->assertArrayHasKey(key: $text, array: $nl, message: $stage . ': ' . $text);
				$this->assertNotSame(expected: $text, actual: $nl[$text], message: $stage . ': Dutch for ' . $text);
			}
		}
	}//end testEveryTextIsTranslated()
	/**
	 * A complaint's trail names the Complaints view, as board DqComplaints draws "Klachten / <number>".
	 *
	 * @return void
	 */
	public function testTheTrailNamesTheComplaintsList(): void {
		$root   = dirname(__DIR__, 3);
		$layout = (string)file_get_contents($root . '/src/menu-layout.simple.json');
		$decoded = json_decode($layout, true);
		$crumbs  = null;
		$find    = static function (mixed $node) use (&$find, &$crumbs): void {
			if (is_array($node) === false || $crumbs !== null) {
				return;
			}

			if (($node['id'] ?? null) === 'CaseDetail' && isset($node['config']['breadcrumb']) === true) {
				$crumbs = $node['config']['breadcrumb'];
				return;
			}

			foreach ($node as $child) {
				$find($child);
			}
		};
		$find($decoded);
		$this->assertIsArray(actual: $crumbs);

		$byLabel = array_column(array_filter($crumbs, static fn (array $crumb): bool => isset($crumb['label'])), null, 'label');
		$this->assertSame(
			expected: ['field' => 'caseTypeIdentifier', 'op' => 'neq', 'value' => self::CASE_TYPE],
			actual: $byLabel['All cases']['visibleWhen']
		);
		$this->assertSame(
			expected: ['field' => 'caseTypeIdentifier', 'op' => 'eq', 'value' => self::CASE_TYPE],
			actual: $byLabel['Complaints']['visibleWhen']
		);
		$this->assertSame(expected: ['savedView' => 'default:complaints'], actual: $byLabel['Complaints']['query']);
		$this->assertSame(expected: 'identifier', actual: $byLabel['Complaints']['currentField']);

		$views = json_decode((string)file_get_contents($root . '/lib/Settings/case-type-views.json'), true)['views'];
		$this->assertContains(
			needle: ['complaints', self::CASE_TYPE],
			haystack: array_map(static fn (array $view): array => [$view['slug'], $view['caseTypeIdentifier']], $views),
			message: 'the crumb lands on a view that exists'
		);
	}//end testTheTrailNamesTheComplaintsList()

	/**
	 * A complaint moved on to Oordeel reads the verdict's own card: step 4,
	 * then the answer letter, not the hearing's card.
	 *
	 * @return void
	 */
	public function testTheVerdictReadsItsOwnCard(): void {
		$stages = $this->complaintType()['nextStep']['stages'];
		$nl     = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/l10n/source/nl.json'), true)['translations'];

		$verdict = $stages['oordeel'];
		$this->assertSame(expected: 'Wat nu? Stap 4: oordeel', actual: $nl[$verdict['title']]);
		$this->assertSame(expected: 'Daarna: naar stap 5, antwoordbrief', actual: $nl[$verdict['after']]);
		$this->assertNotSame(expected: $stages['hoorgesprek']['title'], actual: $verdict['title']);
	}//end testTheVerdictReadsItsOwnCard()
}//end class
