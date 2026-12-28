<?php

/**
 * CaseTypeProperties: answers become property entries only where the case type defines them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-intake-destination/spec.md#requirement-a-case-type-may-say-what-its-intake-does-to-a-received-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Intake\CaseTypeProperties;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Answers to property entries.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\CaseTypeProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseTypePropertiesTest extends TestCase {

	/**
	 * The definition search the fake store saw.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $searches = [];

	/**
	 * The service with the given propertyDefinition schema.
	 *
	 * @param string $schema The configured schema.
	 *
	 * @return CaseTypeProperties
	 */
	private function properties(string $schema): CaseTypeProperties {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($key === 'property_definition_schema') ? $schema : $default
		);

		return new CaseTypeProperties(settingsService: $settings);
	}//end properties()

	/**
	 * An object service answering the given definition rows.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return object
	 */
	private function store(array $rows): object {
		$searches = &$this->searches;
		return new class($rows, $searches) {
			/**
			 * @param list<array<string, mixed>> $rows     Rows.
			 * @param list<array<string, mixed>> $searches Search log.
			 */
			public function __construct(private array $rows, private array &$searches) {
			}

			/**
			 * @param string               $register      Register slug.
			 * @param string               $schema        Schema slug.
			 * @param array<string, mixed> $filters       Filters.
			 * @param bool                 $_rbac         RBAC.
			 * @param bool                 $_multitenancy Multitenancy.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->searches[] = ['register' => $register, 'schema' => $schema, 'filters' => $filters, 'rbac' => $_rbac];
				return $this->rows;
			}
		};
	}//end store()

	/**
	 * Only answers the case type defines become entries, with the definition's id from wherever the row put it.
	 *
	 * @return void
	 */
	public function testDefinedAnswersBecomeEntries(): void {
		$store = $this->store(
			[
				['name' => 'klager', '@self' => ['id' => 'def-1']],
				['name' => 'adres', 'id' => 'def-2'],
				['name' => 'telefoon', 'uuid' => 'def-3'],
				['name' => 'zonder-id'],
				['name' => '  ', 'id' => 'def-blank'],
			]
		);

		$entries = $this->properties(schema: 'propertyDefinition')->forAnswers(
			objectService: $store,
			register: 'dossiq',
			caseTypeId: 'type-1',
			answers: [
				'klager' => ' R. de Boer ',
				'adres' => 'Dorpsstraat 1',
				'telefoon' => 612345678,
				'zonder-id' => 'x',
				'onbekend' => 'y',
				'leeg' => '   ',
				'lijst' => ['a'],
				'' => 'naamloos',
			],
		);

		$this->assertSame(
			[
				['propertyDefinition' => 'def-1', 'name' => 'klager', 'value' => 'R. de Boer'],
				['propertyDefinition' => 'def-2', 'name' => 'adres', 'value' => 'Dorpsstraat 1'],
				['propertyDefinition' => 'def-3', 'name' => 'telefoon', 'value' => '612345678'],
			],
			$entries
		);
		$this->assertSame(
			[['register' => 'dossiq', 'schema' => 'propertyDefinition', 'filters' => ['caseType' => 'type-1'], 'rbac' => false]],
			$this->searches
		);
	}//end testDefinedAnswersBecomeEntries()

	/**
	 * Without a configured propertyDefinition schema no entries are made and nothing is read.
	 *
	 * @return void
	 */
	public function testNoSchemaGivesNoEntries(): void {
		$entries = $this->properties(schema: '')->forAnswers(
			objectService: $this->store([['name' => 'klager', 'id' => 'def-1']]),
			register: 'dossiq',
			caseTypeId: 'type-1',
			answers: ['klager' => 'R. de Boer'],
		);

		$this->assertSame([], $entries);
		$this->assertSame([], $this->searches);
	}//end testNoSchemaGivesNoEntries()

	/**
	 * Without filled answers nothing is read.
	 *
	 * @return void
	 */
	public function testNoFilledAnswersReadsNothing(): void {
		$entries = $this->properties(schema: 'propertyDefinition')->forAnswers(
			objectService: $this->store([]),
			register: 'dossiq',
			caseTypeId: 'type-1',
			answers: ['klager' => ''],
		);

		$this->assertSame([], $entries);
		$this->assertSame([], $this->searches);
	}//end testNoFilledAnswersReadsNothing()
}//end class
