<?php

/**
 * The write half of CaseFieldRoleProjector: what lands on the case schema.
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

use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\Access\FieldRoleLedger;
use OCA\Dossiq\Service\Access\FieldRoleLedgerStore;
use OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Settings\SchemaSlugResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Publishing writes a case type's rules into the ledger and the property
 * blocks in one schema update; nothing changed, no schema or no OpenRegister
 * writes nothing; a failing write is logged and answered false.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\CaseFieldRoleProjector::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\FieldRoleLedger::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\FieldRoleLedgerStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
class CaseFieldRoleProjectorWriteTest extends TestCase {

	/**
	 * Every logger call: level, message, context.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $logged = [];

	/**
	 * The case types readCaseType was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $read = [];

	/**
	 * Dossiq's app config, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Every case type everyCaseType answers.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $caseTypes = [];

	/**
	 * The ledger on record, decoded.
	 *
	 * @return mixed The ledger, or null when none is recorded.
	 */
	private function recordedLedger(): mixed {
		if (isset($this->config[FieldRoleLedgerStore::CONFIG_KEY]) === false) {
			return null;
		}

		return json_decode($this->config[FieldRoleLedgerStore::CONFIG_KEY], true);
	}//end recordedLedger()

	/**
	 * Put a ledger on record.
	 *
	 * @param array<string, mixed> $ledger The ledger.
	 *
	 * @return void
	 */
	private function recordLedger(array $ledger): void {
		$this->config[FieldRoleLedgerStore::CONFIG_KEY] = (string)json_encode((object)$ledger);
	}//end recordLedger()

	/**
	 * A case schema as OpenRegister's entity carries it.
	 *
	 * @param mixed $configuration What getConfiguration answers.
	 * @param mixed $properties    What getProperties answers.
	 *
	 * @return object The schema.
	 */
	private static function schema(mixed $configuration, mixed $properties): object {
		return new class ($configuration, $properties) {

			/**
			 * Constructor.
			 *
			 * @param mixed $configuration The configuration.
			 * @param mixed $properties    The properties.
			 */
			public function __construct(public mixed $configuration, public mixed $properties) {
			}//end __construct()

			/**
			 * The configuration.
			 *
			 * @return mixed
			 */
			public function getConfiguration(): mixed {
				return $this->configuration;
			}//end getConfiguration()

			/**
			 * The properties.
			 *
			 * @return mixed
			 */
			public function getProperties(): mixed {
				return $this->properties;
			}//end getProperties()

			/**
			 * Set the configuration.
			 *
			 * @param array<string, mixed> $configuration The configuration.
			 *
			 * @return void
			 */
			public function setConfiguration(array $configuration): void {
				$this->configuration = $configuration;
			}//end setConfiguration()

			/**
			 * Set the properties.
			 *
			 * @param array<string, mixed> $properties The properties.
			 *
			 * @return void
			 */
			public function setProperties(array $properties): void {
				$this->properties = $properties;
			}//end setProperties()
		};

	}//end schema()

	/**
	 * A schema mapper that records its updates, or throws on them.
	 *
	 * @param \Throwable|null $fails What update throws.
	 *
	 * @return object The mapper.
	 */
	private static function mapper(?\Throwable $fails = null): object {
		return new class ($fails) {

			/**
			 * The schemas updated.
			 *
			 * @var array<int, object>
			 */
			public array $updated = [];

			/**
			 * Constructor.
			 *
			 * @param \Throwable|null $fails What update throws.
			 */
			public function __construct(private readonly ?\Throwable $fails) {
			}//end __construct()

			/**
			 * Store the schema.
			 *
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				if ($this->fails !== null) {
					throw $this->fails;
				}

				$this->updated[] = $schema;
				return $schema;
			}//end update()
		};

	}//end mapper()

	/**
	 * The projector over a container holding $mapper and a resolver finding $schema.
	 *
	 * @param mixed                $mapper   What the container holds; false = no SchemaMapper.
	 * @param object|null          $schema   What the slug resolver finds.
	 * @param array<string, mixed> $caseType The stored case type.
	 *
	 * @return CaseFieldRoleProjector The projector.
	 */
	private function projector(mixed $mapper, ?object $schema, array $caseType = []): CaseFieldRoleProjector {
		$store = $this->createMock(CaseTypeStore::class);
		$store->method('readCaseType')->willReturnCallback(
			function (string $caseTypeId) use ($caseType): array {
				$this->read[] = $caseTypeId;
				return $caseType;
			}
		);
		$store->method('everyCaseType')->willReturnCallback(fn (): array => $this->caseTypes);
		$store->method('rowId')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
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
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->with('OCA\OpenRegister\Db\SchemaMapper')->willReturn($mapper !== false);
		$container->method('get')->with('OCA\OpenRegister\Db\SchemaMapper')->willReturn($mapper);
		$slugs = $this->createMock(SchemaSlugResolver::class);
		$slugs->method('resolve')->willReturnCallback(
			static function (object $schemaMapper, string $slug) use ($mapper, $schema): ?object {
				return ($schemaMapper === $mapper && $slug === 'case') ? $schema : null;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context];
				}
			);
		}

		$declaration = new FieldRoleRuleDeclaration();

		return new CaseFieldRoleProjector(
			ledger: new FieldRoleLedger(declaration: $declaration),
			records: new FieldRoleLedgerStore(appConfig: $appConfig, store: $store, declaration: $declaration),
			slugs: $slugs,
			fragments: new RegisterFragmentMerger(),
			container: $container,
			logger: $logger,
		);

	}//end projector()

	/**
	 * A case type hiding one field from all but one group.
	 *
	 * @return array<string, mixed> The case type.
	 */
	private static function hidingCaseType(): array {
		return [
			'id' => 'ct-1',
			'fieldRoleRules' => [['field' => 'zzTestNotes', 'rule' => 'hidden', 'heldBy' => ['dossiq-quality']]],
		];

	}//end hidingCaseType()

	/**
	 * A publish writes the case type's block into the ledger and onto the
	 * property, in one update, keeping the other configuration.
	 *
	 * @return void
	 */
	public function testAPublishWritesTheLedgerAndThePropertyInOneUpdate(): void {
		$mapper = self::mapper();
		$schema = self::schema(configuration: ['other' => 'kept'], properties: ['zzTestNotes' => ['type' => 'string']]);

		$this->assertTrue($this->projector(mapper: $mapper, schema: $schema, caseType: self::hidingCaseType())->publish(caseTypeId: 'ct-1'));

		$block = ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]];
		$this->assertSame(['ct-1'], $this->read);
		$this->assertSame([$schema], $mapper->updated);
		$this->assertSame(expected: ['other' => 'kept'], actual: $schema->configuration);
		$this->assertSame(expected: ['ct-1' => ['zzTestNotes' => $block]], actual: $this->recordedLedger());
		$this->assertSame(['type' => 'string', 'authorization' => $block], $schema->properties['zzTestNotes']);
		$this->assertSame([], $this->logged);
	}//end testAPublishWritesTheLedgerAndThePropertyInOneUpdate()

	/**
	 * Publishing what is already published writes nothing and answers false.
	 *
	 * @return void
	 */
	public function testARepeatedPublishWritesNothing(): void {
		$mapper = self::mapper();
		$schema = self::schema(configuration: [], properties: ['zzTestNotes' => ['type' => 'string']]);
		$projector = $this->projector(mapper: $mapper, schema: $schema, caseType: self::hidingCaseType());

		$this->assertTrue($projector->publish(caseTypeId: 'ct-1'));
		$this->assertFalse($projector->publish(caseTypeId: 'ct-1'));
		$this->assertCount(1, $mapper->updated);
	}//end testARepeatedPublishWritesNothing()

	/**
	 * Withdrawing the last rule drops the ledger key from the configuration.
	 *
	 * @return void
	 */
	public function testWithdrawingTheLastRuleDropsTheLedgerKey(): void {
		$block = ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]];
		$mapper = self::mapper();
		$this->recordLedger(ledger: ['ct-1' => ['zzTestNotes' => $block]]);
		$schema = self::schema(
			configuration: ['other' => 'kept'],
			properties: ['zzTestNotes' => ['type' => 'string', 'authorization' => $block]]
		);

		$this->assertTrue($this->projector(mapper: $mapper, schema: $schema, caseType: ['id' => 'ct-1'])->publish(caseTypeId: 'ct-1'));

		$this->assertSame(['other' => 'kept'], $schema->configuration);
		$this->assertSame(expected: [], actual: $this->recordedLedger());
		$this->assertSame(['type' => 'string'], $schema->properties['zzTestNotes']);
	}//end testWithdrawingTheLastRuleDropsTheLedgerKey()

	/**
	 * A deleted case type's rules leave the ledger and the property without
	 * reading the (gone) case type; another type's grant on the same field stays.
	 *
	 * @return void
	 */
	public function testWithdrawingADeletedCaseTypeKeepsTheOthers(): void {
		$gone = ['update' => [['group' => 'dossiq-quality']]];
		$kept = ['update' => [['group' => 'dossiq-legal']]];
		$both = ['update' => [['group' => 'dossiq-quality'], ['group' => 'dossiq-legal']]];
		$mapper = self::mapper();
		$this->recordLedger(ledger: ['ct-1' => ['confidentiality' => $gone], 'ct-2' => ['confidentiality' => $kept]]);
		$schema = self::schema(
			configuration: [],
			properties: ['confidentiality' => ['type' => 'string', 'authorization' => $both]]
		);
		$projector = $this->projector(mapper: $mapper, schema: $schema, caseType: self::hidingCaseType());

		$this->assertTrue(condition: $projector->withdraw(caseTypeId: 'ct-1'));
		$this->assertFalse(condition: $projector->withdraw(caseTypeId: ''));

		$this->assertSame(expected: [], actual: $this->read);
		$this->assertSame(expected: ['ct-2' => ['confidentiality' => $kept]], actual: $this->recordedLedger());
		$this->assertSame(expected: ['type' => 'string', 'authorization' => $kept], actual: $schema->properties['confidentiality']);
	}//end testWithdrawingADeletedCaseTypeKeepsTheOthers()

	/**
	 * A reapply republishes the stored ledger without reading a case type,
	 * restoring a block somebody removed from the property.
	 *
	 * @return void
	 */
	public function testAReapplyRestoresTheLedgerWithoutReadingACaseType(): void {
		$block = ['update' => [['group' => 'dossiq-quality']]];
		$mapper = self::mapper();
		$this->recordLedger(ledger: ['ct-1' => ['zzTestNotes' => $block]]);
		$schema = self::schema(
			configuration: [],
			properties: ['zzTestNotes' => ['type' => 'string']]
		);

		$this->assertTrue($this->projector(mapper: $mapper, schema: $schema)->reapply());

		$this->assertSame([], $this->read);
		$this->assertSame(expected: ['ct-1' => ['zzTestNotes' => $block]], actual: $this->recordedLedger());
		$this->assertSame(['type' => 'string', 'authorization' => $block], $schema->properties['zzTestNotes']);
	}//end testAReapplyRestoresTheLedgerWithoutReadingACaseType()

	/**
	 * With no ledger on record, a grant no published case type declares comes
	 * off, the register's own grant stays, and an empty ledger is recorded so
	 * the next projection does not rebuild again.
	 *
	 * This is the instance that ran the schema-configuration ledger, which
	 * OpenRegister dropped on every save: field-rules.spec.ts left
	 * `confidentiality` restricted to dossiq-quality after its case type was
	 * deleted, and every later write of it answered 403.
	 *
	 * @return void
	 */
	public function testAnOrphanedGrantComesOffWhenNoLedgerIsRecorded(): void {
		$orphan = ['update' => [['group' => 'dossiq-quality']]];
		$mapper = self::mapper();
		$schema = self::schema(
			configuration: [],
			properties: [
				'confidentiality' => ['type' => 'string', 'authorization' => $orphan],
				'zzTestNotes'     => ['type' => 'string'],
			]
		);

		$this->assertTrue(condition: $this->projector(mapper: $mapper, schema: $schema)->reapply());

		$this->assertSame(expected: ['type' => 'string'], actual: $schema->properties['confidentiality']);
		$this->assertSame(expected: [], actual: $this->recordedLedger());
		$this->assertSame(expected: [], actual: $this->read);
	}//end testAnOrphanedGrantComesOffWhenNoLedgerIsRecorded()

	/**
	 * A rebuild keeps what a published case type declares and clears what only a
	 * draft declares, because only a publish projects.
	 *
	 * @return void
	 */
	public function testARebuildKeepsAPublishedCaseTypesGrantAndClearsADraftsOne(): void {
		$block = ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]];
		$this->caseTypes = [
			self::hidingCaseType(),
			['id' => 'ct-draft', 'isDraft' => true, 'fieldRoleRules' => [['field' => 'zzOther', 'rule' => 'hidden', 'heldBy' => ['dossiq-legal']]]],
		];
		$mapper = self::mapper();
		$schema = self::schema(
			configuration: [],
			properties: [
				'zzTestNotes' => ['type' => 'string', 'authorization' => $block],
				'zzOther'     => ['type' => 'string', 'authorization' => ['read' => [['group' => 'dossiq-legal']]]],
			]
		);

		$this->assertTrue(condition: $this->projector(mapper: $mapper, schema: $schema)->reapply());

		$this->assertSame(expected: ['type' => 'string', 'authorization' => $block], actual: $schema->properties['zzTestNotes']);
		$this->assertSame(expected: ['type' => 'string'], actual: $schema->properties['zzOther']);
		$this->assertSame(expected: ['ct-1' => ['zzTestNotes' => $block]], actual: $this->recordedLedger());
	}//end testARebuildKeepsAPublishedCaseTypesGrantAndClearsADraftsOne()

	/**
	 * A deleted case type's rule comes off on an instance with no record, which
	 * is the withdrawal that could never work while the ledger lived on the schema.
	 *
	 * @return void
	 */
	public function testAWithdrawalWithoutARecordClearsTheDeletedTypesGrant(): void {
		$mapper = self::mapper();
		$schema = self::schema(
			configuration: [],
			properties: ['confidentiality' => ['type' => 'string', 'authorization' => ['update' => [['group' => 'dossiq-quality']]]]]
		);

		$this->assertTrue(condition: $this->projector(mapper: $mapper, schema: $schema)->withdraw(caseTypeId: 'ct-gone'));

		$this->assertSame(expected: ['type' => 'string'], actual: $schema->properties['confidentiality']);
		$this->assertSame(expected: [], actual: $this->recordedLedger());
	}//end testAWithdrawalWithoutARecordClearsTheDeletedTypesGrant()

	/**
	 * A ledger still found in the schema configuration is read, moved to the
	 * record, and removed from the configuration.
	 *
	 * @return void
	 */
	public function testALedgerInTheSchemaConfigurationMovesToTheRecord(): void {
		$block = ['update' => [['group' => 'dossiq-quality']]];
		$mapper = self::mapper();
		$schema = self::schema(
			configuration: ['other' => 'kept', CaseFieldRoleProjector::LEDGER_KEY => ['ct-1' => ['zzTestNotes' => $block]]],
			properties: ['zzTestNotes' => ['type' => 'string', 'authorization' => $block]]
		);

		$this->assertTrue(condition: $this->projector(mapper: $mapper, schema: $schema)->reapply());

		$this->assertSame(expected: ['other' => 'kept'], actual: $schema->configuration);
		$this->assertSame(expected: ['type' => 'string', 'authorization' => $block], actual: $schema->properties['zzTestNotes']);
		$this->assertSame(expected: ['ct-1' => ['zzTestNotes' => $block]], actual: $this->recordedLedger());
	}//end testALedgerInTheSchemaConfigurationMovesToTheRecord()

	/**
	 * A record that does not decode is rebuilt, never read as "nothing projected".
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordIsRebuilt(): void {
		$this->config[FieldRoleLedgerStore::CONFIG_KEY] = 'not json';
		$this->caseTypes = [self::hidingCaseType()];
		$mapper = self::mapper();
		$schema = self::schema(configuration: [], properties: ['zzTestNotes' => ['type' => 'string']]);

		$this->assertTrue(condition: $this->projector(mapper: $mapper, schema: $schema)->reapply());

		$this->assertSame(
			expected: ['ct-1' => ['zzTestNotes' => ['update' => [['group' => 'dossiq-quality']], 'read' => [['group' => 'dossiq-quality']]]]],
			actual: $this->recordedLedger()
		);
	}//end testAnUnreadableRecordIsRebuilt()

	/**
	 * A schema whose configuration and properties are not arrays reads as empty.
	 *
	 * @return void
	 */
	public function testNonArrayConfigurationAndPropertiesReadAsEmpty(): void {
		$mapper = self::mapper();
		$schema = self::schema(configuration: null, properties: 'broken');

		$this->assertFalse($this->projector(mapper: $mapper, schema: $schema)->reapply());
		$this->assertSame([], $mapper->updated);
	}//end testNonArrayConfigurationAndPropertiesReadAsEmpty()

	/**
	 * An empty case type id is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAnEmptyCaseTypeIdPublishesNothing(): void {
		$mapper = self::mapper();

		$this->assertFalse($this->projector(mapper: $mapper, schema: self::schema(configuration: [], properties: []))->publish(caseTypeId: ''));
		$this->assertSame([], $this->read);
		$this->assertSame([], $mapper->updated);
	}//end testAnEmptyCaseTypeIdPublishesNothing()

	/**
	 * Without OpenRegister's SchemaMapper nothing is written and that is
	 * logged as information, not as an error.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsPublished(): void {
		$this->assertFalse($this->projector(mapper: false, schema: null, caseType: self::hidingCaseType())->publish(caseTypeId: 'ct-1'));

		$this->assertSame(
			[['info', 'Dossiq: no OpenRegister SchemaMapper, so the per-role field rules were not published', []]],
			$this->logged
		);
	}//end testWithoutOpenRegisterNothingIsPublished()

	/**
	 * A container entry that is not an object, or no case schema, writes nothing.
	 *
	 * @return void
	 */
	public function testNoMapperObjectOrNoCaseSchemaWritesNothing(): void {
		$this->assertFalse($this->projector(mapper: 'not a mapper', schema: null, caseType: self::hidingCaseType())->publish(caseTypeId: 'ct-1'));

		$mapper = self::mapper();
		$this->assertFalse($this->projector(mapper: $mapper, schema: null, caseType: self::hidingCaseType())->publish(caseTypeId: 'ct-1'));
		$this->assertSame([], $mapper->updated);
		$this->assertSame([], $this->logged);
	}//end testNoMapperObjectOrNoCaseSchemaWritesNothing()

	/**
	 * A failing update is logged as an error naming the case type and answers false.
	 *
	 * @return void
	 */
	public function testAFailingUpdateIsLoggedAndFalse(): void {
		$schema = self::schema(configuration: [], properties: ['zzTestNotes' => ['type' => 'string']]);

		$this->assertFalse($this->projector(mapper: self::mapper(fails: new RuntimeException('read-only db')), schema: $schema, caseType: self::hidingCaseType())->publish(caseTypeId: 'ct-1'));

		$this->assertSame(
			[['error', 'Dossiq: could not publish the per-role field rules onto the case schema', ['caseType' => 'ct-1', 'exception' => 'read-only db']]],
			$this->logged
		);
	}//end testAFailingUpdateIsLoggedAndFalse()
}//end class
