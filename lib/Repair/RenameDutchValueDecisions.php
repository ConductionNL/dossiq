<?php

/**
 * Repair step decisions — translate stored Dutch enum VALUES to English.
 *
 * Every predicate the value migration needs, with no database in sight. The
 * step itself reaches storage through ValueMigrationPort, so everything that
 * can be got wrong is exercised by ordinary unit tests.
 *
 * Scope note: the ZGW and StUF adapter layers are deliberately absent from this
 * map. Their vocabulary is the STANDARD's, which is Dutch by statute, and it
 * travels on the wire — translating it would break the mapping the adapter
 * exists to perform. `LoadDefaultZgwMappings` keeps `openbaar`, `zaak` and the
 * rest exactly as ZGW spells them.
 *
 * That note was written and then contradicted by the map below it, for four
 * properties and seventeen values, until dossiq#1841. The rule only became
 * enforceable once `ShippedEnumValueConformanceTest` asked the schemas rather
 * than the docblock: a rewrite is wrong when the schema DECLARES the value it
 * rewrites from and REFUSES the one it rewrites to. All seventeen were, and
 * not one schema in the merged register declared any replacement, so nothing
 * needed them:
 *
 * - `confidentiality` on case, caseType, document and documentType, and
 *   `vertrouwelijkheidaanduiding` on informatieobject and informatieobjecttype.
 *   Both spell the ZGW Vertrouwelijkheidaanduiding. `LoadDefaultZgwMappings`
 *   declares an IDENTITY valueMapping for them in both directions, so the
 *   internal value IS the wire value; `InformatieobjectAccessGuard::HIERARCHY`
 *   and `ZgwAuthMiddleware::CONFIDENTIALITY_ORDER` both rank the Dutch eight.
 *   The guard fails CLOSED on a value it cannot rank, so rewriting `openbaar`
 *   to `public` reclassified the most public documents this app holds as the
 *   most secret, and `isConfidentialityAllowed()` answered false for every ZGW
 *   consumer.
 * - `stufMessage.status`. `StufMessageHandler` writes `verzonden` and
 *   `wacht_op_retry`, `StufAuditLog.vue` filters on the Dutch four, and the
 *   schema declares them. Only this map disagreed.
 * - `zaaksysteemMapping.synchronisationStatus`. `StufCaseMappingStore` writes
 *   `in_sync` against the same Dutch enum.
 *
 * The damage is not theoretical: this map rewrites STORED rows by column on
 * every upgrade, so all 28 shipped cases and every caseType, document and
 * informatieobject on an upgraded instance held a value their own schema
 * refused. `RealignStatutoryVocabulary` moves them back.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

/**
 * Pure predicates for the Dutch-to-English value migration.
 *
 * @spec exclude Predicate of the Dutch-to-English vocabulary migration.
 */
class RenameDutchValueDecisions {

	/**
	 * The value map file, next to this class.
	 *
	 * @var string
	 */
	private const VALUE_MAP_FILE = __DIR__.'/rename-dutch-values.json';

	/**
	 * The decoded value map, read once per request.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private static ?array $valueMap = null;

	/**
	 * Property => stored Dutch value => English replacement.
	 *
	 * Keyed by the PROPERTY that declares the enum, never by the word alone.
	 * The Awb outcome vocabulary is three distinct words and stays three:
	 * `gegrond` (upheld), `ongegrond` (dismissed on the merits) and
	 * `niet-ontvankelijk` (inadmissible — not considered at all). The map lives
	 * in `rename-dutch-values.json`; its `notes` say why a word is absent.
	 *
	 * @return array<string, array<string, string>> The value map.
	 *
	 * @spec exclude Predicate of the Dutch-to-English vocabulary migration.
	 */
	public static function valueMap(): array {
		if (self::$valueMap === null) {
			$decoded        = json_decode((string) file_get_contents(self::VALUE_MAP_FILE), true, 512, JSON_THROW_ON_ERROR);
			self::$valueMap = $decoded['valueMap'];
		}

		return self::$valueMap;
	}//end valueMap()

	/**
	 * Convert a property name to the column MagicMapper materialised.
	 *
	 * Mirrors `MagicMapper::sanitizeColumnName()`, which applies ONLY the
	 * ([a-z0-9])([A-Z]) boundary — there is no acronym rule. Spell it any other
	 * way and every UPDATE matches nothing while the step reports success.
	 *
	 * @param string $name Property name.
	 *
	 * @return string Column name.
	 *
	 * @spec exclude Predicate of the Dutch-to-English vocabulary migration.
	 */
	public function columnFor(string $name): string {
		$column = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name);
		$column = strtolower((string)$column);
		$column = preg_replace('/[^a-z0-9_]/', '_', $column);
		$column = preg_replace('/_+/', '_', (string)$column);

		return rtrim((string)$column, '_');
	}//end columnFor()

	/**
	 * Work out which value rewrites a table actually needs.
	 *
	 * A property whose column the table does not have is skipped: shard tables
	 * are per-schema, so most carry only a few of the mapped columns, and an
	 * UPDATE against a missing column is an error rather than a no-op.
	 *
	 * @param array<string, array<string, string>> $valueMap Property => old => new.
	 * @param array<int, string> $columns Columns the table has.
	 *
	 * @return array<int, array{column: string, old: string, new: string}>
	 *
	 * @spec exclude Predicate of the Dutch-to-English vocabulary migration.
	 */
	public function plannedRewrites(array $valueMap, array $columns): array {
		$planned = [];

		foreach ($valueMap as $property => $values) {
			$column = $this->columnFor(name: $property);
			if (in_array($column, $columns, true) === false) {
				continue;
			}

			foreach ($values as $old => $new) {
				$planned[] = [
					'column' => $column,
					'old' => (string)$old,
					'new' => $new,
				];
			}
		}

		return $planned;
	}//end plannedRewrites()

	/**
	 * Pull a single column out of information_schema rows.
	 *
	 * Defensive: a null cell yields an empty string rather than a TypeError
	 * inside a repair step, where an exception aborts the upgrade.
	 *
	 * @param array<int, array<string, mixed>> $rows Result rows.
	 * @param string $key Column to read.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude Predicate of the Dutch-to-English vocabulary migration.
	 */
	public function column(array $rows, string $key): array {
		return array_map(static fn (array $row): string => (string)($row[$key] ?? ''), $rows);
	}//end column()

	/**
	 * The line the step reports when there is nothing to migrate.
	 *
	 * @return string
	 *
	 * @spec exclude Operator-facing text of the vocabulary migration.
	 */
	public function nothingToDoMessage(): string {
		return 'RenameDutchValues: no dossiq shard tables on this install; nothing to do.';
	}//end nothingToDoMessage()

	/**
	 * The line the step reports after migrating.
	 *
	 * @param int $updated Rows rewritten.
	 *
	 * @return string
	 *
	 * @spec exclude Operator-facing text of the vocabulary migration.
	 */
	public function summaryMessage(int $updated): string {
		return sprintf('RenameDutchValues: %d row value(s) translated.', $updated);
	}//end summaryMessage()

	/**
	 * Map entries whose replacement differs from the source by CASE alone.
	 *
	 * Such an entry translates nothing while still producing a diff, so it reads
	 * as a translation that was made; where the source is an identifier it
	 * renames the identifier instead. Returned rather than thrown so the caller
	 * decides; the test asserts empty.
	 *
	 * @param array<string, array<string, string>> $valueMap Property => old => new.
	 *
	 * @return array<int, string> One "property: old -> new" line per offender.
	 *
	 * @spec exclude Self-check on the vocabulary migration's own map.
	 */
	public function caseOnlyEntries(array $valueMap): array {
		$offenders = [];

		foreach ($valueMap as $property => $values) {
			foreach ($values as $old => $new) {
				$normalise = static fn (string $value): string
					=> strtolower((string)preg_replace('/[^a-z0-9]/i', '', $value));
				if ($normalise((string)$old) !== $normalise($new)) {
					continue;
				}

				$offenders[] = sprintf('%s: %s -> %s', (string)$property, (string)$old, $new);
			}
		}

		return $offenders;
	}//end caseOnlyEntries()
}//end class
