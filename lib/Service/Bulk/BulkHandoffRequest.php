<?php

/**
 * Dossiq BulkHandoffRequest
 *
 * What a bulk act carries besides its action: its parameters, the selection, the reason and who is doing it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Bulk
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Bulk;

/**
 * What a bulk act carries besides its action: its parameters, the selection, the reason and who is doing it.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class BulkHandoffRequest {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $parameters    The action's parameters.
	 * @param array<string, mixed> $selection     Either `{"ids": [...]}` or `{"query": {...}}`.
	 * @param string|null          $justification The reason the coordinator typed.
	 * @param string               $actorUid      Who is doing it.
	 */
	public function __construct(
		public readonly array $parameters,
		public readonly array $selection,
		public readonly ?string $justification,
		public readonly string $actorUid,
	) {
	}//end __construct()
}//end class
