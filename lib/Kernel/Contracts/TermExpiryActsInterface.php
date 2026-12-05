<?php

/**
 * Contract of the acts a term runs when it runs out.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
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
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * What the term core calls on the breach rung of a term instance.
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TermExpiryActsInterface {
	/**
	 * Run the acts declared for a term that just ran out.
	 *
	 * @param array<string, mixed> $instance The term instance, already marked exceeded.
	 *
	 * @return array<int, string> The acts that ran.
	 *
	 * @spec exclude Structural contract, no functional requirement.
	 */
	public function onBreach(array $instance): array;
}//end interface
