<?php

/**
 * RequiredFieldGuard Unit Tests
 *
 * Verifies that the requiredField guard treats null, '', and empty-array
 * values as missing, and passes for any non-empty scalar/array.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/workflow-engine-enhancement/tasks.md#W-19
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\RequiredFieldGuard;
use OCA\Dossiq\Service\Transitions\SensitiveAnswerCheck;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Transitions\RequiredFieldGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\GuardResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\ArchivalNominationDeriver::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\UnscopedObjectReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\SensitiveAnswerCheck::class)]
class RequiredFieldGuardTest extends TestCase {
	/**
	 * @return void
	 */
	public function testFailsWhenFieldConfigMissing(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(guardConfig: [], case: ['id' => 'c'], userId: 'u');

		self::assertFalse($result->passed);
		self::assertSame('Required-field guard missing field', $result->failureMessage);
	}//end testFailsWhenFieldConfigMissing()

	/**
	 * @return void
	 */
	public function testFailsWhenFieldIsNull(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'result'],
			case: ['id' => 'c'],
			userId: 'u',
		);

		self::assertFalse($result->passed);
		self::assertSame('result', $result->details['field']);
	}//end testFailsWhenFieldIsNull()

	/**
	 * @return void
	 */
	public function testFailsWhenFieldIsEmptyString(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'result'],
			case: ['result' => ''],
			userId: 'u',
		);

		self::assertFalse($result->passed);
	}//end testFailsWhenFieldIsEmptyString()

	/**
	 * @return void
	 */
	public function testFailsWhenFieldIsEmptyArray(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'tags'],
			case: ['tags' => []],
			userId: 'u',
		);

		self::assertFalse($result->passed);
	}//end testFailsWhenFieldIsEmptyArray()

	/**
	 * @return void
	 */
	public function testPassesWhenFieldHasValue(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'result'],
			case: ['result' => 'toegewezen'],
			userId: 'u',
		);

		self::assertTrue($result->passed);
		self::assertSame('result', $result->details['field']);
	}//end testPassesWhenFieldHasValue()

	/**
	 * @return void
	 */
	public function testPassesForZeroNumericValue(): void {
		// 0 is a legitimate value, not "empty".
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'amount'],
			case: ['amount' => 0],
			userId: 'u',
		);

		self::assertTrue($result->passed);
	}//end testPassesForZeroNumericValue()

	/**
	 * A case-type property is answered in `properties[]`, not as a column.
	 *
	 * A case type declares its own extra fields as propertyDefinitions, and the
	 * case answers them in `properties[]` as `{propertyDefinition, name,
	 * value}`. `stemuitslag` is declared exactly that way by all three
	 * besluitvorming bundles, so a guard that only read the top level could
	 * never see the answer and the transition out of "Vergadering" was
	 * unreachable.
	 *
	 * @return void
	 */
	public function testPassesOnAnAnsweredCaseTypeProperty(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'stemuitslag'],
			case: ['properties' => [['propertyDefinition' => 'pd-1', 'name' => 'stemuitslag', 'value' => 'Unaniem']]],
			userId: 'u',
		);

		self::assertTrue($result->passed);
	}//end testPassesOnAnAnsweredCaseTypeProperty()

	/**
	 * An unanswered case-type property still blocks the transition.
	 *
	 * @return void
	 */
	public function testFailsOnAnUnansweredCaseTypeProperty(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'stemuitslag'],
			case: ['properties' => [['propertyDefinition' => 'pd-1', 'name' => 'stemuitslag', 'value' => '']]],
			userId: 'u',
		);

		self::assertFalse($result->passed);
		self::assertSame('Required field missing: stemuitslag', $result->failureMessage);
	}//end testFailsOnAnUnansweredCaseTypeProperty()

	/**
	 * A property answering another field does not satisfy the required one,
	 * however filled it is.
	 *
	 * @return void
	 */
	public function testAnotherFieldsAnswerDoesNotSatisfyTheGuard(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'stemuitslag'],
			case: ['properties' => ['stray', ['name' => 'agendapunt', 'value' => 'aangenomen']]],
			userId: 'u',
		);

		self::assertFalse(condition: $result->passed);
		self::assertSame(expected: 'Required field missing: stemuitslag', actual: $result->failureMessage);
		self::assertSame(expected: ['field' => 'stemuitslag'], actual: $result->details);
	}//end testAnotherFieldsAnswerDoesNotSatisfyTheGuard()

	/**
	 * Stray and unrelated entries are stepped over, and the answer listed
	 * after them still passes the guard.
	 *
	 * @return void
	 */
	public function testTheAnswerAfterStrayEntriesStillPasses(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'stemuitslag'],
			case: ['properties' => [42, ['name' => 'agendapunt', 'value' => ''], ['name' => 'stemuitslag', 'value' => 'verworpen']]],
			userId: 'u',
		);

		self::assertTrue(condition: $result->passed);
		self::assertSame(expected: ['field' => 'stemuitslag'], actual: $result->details);
	}//end testTheAnswerAfterStrayEntriesStillPasses()

	/**
	 * A column on the case still wins over the properties array.
	 *
	 * @return void
	 */
	public function testATopLevelValueStillWins(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());
		$result = $guard->evaluate(
			guardConfig: ['field' => 'result'],
			case: ['result' => 'toegewezen', 'properties' => [['name' => 'result', 'value' => '']]],
			userId: 'u',
		);

		self::assertTrue($result->passed);
	}//end testATopLevelValueStillWins()
	/**
	 * A guard on a sensitive field reads the case's sensitive answers as the
	 * system, for a mover who cannot read them, and says only whether the
	 * field is answered.
	 *
	 * @return void
	 */
	public function testASensitiveAnswerIsCheckedAsTheSystemWithoutShowingIt(): void {
		$objects = new InMemoryRegister();
		$objects->seed(
			schema: 'case',
			uuid: 'case-1',
			row: [
				'id' => 'case-1',
				'sensitiveProperties' => [
					['propertyDefinition' => 'd-1', 'name' => 'inkomenstoets', 'value' => '{"income":480}'],
					['propertyDefinition' => 'd-2', 'name' => 'vermogenstoets', 'value' => ''],
				],
			]
		);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default
		);
		$guard = new RequiredFieldGuard(l10n: new SourceL10n(), sensitive: new SensitiveAnswerCheck(settings: $settings));
		// The mover's own read of the case: the server stripped the sensitive answers.
		$asTheMoverReadsIt = ['id' => 'case-1', 'properties' => []];

		$answered = $guard->evaluate(guardConfig: ['field' => 'inkomenstoets'], case: $asTheMoverReadsIt, userId: 'klantmanager');
		$empty = $guard->evaluate(guardConfig: ['field' => 'vermogenstoets'], case: $asTheMoverReadsIt, userId: 'klantmanager');

		self::assertTrue(condition: $answered->passed);
		self::assertSame(expected: ['field' => 'inkomenstoets'], actual: $answered->details);
		self::assertFalse(condition: $empty->passed);
		self::assertStringNotContainsString(needle: '480', haystack: json_encode([$answered->details, $empty->details, $empty->failureMessage]));
		self::assertNotSame(expected: [], actual: $objects->unscopedReads, message: 'read as the system');
	}//end testASensitiveAnswerIsCheckedAsTheSystemWithoutShowingIt()

	/**
	 * The refusal names the field, and the guard opens once the field holds a value.
	 *
	 * @return void
	 */
	public function testTheRefusalNamesTheFieldAndOpensOnceItIsSet(): void {
		$guard = new RequiredFieldGuard(l10n: new SourceL10n());

		$blocked = $guard->evaluate(guardConfig: ['field' => 'applicant-address-verified'], case: ['applicant-address-verified' => ''], userId: 'u');
		self::assertFalse(condition: $blocked->passed);
		self::assertSame(expected: 'Required field missing: applicant-address-verified', actual: $blocked->failureMessage);

		$open = $guard->evaluate(guardConfig: ['field' => 'applicant-address-verified'], case: ['applicant-address-verified' => true], userId: 'u');
		self::assertTrue(condition: $open->passed);
	}//end testTheRefusalNamesTheFieldAndOpensOnceItIsSet()
}//end class
