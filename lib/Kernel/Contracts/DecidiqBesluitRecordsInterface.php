<?php

/**
 * Contract of DecidiqBesluitRecords
 *
 * The part of DecidiqBesluitRecords that the BRC's routes and rules outside
 * ZgwService read, so they depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of DecidiqBesluitRecords: the besluiten decidiq holds, in the BRC's field names.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DecidiqBesluitRecordsInterface {

	/**
	 * Whether decidiq carries its decision schema, so there is a second store to read.
	 *
	 * @return bool
	 */
	public function available(): bool;

	/**
	 * Whether a schema is decidiq's decision schema (then the mapping reads decidiq alone).
	 *
	 * @param string $schema The mapped schema id or slug.
	 *
	 * @return bool
	 */
	public function isDecidiqSchema(string $schema): bool;

	/**
	 * The besluit decidiq holds under this UUID, in the BRC's field names, or null.
	 *
	 * @param string $uuid The besluit UUID.
	 *
	 * @return array<string, mixed>|null The besluit in the BRC's field names
	 */
	public function find(string $uuid): ?array;

	/**
	 * One window of the besluiten decidiq holds that match the filters.
	 *
	 * @param array<string, mixed> $filters The filters, in the BRC's field names.
	 * @param int                  $offset  The first row.
	 * @param int                  $limit   The number of rows; 0 counts only.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int} The besluiten and their total
	 */
	public function page(array $filters, int $offset, int $limit): array;

	/**
	 * One window over both stores: decidiq's besluiten first, then the local ones.
	 *
	 * @param array<string, mixed>                  $filters     The filters, in the BRC's field names.
	 * @param int                                   $offset      The first row of the window.
	 * @param int                                   $limit       The window size.
	 * @param callable(array<string, mixed>): array $localSearch Searches the local schema with these parameters.
	 *
	 * @return array{results: array<int, mixed>, total: int} The window and the total over both stores
	 */
	public function pageOverBothStores(array $filters, int $offset, int $limit, callable $localSearch): array;
}//end interface
