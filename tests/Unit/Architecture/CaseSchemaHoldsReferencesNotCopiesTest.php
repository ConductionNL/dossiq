<?php

/**
 * Structural guard: the shipped case schema holds references, not copies.
 *
 * Money, contracts and groups belong to other apps. The case schema carries a
 * state word, a contract reference and a Nextcloud group id, and nothing that
 * would make it a second set of books or a second group directory. These
 * scenarios read the shipped register JSON, so the test reads it too.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 * @spec openspec/specs/financial-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The case schema in the live and mock registers.
 */
#[CoversNothing]
class CaseSchemaHoldsReferencesNotCopiesTest extends TestCase {
	/**
	 * The shipped live register.
	 *
	 * @var string
	 */
	private const LIVE = __DIR__.'/../../../lib/Settings/dossiq_register.json';

	/**
	 * The shipped mock register.
	 *
	 * @var string
	 */
	private const MOCK = __DIR__.'/../../../lib/Settings/dossiq_mock_register.json';

	/**
	 * A paid case carries the payment state word and no amount.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#scenario-dossiq-holds-no-amount
	 *
	 * @return void
	 */
	public function testTheCaseCarriesThePaymentStateAndNoAmount(): void {
		$properties = $this->caseProperties(file: self::LIVE);

		self::assertArrayHasKey(key: 'paymentState', array: $properties);
		self::assertContains(needle: 'paid', haystack: $properties['paymentState']['enum']);
		self::assertSame(
			expected: [],
			actual: $this->namesMatching(properties: $properties, pattern: '/amount|sum(Paid|Received)/i'),
			message: 'The case schema carries an amount.'
		);
	}//end testTheCaseCarriesThePaymentStateAndNoAmount()

	/**
	 * A case references its contract and copies none of its terms.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#scenario-dossiq-copies-no-contract-term
	 *
	 * @return void
	 */
	public function testTheCaseReferencesTheContractAndCopiesNoTerm(): void {
		$properties = $this->caseProperties(file: self::LIVE);

		self::assertArrayHasKey(key: 'contract', array: $properties);
		self::assertSame(expected: 'string', actual: $properties['contract']['type']);
		self::assertSame(
			expected: [],
			actual: $this->namesMatching(properties: $properties, pattern: '/contract.+|cost|renew|lapse|expir/i'),
			message: 'The case schema copies a contract term, cost or renewal date.'
		);
	}//end testTheCaseReferencesTheContractAndCopiesNoTerm()

	/**
	 * assignedGroup is a Nextcloud group id in both registers.
	 *
	 * @spec openspec/specs/case-access-control/spec.md#scenario-the-schema-declares-a-group-not-a-reference
	 *
	 * @return void
	 */
	public function testAssignedGroupIsANextcloudGroupInBothRegisters(): void {
		foreach ([self::LIVE, self::MOCK] as $file) {
			$group = $this->caseProperties(file: $file)['assignedGroup'] ?? null;

			self::assertIsArray(actual: $group, message: basename($file).' has no assignedGroup.');
			self::assertSame(expected: 'nextcloud-group', actual: $group['referenceType'] ?? null, message: basename($file));
			self::assertArrayNotHasKey(key: '$ref', array: $group, message: basename($file));
			self::assertArrayNotHasKey(key: 'format', array: $group, message: basename($file));
		}
	}//end testAssignedGroupIsANextcloudGroupInBothRegisters()

	/**
	 * The case schema's properties in a register file.
	 *
	 * @param string $file The register JSON.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function caseProperties(string $file): array {
		$register = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['case']['properties'];
	}//end caseProperties()

	/**
	 * Property names matching a pattern.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 * @param string               $pattern    The regular expression.
	 *
	 * @return string[]
	 */
	private function namesMatching(array $properties, string $pattern): array {
		return array_values(array_filter(array_keys($properties), static fn (string $name): bool => preg_match($pattern, $name) === 1));
	}//end namesMatching()
}//end class
