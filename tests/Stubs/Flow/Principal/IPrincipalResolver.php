<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test stub for OpenRegister's principal-resolver contract, a copy of the real
 * interface's two methods, so dossiq's `role` resolver loads where OpenRegister
 * is absent.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Flow\Principal
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Principal;

/**
 * Stub of OpenRegister's IPrincipalResolver.
 */
interface IPrincipalResolver {

	/**
	 * The principal type this resolver answers for.
	 *
	 * @return string The type.
	 */
	public function type(): string;

	/**
	 * The user ids the principal stands for now.
	 *
	 * @param string $id The principal's id within its type.
	 *
	 * @return array<int, string> The user ids.
	 */
	public function resolve(string $id): array;
}//end interface
