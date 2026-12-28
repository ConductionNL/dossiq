<?php

/**
 * Where the field role ledger is kept: dossiq's app config.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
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
 * @spec openspec/specs/security-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\FieldRoleLedgerStore;
use OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration;
use OCA\Dossiq\Service\CaseTypeStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * No record reads as null, an empty ledger is recorded as an object, a rebuild
 * reads only published case types, and unrecorded grants skip the register's.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\FieldRoleLedgerStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration::class)]
class FieldRoleLedgerStoreTest extends TestCase {

	/**
	 * Dossiq's app config, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The store over an in-memory app config and the given case types.
	 *
	 * @param array<int, array<string, mixed>> $caseTypes What everyCaseType answers.
	 *
	 * @return FieldRoleLedgerStore The store.
	 */
	private function store(array $caseTypes = []): FieldRoleLedgerStore {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('everyCaseType')->willReturn($caseTypes);
		$store->method('rowId')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
		$store->method('readCaseType')->willReturnCallback(
			static function (string $caseTypeId) use ($caseTypes): array {
				foreach ($caseTypes as $caseType) {
					if (($caseType['id'] ?? '') === $caseTypeId) {
						return $caseType;
					}
				}

				return [];
			}
		);

		return new FieldRoleLedgerStore(appConfig: $appConfig, store: $store, declaration: new FieldRoleRuleDeclaration());
	}//end store()

	/**
	 * Nothing recorded reads as null; an empty ledger is recorded as `{}` and reads back as [].
	 *
	 * @return void
	 */
	public function testNoRecordIsNullAndAnEmptyLedgerIsRecorded(): void {
		$store = $this->store();

		$this->assertNull(actual: $store->recorded());
		$store->record(ledger: []);
		$this->assertSame(expected: '{}', actual: $this->config[FieldRoleLedgerStore::CONFIG_KEY]);
		$this->assertSame(expected: [], actual: $store->recorded());
	}//end testNoRecordIsNullAndAnEmptyLedgerIsRecorded()

	/**
	 * A record that does not decode to an array reads as none.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordReadsAsNone(): void {
		$this->config[FieldRoleLedgerStore::CONFIG_KEY] = '"a string"';

		$this->assertNull(actual: $this->store()->recorded());
	}//end testAnUnreadableRecordReadsAsNone()

	/**
	 * A rebuild takes published case types with rules, and skips drafts, rows
	 * without an id and types that declare nothing.
	 *
	 * @return void
	 */
	public function testARebuildReadsOnlyPublishedCaseTypesWithRules(): void {
		$rules = [['field' => 'zzTestNotes', 'rule' => 'hidden', 'heldBy' => ['dossiq-quality']]];
		$store = $this->store(caseTypes: [
			['id' => 'ct-1', 'fieldRoleRules' => $rules],
			['id' => 'ct-draft', 'isDraft' => true, 'fieldRoleRules' => $rules],
			['fieldRoleRules' => $rules],
			['id' => 'ct-none'],
		]);

		$this->assertSame(
			expected: ['ct-1' => ['zzTestNotes' => ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]]]],
			actual: $store->rebuilt()
		);
	}//end testARebuildReadsOnlyPublishedCaseTypesWithRules()

	/**
	 * What one case type declares is read from that case type alone; one
	 * that declares nothing, or is not there, declares no blocks.
	 *
	 * @return void
	 */
	public function testDeclaredByReadsThatCaseTypesBlocks(): void {
		$store = $this->store(caseTypes: [
			['id' => 'ct-1', 'fieldRoleRules' => [['field' => 'zzTestNotes', 'rule' => 'hidden', 'heldBy' => ['dossiq-quality']]]],
			['id' => 'ct-2', 'fieldRoleRules' => [['field' => 'other', 'rule' => 'hidden', 'heldBy' => ['someone']]]],
			['id' => 'ct-none'],
		]);

		$this->assertSame(
			expected: ['zzTestNotes' => ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]]],
			actual: $store->declaredBy(caseTypeId: 'ct-1')
		);
		$this->assertSame(expected: [], actual: $store->declaredBy(caseTypeId: 'ct-none'));
		$this->assertSame(expected: [], actual: $store->declaredBy(caseTypeId: 'ct-gone'));
	}//end testDeclaredByReadsThatCaseTypesBlocks()

	/**
	 * The unrecorded grants are every property grant the register does not declare.
	 *
	 * @return void
	 */
	public function testUnrecordedGrantsSkipTheRegistersOwn(): void {
		$grant = ['read' => [['group' => 'dossiq-risk-assessment']]];
		$orphan = ['update' => [['group' => 'dossiq-quality']]];
		$store = $this->store();

		$this->assertSame(
			expected: ['unrecorded' => ['confidentiality' => $orphan]],
			actual: $store->unrecorded(
				properties: [
					'riskLevel'       => ['type' => 'string', 'authorization' => $grant],
					'confidentiality' => ['type' => 'string', 'authorization' => $orphan],
					'title'           => ['type' => 'string'],
					'empty'           => ['type' => 'string', 'authorization' => []],
					'broken'          => 'not a definition',
				],
				base: ['riskLevel' => $grant]
			)
		);
		$this->assertSame(expected: [], actual: $store->unrecorded(properties: ['title' => ['type' => 'string']], base: []));
	}//end testUnrecordedGrantsSkipTheRegistersOwn()
}//end class
