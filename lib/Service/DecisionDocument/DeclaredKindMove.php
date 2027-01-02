<?php

/**
 * One requested move of a decision whose kind a package declares.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec exclude Parameter object, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;

/**
 * The decision, the core status to move to, who moves it and when.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class DeclaredKindMove {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $document The decision, `currentStatus` under the kind's stored name.
	 * @param string               $to       The core status to move to.
	 * @param string               $actor    The user who moves it.
	 * @param DateTimeImmutable    $moment   The moment of the move.
	 */
	public function __construct(
		public readonly array $document,
		public readonly string $to,
		public readonly string $actor,
		public readonly DateTimeImmutable $moment,
	) {
	}//end __construct()
}//end class
