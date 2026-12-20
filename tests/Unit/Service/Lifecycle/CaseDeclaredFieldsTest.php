<?php

/**
 * Unit tests for CaseDeclaredFields.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Lifecycle\CaseDeclaredFields;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The names a case declares: the case schema's own plus its type's attributes.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseDeclaredFieldsTest extends TestCase {
	/**
	 * Schema fields and the type's attribute names are both declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheSchemaAndTheTypeDeclareFields(): void {
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->method('propertyDefinitionsFor')->willReturn([['name' => 'welstandsgebied'], ['name' => '']]);

		$names = (new CaseDeclaredFields(fragments: new RegisterFragmentMerger(), caseTypes: $types))
			->namesFor(case: ['caseType' => 'ct-1']);

		$this->assertIsArray(actual: $names);
		$this->assertContains(needle: 'description', haystack: $names);
		$this->assertContains(needle: 'welstandsgebied', haystack: $names);
		$this->assertNotContains(needle: 'bogusfield', haystack: $names);
		$this->assertNotContains(needle: '', haystack: $names);
	}//end testTheSchemaAndTheTypeDeclareFields()

	/**
	 * A type that cannot be read answers null, so nothing is refused on a guess.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnUnreadableTypeAnswersNull(): void {
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->method('propertyDefinitionsFor')->willThrowException(new RuntimeException('down'));

		$names = (new CaseDeclaredFields(fragments: new RegisterFragmentMerger(), caseTypes: $types))
			->namesFor(case: ['caseType' => 'ct-1']);

		$this->assertNull(actual: $names);
	}//end testAnUnreadableTypeAnswersNull()

	/**
	 * A register without a case schema answers null, so no field is called unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testARegisterWithoutACaseSchemaAnswersNull(): void {
		$fragments = $this->createMock(originalClassName: RegisterFragmentMerger::class);
		$fragments->method('merge')->willReturn([['components' => ['schemas' => ['case' => ['properties' => []]]]], []]);
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->expects($this->never())->method('propertyDefinitionsFor');

		$names = (new CaseDeclaredFields(fragments: $fragments, caseTypes: $types))->namesFor(case: ['caseType' => 'ct-1']);

		$this->assertNull(actual: $names);
	}//end testARegisterWithoutACaseSchemaAnswersNull()

	/**
	 * The case schema's fields are read from the register once and reused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheSchemaFieldsAreReadOnce(): void {
		$fragments = $this->createMock(originalClassName: RegisterFragmentMerger::class);
		$fragments->expects($this->once())->method('merge')
			->willReturn([['components' => ['schemas' => ['case' => ['properties' => ['title' => [], 'status' => []]]]]], []]);
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$fields = new CaseDeclaredFields(fragments: $fragments, caseTypes: $types);

		$this->assertSame(expected: ['title', 'status'], actual: $fields->namesFor(case: []));
		$this->assertSame(expected: ['title', 'status'], actual: $fields->namesFor(case: ['caseType' => '']));
	}//end testTheSchemaFieldsAreReadOnce()

	/**
	 * A name both the schema and the type declare is listed once, and a padded name is trimmed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testANameDeclaredTwiceIsListedOnceAndTrimmed(): void {
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->method('propertyDefinitionsFor')->willReturn([['name' => 'description'], ['name' => '  padded  ']]);

		$names = (new CaseDeclaredFields(fragments: new RegisterFragmentMerger(), caseTypes: $types))
			->namesFor(case: ['caseType' => 'ct-1']);

		$this->assertIsArray(actual: $names);
		$this->assertSame(expected: 1, actual: count(array_keys($names, 'description', true)));
		$this->assertContains(needle: 'padded', haystack: $names);
		$this->assertNotContains(needle: '  padded  ', haystack: $names);
	}//end testANameDeclaredTwiceIsListedOnceAndTrimmed()

	/**
	 * A case without a case type declares the schema's fields and asks no type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testACaseWithoutATypeAsksNoType(): void {
		$types = $this->createMock(originalClassName: CaseTypeResolver::class);
		$types->expects($this->never())->method('propertyDefinitionsFor');

		$names = (new CaseDeclaredFields(fragments: new RegisterFragmentMerger(), caseTypes: $types))->namesFor(case: ['caseType' => '']);

		$this->assertIsArray(actual: $names);
		$this->assertContains(needle: 'description', haystack: $names);
	}//end testACaseWithoutATypeAsksNoType()
}//end class
