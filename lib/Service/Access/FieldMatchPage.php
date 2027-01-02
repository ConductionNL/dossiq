<?php

/**
 * Dossiq FieldMatchPage
 *
 * One page of the rows whose field holds a value: the field, the value, the offset and the page size.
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
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-existing-records-are-reconciled-on-upgrade-req-cra-012
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

/**
 * One page of the rows whose field holds a value: the field, the value, the offset and the page size.
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-existing-records-are-reconciled-on-upgrade-req-cra-012
 */
final class FieldMatchPage {
	/**
	 * Constructor.
	 *
	 * @param string $field  The field.
	 * @param string $value  The value.
	 * @param int    $offset How many rows to skip.
	 * @param int    $limit  The page size.
	 */
	public function __construct(
		public readonly string $field,
		public readonly string $value,
		public readonly int $offset,
		public readonly int $limit,
	) {
	}//end __construct()
}//end class
