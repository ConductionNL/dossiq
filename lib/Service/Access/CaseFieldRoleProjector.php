<?php

/**
 * Publish what a case type's roles may see and change, onto the case schema.
 *
 * The role half of the field rules. The status half
 * ({@see \OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector}) writes the
 * lifecycle `states` block; this one writes `properties.<field>.authorization`,
 * which is where OpenRegister's `PropertyRbacHandler` reads field-level
 * security from. The two are published at the same moment, from the same case
 * type, and enforced by the same app.
 *
 * 🔴 THE PROPERTY BLOCK IS WHAT WITHHOLDS THE FIELD FROM A ROLE'S READ. A
 * lifecycle rule only applies while the case is in a state the case type
 * declares. A case sitting in a state nobody declared — a type mid-edit, a
 * status row deleted, a case migrated in — would hand the field to exactly the
 * role the rule exists to keep it from, and nothing would report it. The
 * property block has no state in it, so it answers in every state and on every
 * read path OpenRegister has: single get, list, search, export and nested
 * expansion all pass through `filterReadableProperties()`.
 *
 * 🔴 IT MERGES PER PROPERTY AND NEVER REPLACES THE BLOCK. Every case type on
 * the instance projects onto the same `case` schema, and the register JSON
 * declares authorization of its own on that schema (`riskAssessment` and
 * `riskLevel`, register.d/38-markers-and-assessments.json). A writer that
 * replaced a property's authorization would silently unpublish the other case
 * types' rules, or the register's, and nothing would error: the field would
 * simply start being returned again.
 *
 * 🔴 THE LEDGER IS WHAT LETS A RULE COME OFF AGAIN. Merging alone can only ever
 * add, so a case type whose last rule was deleted would keep restricting the
 * field forever. The ledger records what each case type currently projects,
 * keyed by case type uuid, so a publish can drop what that type no longer
 * declares and leave every other key alone. It lives in dossiq's app config
 * ({@see FieldRoleLedgerStore}), not on the schema: OpenRegister keeps only the
 * schema configuration keys it knows and dropped the old
 * `configuration.x-dossiq-field-roles` on every save, so no rule could ever be
 * withdrawn (live-dossiq-1, 7 Dec 2026). A ledger that was never recorded is
 * rebuilt from the published case types, and the grants it cannot account for
 * are cleared.
 *
 * The register import rewrites the PROPERTIES from the register JSON, which
 * would hand every withheld field back to everyone in silence; that is why
 * {@see reapply()} runs on every reconcile.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/security-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Settings\SchemaSlugResolver;
use OCA\Dossiq\Service\Support\ReadsLooseValues;
use OCA\Dossiq\Service\Support\ReadsMergedRegisterConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Projects a case type's per-role field rules onto the live case schema.
 *
 * @spec openspec/specs/security-hardening/spec.md
 */
class CaseFieldRoleProjector implements CaseFieldRoleProjectorInterface {

	use ReadsMergedRegisterConfig;
	use ReadsLooseValues {
		looseList as private arrayOf;
	}

	/**
	 * The schema the rules are published onto.
	 */
	public const CASE_SCHEMA_SLUG = 'case';

	/**
	 * The schema configuration key the ledger was once written to.
	 *
	 * OpenRegister drops it on save; it is only removed when found.
	 */
	public const LEDGER_KEY = 'x-dossiq-field-roles';

	/**
	 * The property key OpenRegister reads field-level security from.
	 */
	public const AUTHORIZATION_KEY = 'authorization';

	/**
	 * The same block as the register JSON spells it: the import refuses an
	 * unrecognised key unless it is `x-`-prefixed.
	 */
	public const DECLARED_AUTHORIZATION_KEY = 'x-openregister-authorization';

	/**
	 * OpenRegister's schema mapper, by the name the container knows it under.
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param CaseTypeStore          $store       Reads the case type row.
	 * @param FieldRoleRuleDeclaration $declaration Turns one case type's rules into OpenRegister's shape.
	 * @param FieldRoleLedger        $ledger      Merges the record onto the properties.
	 * @param FieldRoleLedgerStore   $records     Keeps the record.
	 * @param SchemaSlugResolver     $slugs       Resolves the case schema inside our own register.
	 * @param RegisterFragmentMerger $fragments   Folds the register fragments onto the base JSON.
	 * @param ContainerInterface     $container   The DI container, for OpenRegister's SchemaMapper.
	 * @param LoggerInterface        $logger      The logger.
	 */
	public function __construct(
		private readonly CaseTypeStore $store,
		private readonly FieldRoleRuleDeclaration $declaration,
		private readonly FieldRoleLedger $ledger,
		private readonly FieldRoleLedgerStore $records,
		private readonly SchemaSlugResolver $slugs,
		private readonly RegisterFragmentMerger $fragments,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish one case type's role rules onto the live case schema.
	 *
	 * Answers whether the schema was written. A failure is logged and answered
	 * false: publication of a case type must not fail because an instance's
	 * OpenRegister cannot take the block, and the declarations survive on the
	 * row for the next publish.
	 *
	 * @param string $caseTypeId The case type UUID.
	 *
	 * @return bool True when the schema was rewritten.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function publish(string $caseTypeId): bool {
		if ($caseTypeId === '') {
			return false;
		}

		$own = $this->declaration->propertyAuthorization(
			caseType: $this->store->readCaseType(caseTypeId: $caseTypeId)
		);

		return $this->write(caseTypeId: $caseTypeId, own: $own);
	}//end publish()

	/**
	 * Put the ledger's grants back onto the properties.
	 *
	 * Called after the register import, which rewrites a schema's `properties`
	 * from the register JSON and therefore drops every grant this class
	 * projected. Nothing errors when that happens: the field simply starts
	 * being returned to the role it was withheld from, on every read, until
	 * somebody happens to publish the case type again. That is the silent
	 * disclosure this method exists to close, and it is why it runs on every
	 * reconcile rather than on a version gate.
	 *
	 * @return bool True when the schema was rewritten.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	#[Override]
	public function reapply(): bool {
		return $this->write(caseTypeId: '', own: []);
	}//end reapply()

	/**
	 * Take a deleted case type's rules off the case schema.
	 *
	 * Every case type projects onto the one shared `case` schema, so a rule
	 * that stays after its case type is gone keeps restricting the field on
	 * EVERY case: a later write of it answers 403 for everybody outside the
	 * named groups, administrators included. A publish cannot do this, because
	 * nothing publishes a case type that no longer exists.
	 *
	 * @param string $caseTypeId The deleted case type's UUID.
	 *
	 * @return bool True when the schema was rewritten.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	#[Override]
	public function withdraw(string $caseTypeId): bool {
		if ($caseTypeId === '') {
			return false;
		}

		return $this->write(caseTypeId: $caseTypeId, own: []);
	}//end withdraw()

	/**
	 * The authorization the register JSON declares on the case schema.
	 *
	 * Read from the fragment-merged JSON rather than subtracted from the live
	 * schema. Subtracting the ledger from what is live would work until a case
	 * type happened to name the same group the register already grants: the
	 * group would be counted as projected, withdrawing the case type's rule
	 * would take the register's own grant with it, and `riskAssessment` would
	 * quietly become readable by everyone.
	 *
	 * @return array<string, mixed> The declared blocks, by property name.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	public function registerBase(): array {
		$configData = $this->mergedRegisterConfig();
		if ($configData === null) {
			return [];
		}

		$properties = ($configData['components']['schemas'][self::CASE_SCHEMA_SLUG]['properties'] ?? []);
		if (is_array($properties) === false) {
			return [];
		}

		return $this->declaredBlocks(properties: $properties);
	}//end registerBase()

	/**
	 * The non-empty authorization block of every case property that declares one.
	 *
	 * @param array<mixed> $properties The case schema's properties.
	 *
	 * @return array<string, mixed> The declared blocks, by property name.
	 */
	private function declaredBlocks(array $properties): array {
		$base = [];
		foreach ($properties as $field => $definition) {
			$block = ($definition[self::DECLARED_AUTHORIZATION_KEY] ?? $definition[self::AUTHORIZATION_KEY] ?? null);
			if (is_array($block) === true && $block !== []) {
				$base[(string)$field] = $block;
			}
		}

		return $base;
	}//end declaredBlocks()

	/**
	 * Write the ledger and the properties back, answering whether it landed.
	 *
	 * @param string               $caseTypeId The case type being published, or '' for a reapply.
	 * @param array<string, mixed> $own        What that case type now projects.
	 *
	 * @return bool True when the schema was written.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function write(string $caseTypeId, array $own): bool {
		// 🔴 ASKED, NOT CAUGHT. An absent OpenRegister is the ordinary state of
		// an instance that does not run one, and answering it with a swallowed
		// exception makes "this app is not installed" indistinguishable from
		// "the write failed" in the logs. `has()` asks the question directly.
		if ($this->container->has(self::SCHEMA_MAPPER) === false) {
			$this->logger->info(
				'Dossiq: no OpenRegister SchemaMapper, so the per-role field rules were not published'
			);
			return false;
		}

		try {
			return $this->writeToSchema(caseTypeId: $caseTypeId, own: $own);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: could not publish the per-role field rules onto the case schema',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end write()

	/**
	 * Compute and store the ledger and the properties, letting failure throw.
	 *
	 * Split from {@see write()} so the whole gesture, the container lookup
	 * included, sits inside ONE try. A resolve outside it answered null from a
	 * catch of its own, which reads in the logs as an app that is not installed
	 * whatever actually went wrong.
	 *
	 * @param string               $caseTypeId The case type being published, or '' for a reapply.
	 * @param array<string, mixed> $own        What that case type now projects.
	 *
	 * @return bool True when the schema was written.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function writeToSchema(string $caseTypeId, array $own): bool {
		$resolved = $this->mapperAndCaseSchema();
		if ($resolved === null) {
			return false;
		}

		[$schemaMapper, $schema] = $resolved;

		return $this->projectOnto(schemaMapper: $schemaMapper, schema: $schema, caseTypeId: $caseTypeId, own: $own);
	}//end writeToSchema()

	/**
	 * Compute the ledger and the properties and update the schema when either changed.
	 *
	 * @param object               $schemaMapper The schema mapper.
	 * @param object               $schema       The case schema.
	 * @param string               $caseTypeId   The case type being published, or '' for a reapply.
	 * @param array<string, mixed> $own          What that case type now projects.
	 *
	 * @return bool True when the schema was written.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function projectOnto(object $schemaMapper, object $schema, string $caseTypeId, array $own): bool {
		$configuration = $this->arrayOf(value: $schema->getConfiguration());
		$properties = $this->arrayOf(value: $schema->getProperties());

		[$ledger, $previous] = $this->ledgerOnRecord(configuration: $configuration, properties: $properties);
		[$updatedLedger, $updatedProperties] = $this->projected(
			caseTypeId: $caseTypeId,
			own: $own,
			ledger: $ledger,
			previous: $previous,
			properties: $properties
		);

		$rewritten = false;
		if ($updatedProperties !== $properties || array_key_exists(self::LEDGER_KEY, $configuration) === true) {
			unset($configuration[self::LEDGER_KEY]);
			$schema->setConfiguration($configuration);
			$schema->setProperties($updatedProperties);
			$schemaMapper->update($schema);
			$rewritten = true;
		}

		// Recorded after the schema write, so a write that throws leaves the
		// old record standing and the next projection tries again from it.
		if ($updatedLedger !== $this->records->recorded()) {
			$this->records->record(ledger: $updatedLedger);
		}

		return $rewritten;
	}//end projectOnto()

	/**
	 * The ledger to project from, and the one it replaces.
	 *
	 * With a record, both are the record. Without one (an instance that ran
	 * the schema-configuration ledger OpenRegister never kept), the ledger is
	 * rebuilt from the published case types and the one it replaces is every
	 * case property grant the register does not declare, so a grant nobody
	 * declares any more comes off.
	 *
	 * @param array<string, mixed> $configuration The case schema's configuration.
	 * @param array<string, mixed> $properties    The case schema's properties.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The ledger and the previous one.
	 */
	private function ledgerOnRecord(array $configuration, array $properties): array {
		$recorded = $this->records->recorded();
		if ($recorded !== null) {
			return [$recorded, $recorded];
		}

		$legacy = $this->arrayOf(value: ($configuration[self::LEDGER_KEY] ?? []));
		if ($legacy !== []) {
			return [$legacy, $legacy];
		}

		return [
			$this->records->rebuilt(),
			$this->records->unrecorded(properties: $properties, base: $this->registerBase()),
		];
	}//end ledgerOnRecord()

	/**
	 * The ledger with this case type's projection, and the properties that ledger implies.
	 *
	 * @param string               $caseTypeId The case type UUID, '' for a reapply.
	 * @param array<string, mixed> $own        This case type's blocks.
	 * @param array<string, mixed> $ledger     The ledger to project from.
	 * @param array<string, mixed> $previous   The ledger it replaces.
	 * @param array<string, mixed> $properties The case schema's properties.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The ledger and the properties.
	 */
	private function projected(string $caseTypeId, array $own, array $ledger, array $previous, array $properties): array {
		$updatedLedger = $this->ledger->ledgerWith(
			ledger: $ledger,
			caseTypeId: $caseTypeId,
			own: $own
		);

		$updatedProperties = $this->ledger->propertiesWith(
			properties: $properties,
			base: $this->registerBase(),
			ledger: $updatedLedger,
			previous: $previous
		);

		return [$updatedLedger, $updatedProperties];
	}//end projected()

	/**
	 * OpenRegister's schema mapper and the case schema, or null when either is missing.
	 *
	 * @return array{0: object, 1: object}|null The mapper and the schema.
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function mapperAndCaseSchema(): ?array {
		$schemaMapper = $this->container->get(self::SCHEMA_MAPPER);
		if (is_object($schemaMapper) === false) {
			return null;
		}

		$schema = $this->slugs->resolve(schemaMapper: $schemaMapper, slug: self::CASE_SCHEMA_SLUG);
		if ($schema === null) {
			return null;
		}

		return [$schemaMapper, $schema];
	}//end mapperAndCaseSchema()
}//end class
