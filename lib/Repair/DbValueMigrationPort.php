<?php

/**
 * Database adapter for the Dutch-to-English value migration.
 *
 * Table discovery goes through information_schema rather than IDBConnection,
 * for the reason RenameDutchColumns records: OCP\IDBConnection exposes neither
 * getSchema() nor getPrefix(), and `getTableName('')` yields the literal
 * `*PREFIX*` placeholder, which a raw information_schema string never resolves.
 * Matching therefore anchors on the `openregister_table_` marker.
 *
 * Every failure is logged and swallowed. A repair step runs during upgrade; an
 * exception here aborts the upgrade, which is a far worse outcome than a value
 * left in Dutch.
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

use OCA\Dossiq\Repair\Support\ListsOpenRegisterTables;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Override;

/**
 * The real storage implementation behind ValueMigrationPort.
 *
 * @spec exclude Database adapter for the Dutch-to-English vocabulary migration.
 */
class DbValueMigrationPort implements ValueMigrationPort {
	use ListsOpenRegisterTables;

	/**
	 * The column types that can hold an enum value, as PostgreSQL and MySQL name
	 * them. Every OpenRegister shard table is scanned, so another app's integer
	 * or jsonb column of the same name must never be compared with a string.
	 *
	 * @var array<int, string>
	 */
	public const TEXT_TYPES = ['text', 'character varying', 'character', 'varchar', 'char', 'tinytext', 'mediumtext', 'longtext'];

	/**
	 * The declared length of the listed text columns, by table and column.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $lengths = [];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger Logger.
	 * @param RenameDutchValueDecisions $decisions Pure predicates.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly RenameDutchValueDecisions $decisions,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude Database adapter for the Dutch-to-English vocabulary migration.
	 */
	#[Override]
	public function shardTables(): array {
		try {
			$rows = $this->openRegisterTableListing()->fetchAll();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DbValueMigrationPort: could not list tables.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->decisions->column(rows: $rows, key: 'table_name');
	}//end shardTables()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude Database adapter for the Dutch-to-English vocabulary migration.
	 */
	#[Override]
	public function columnsOf(string $table): array {
		try {
			$stmt = $this->db->prepare(
				'SELECT column_name, character_maximum_length FROM information_schema.columns WHERE table_name = :table'
				." AND data_type IN ('".implode("', '", self::TEXT_TYPES)."')"
			);
			$stmt->bindValue('table', $table);
			$stmt->execute();
			$rows = $stmt->fetchAll();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DbValueMigrationPort: could not read columns.',
				[
					'table' => $table,
					'exception' => $e->getMessage(),
				]
			);
			return [];
		}

		$this->rememberLengths(table: $table, rows: $rows);

		return $this->decisions->column(rows: $rows, key: 'column_name');
	}//end columnsOf()

	/**
	 * Remember the declared length of each listed column that has one.
	 *
	 * @param string                           $table The table.
	 * @param array<int, array<string, mixed>> $rows  The information_schema rows.
	 *
	 * @return void
	 */
	private function rememberLengths(string $table, array $rows): void {
		foreach ($rows as $row) {
			$length = ($row['character_maximum_length'] ?? null);
			if (isset($row['column_name']) === true && is_numeric($length) === true) {
				$this->lengths[$table][(string)$row['column_name']] = (int)$length;
			}
		}
	}//end rememberLengths()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $table Table name.
	 * @param string $column Column name.
	 * @param string $old Stored Dutch value.
	 * @param string $new English replacement.
	 *
	 * @return int
	 *
	 * @spec exclude Database adapter for the Dutch-to-English vocabulary migration.
	 */
	#[Override]
	public function rewrite(string $table, string $column, string $old, string $new): int {
		// A value longer than the column can hold is in no row of it. Another
		// schema's column of the same name (a ZGW catalogue's five-letter
		// domain) would refuse the bound value outright.
		$length = ($this->lengths[$table][$column] ?? null);
		if ($length !== null && mb_strlen($old) > $length) {
			return 0;
		}

		$quote = fn (string $identifier): string => $this->db->getDatabasePlatform()->quoteSingleIdentifier($identifier);
		$sql = 'UPDATE ' . $quote($table) . ' SET ' . $quote($column) . ' = ? WHERE ' . $quote($column) . ' = ?';

		return $this->execute(sql: $sql, values: [$new, $old]);
	}//end rewrite()

	/**
	 * Run one update; a failed statement is logged and changes nothing.
	 *
	 * @param string            $sql    The statement.
	 * @param array<int, mixed> $values Its parameters.
	 *
	 * @return int The rows changed, 0 when the statement failed.
	 */
	private function execute(string $sql, array $values): int {
		try {
			return $this->db->executeStatement($sql, $values);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'DbValueMigrationPort: statement failed; leaving the value as it was.',
				[
					'sql' => $sql,
					'exception' => $e->getMessage(),
				]
			);
			return 0;
		}

	}//end execute()
}//end class
