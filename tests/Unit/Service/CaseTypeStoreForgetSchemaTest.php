<?php

/**
 * A write forgets only the store's reads of the schema it wrote to.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CaseTypeStore::forgetSchema().
 */
class CaseTypeStoreForgetSchemaTest extends TestCase {
	/**
	 * Counts the reads that reach OpenRegister.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The store under test.
	 *
	 * @var CaseTypeStore
	 */
	private CaseTypeStore $store;

	/**
	 * Build a store over a counting object service; case types live in schema 43.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * Reads that reached OpenRegister.
			 *
			 * @var integer
			 */
			public int $reads = 0;

			/**
			 * Answer one case type.
			 *
			 * @param mixed $id      The id.
			 * @param mixed $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(mixed $id, mixed $options=null): array {
				unset($options);
				$this->reads++;
				return ['id' => $id, 'title' => 'Bouw'];
			}//end find()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => '28', 'case_type_schema' => '43'][$key] ?? ''
		);

		$this->store = new CaseTypeStore(settingsService: $settings);
	}//end setUp()

	/**
	 * A case written after its case type was read leaves that read kept.
	 *
	 * @return void
	 */
	public function testAWriteToAnotherSchemaKeepsTheRead(): void {
		$this->store->readCaseType(caseTypeId: 'ct-1');
		$this->store->forgetSchema(schemaId: '50');
		$this->store->readCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 1, actual: $this->objects->reads);
	}//end testAWriteToAnotherSchemaKeepsTheRead()

	/**
	 * A written case type is read again.
	 *
	 * @return void
	 */
	public function testAWriteToTheReadSchemaForgetsIt(): void {
		$this->store->readCaseType(caseTypeId: 'ct-1');
		$this->store->forgetSchema(schemaId: '43');
		$this->store->readCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 2, actual: $this->objects->reads);
	}//end testAWriteToTheReadSchemaForgetsIt()

	/**
	 * An unknown schema forgets everything, as forget() does.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaForgetsEverything(): void {
		$this->store->readCaseType(caseTypeId: 'ct-1');
		$this->store->forgetSchema(schemaId: ' ');
		$this->store->readCaseType(caseTypeId: 'ct-1');

		$this->assertSame(expected: 2, actual: $this->objects->reads);
	}//end testAnUnknownSchemaForgetsEverything()
}//end class
