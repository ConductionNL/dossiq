<?php

/**
 * The term and penalty schemas as the register fragment declares them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The six term and penalty schemas, the references between them and the seeded term definitions.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermijnbewakingSchemasDeclaredTest extends TestCase {

	/**
	 * The schemas of the term engine fragment, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemas(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/register.d/60-termijnbewaking.json';
		$data = json_decode((string)file_get_contents($path), true);

		return $data['components']['schemas'];
	}//end schemas()

	/**
	 * The seeded term definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seededDefinitions(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/termijnbewaking_seed_data.json';
		$data = json_decode((string)file_get_contents($path), true);

		return $data['termijnDefinities'];
	}//end seededDefinitions()

	/**
	 * Each of the six schemas ships with the properties its consumers read and declares them required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-termijn-and-dwangsom-register-schemas-req-term-schema-001
	 */
	public function testTheSixSchemasDeclareTheirRequiredProperties(): void {
		$schemas  = $this->schemas();
		$required = [
			'deadlineDefinition' => ['caseType', 'legalBasis', 'validFrom'],
			'deadlineInstance' => ['case', 'startDate', 'endDateCalculated', 'endDateCurrent', 'status'],
			'termijnGebeurtenis' => ['deadlineInstance', 'type', 'moment'],
			'noticeOfDefault' => ['deadlineInstance', 'receiptDate', 'notificationChannel'],
			'penaltyPaymentCalculation' => ['noticeOfDefault', 'startDate'],
			'dwangsomUitbetaling' => ['penaltyPaymentCalculation', 'amount', 'reference'],
		];

		self::assertSame(array_keys($required), array_keys($schemas));
		foreach ($required as $slug => $properties) {
			self::assertSame($slug, $schemas[$slug]['slug']);
			self::assertSame($properties, $schemas[$slug]['required'], $slug.' required properties');
			foreach ($properties as $property) {
				self::assertArrayHasKey($property, $schemas[$slug]['properties'], $slug.'.'.$property.' is declared');
			}
		}
	}//end testTheSixSchemasDeclareTheirRequiredProperties()

	/**
	 * A term instance starts running, and its events are an append-only log with the lifecycle event kinds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-termijn-and-dwangsom-register-schemas-req-term-schema-001
	 */
	public function testAnInstanceStartsRunningAndItsEventsAreAnAppendOnlyLog(): void {
		$schemas = $this->schemas();

		$status = $schemas['deadlineInstance']['properties']['status'];
		self::assertSame('lopend', $status['default']);
		self::assertSame(['lopend', 'paused', 'verlengd', 'completed', 'exceeded', 'withdrawn'], $status['enum']);

		self::assertStringContainsString('append-only', $schemas['termijnGebeurtenis']['description']);
		$kinds = $schemas['termijnGebeurtenis']['properties']['type']['enum'];
		foreach (['start', 'pause', 'hervat', 'verleng', 'voltooi', 'exceeded', 'ingebrekestelling-received', 'penaltypayment-gestart'] as $kind) {
			self::assertContains($kind, $kinds);
		}
	}//end testAnInstanceStartsRunningAndItsEventsAreAnAppendOnlyLog()

	/**
	 * Each schema names the one it hangs on: the chain runs from definition to payout.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-termijn-and-dwangsom-register-schemas-req-term-schema-001
	 */
	public function testTheSchemasReferenceEachOtherFromTheDefinitionDownToThePayout(): void {
		$schemas = $this->schemas();
		$chain   = [
			'deadlineInstance' => 'deadlineDefinition',
			'termijnGebeurtenis' => 'deadlineInstance',
			'noticeOfDefault' => 'deadlineInstance',
			'penaltyPaymentCalculation' => 'noticeOfDefault',
			'dwangsomUitbetaling' => 'penaltyPaymentCalculation',
		];

		foreach ($chain as $slug => $parent) {
			self::assertArrayHasKey($parent, $schemas[$slug]['properties'], $slug.' names its '.$parent);
			self::assertSame('string', $schemas[$slug]['properties'][$parent]['type']);
			self::assertArrayHasKey($parent, $schemas);
		}

		self::assertArrayHasKey('deadlineInstance', $schemas['penaltyPaymentCalculation']['properties']);
	}//end testTheSchemasReferenceEachOtherFromTheDefinitionDownToThePayout()

	/**
	 * The shipped definitions carry their legal duration, and the Woo request its own penalty regime.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-seed-termijndefinities-for-demo-zaaktypen-req-term-schema-002
	 */
	public function testTheSeededDefinitionsCarryTheirDurationsAndTheWooRegime(): void {
		$byCaseType = [];
		foreach ($this->seededDefinitions() as $definition) {
			$byCaseType[$definition['caseType']] = $definition;
		}

		self::assertSame(56, $byCaseType['omgevingsvergunning-bouwactiviteit']['standardDurationDays']);
		self::assertSame(28, $byCaseType['sloopmelding']['standardDurationDays']);
		self::assertSame(28, $byCaseType['woo-verzoek']['standardDurationDays']);
		self::assertSame(
			['dailyTariff' => 1500, 'plafond' => 50000, 'grace' => 14],
			$byCaseType['woo-verzoek']['deviatingPenaltyPaymentRegime']
		);
		self::assertArrayNotHasKey('deviatingPenaltyPaymentRegime', $byCaseType['sloopmelding']);
	}//end testTheSeededDefinitionsCarryTheirDurationsAndTheWooRegime()

	/**
	 * The three definitions the spec documents are seeded with their durations: the regular building permit 56 days, the Wmo notification 42 and the Woo request 28.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-seed-termijndefinities-for-demo-zaaktypen-req-term-schema-002
	 */
	public function testTheThreeDocumentedDefinitionsAreSeededWithTheirDurations(): void {
		$durations = [];
		foreach ($this->seededDefinitions() as $definition) {
			$durations[$definition['caseType']] = $definition['standardDurationDays'];
		}

		self::assertSame(56, $durations['omgevingsvergunning-regulier'] ?? null);
		self::assertSame(42, $durations['wmo-melding'] ?? null);
		self::assertSame(28, $durations['woo-verzoek'] ?? null);
	}//end testTheThreeDocumentedDefinitionsAreSeededWithTheirDurations()
}//end class
