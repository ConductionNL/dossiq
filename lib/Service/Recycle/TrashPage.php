<?php

/**
 * Dossiq trash page.
 *
 * One page of the recycle lens: its size, where it starts and the search term.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Recycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Recycle;

use OCA\Dossiq\Kernel\Contracts\CaseRecycleServiceInterface;

/**
 * One page of deleted cases: how many rows, how many to skip, and the search term.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class TrashPage {

	/**
	 * Constructor.
	 *
	 * @param int    $limit  How many rows to return.
	 * @param int    $offset How many rows to skip.
	 * @param string $search A term the number, title or deleter must hold; empty for all.
	 */
	public function __construct(
		public readonly int $limit = CaseRecycleServiceInterface::PAGE_SIZE,
		public readonly int $offset = 0,
		public readonly string $search = '',
	) {
	}//end __construct()

	/**
	 * The offset and limit in the array shape the paging reads.
	 *
	 * @return array{offset: int, limit: int}
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function window(): array {
		return ['offset' => $this->offset, 'limit' => $this->limit];
	}//end window()
}//end class
