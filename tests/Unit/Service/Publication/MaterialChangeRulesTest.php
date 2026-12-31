<?php

/**
 * The active material change rules, as field => label
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Publication\MaterialChangeRules;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Publication\MaterialChangeRules::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class MaterialChangeRulesTest extends TestCase {

	/**
	 * The rules over a register holding these rows.
	 *
	 * @param list<array<string, mixed>>|null $rows    The stored rule rows; null for no OpenRegister.
	 * @param array<string, mixed>            $queried The last findAll configuration, by reference.
	 *
	 * @return MaterialChangeRules
	 */
	private function rules(?array $rows, array &$queried = []): MaterialChangeRules {
		$objects = null;
		if ($rows !== null) {
			$objects = new class($rows, $queried) {
				/**
				 * @param list<array<string, mixed>> $rows    The rows.
				 * @param array<string, mixed>       $queried The last configuration.
				 */
				public function __construct(private array $rows, private array &$queried) {
				}

				/**
				 * @param array<string, mixed> $config The read.
				 *
				 * @return list<array<string, mixed>>
				 */
				public function findAll(array $config): array {
					$this->queried = $config;
					return $this->rows;
				}
			};
		}

		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);

		return new MaterialChangeRules(settings: $settings);
	}//end rules()

	/**
	 * Active rules come back as field => label, in register order.
	 *
	 * @return void
	 */
	public function testActiveRulesAreFieldToLabel(): void {
		$queried = [];
		$rules   = $this->rules(
			rows: [
				['field' => 'cpvCodes', 'label' => 'CPV-code', 'active' => true],
				['field' => 'drempel', 'label' => 'Drempel'],
			],
			queried: $queried
		);

		$this->assertSame(['cpvCodes' => 'CPV-code', 'drempel' => 'Drempel'], $rules->activeFields());
		$this->assertSame('materialChangeRule', $queried['filters']['schema']);
		$this->assertSame('dossiq', $queried['filters']['register']);
	}//end testActiveRulesAreFieldToLabel()

	/**
	 * An inactive rule, a rule without a field and a second rule for a field are left out; a rule without a label is named by its field.
	 *
	 * @return void
	 */
	public function testInactiveEmptyAndDuplicateRulesAreSkipped(): void {
		$rules = $this->rules(
			rows: [
				['field' => 'procedureSoort', 'label' => 'Procedure', 'active' => false],
				['field' => '', 'label' => 'Nothing'],
				['field' => 'cpvCodes', 'label' => 'CPV-code'],
				['field' => 'cpvCodes', 'label' => 'CPV again'],
				['field' => 'gunningscriterium'],
			]
		);

		$this->assertSame(['cpvCodes' => 'CPV-code', 'gunningscriterium' => 'gunningscriterium'], $rules->activeFields());
	}//end testInactiveEmptyAndDuplicateRulesAreSkipped()

	/**
	 * Without OpenRegister there are no rules, so nothing is recorded as published.
	 *
	 * @return void
	 */
	public function testNoObjectServiceMeansNoRules(): void {
		$this->assertSame([], $this->rules(rows: null)->activeFields());
	}//end testNoObjectServiceMeansNoRules()
}//end class
