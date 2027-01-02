<?php

/**
 * Contract of DsoDoorsturenNotifier
 *
 * The public surface of DsoDoorsturenNotifier that other components call, so they depend
 * on this contract instead of the implementation.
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

use OCA\Dossiq\Service\Dso\PermitForwarding;

/**
 * Contract of DsoDoorsturenNotifier.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DsoDoorsturenNotifierInterface {

	/**
	 * Dispatch the VergunningDoorgestuurd event for a forwarded case.
	 *
	 * @param array<string,mixed> $case       The zaak being forwarded.
	 * @param PermitForwarding    $forwarding The case id, the receiving authority, the reason and the acting user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 */
	public function dispatchDoorgestuurd(array $case, PermitForwarding $forwarding): void;
}//end interface
