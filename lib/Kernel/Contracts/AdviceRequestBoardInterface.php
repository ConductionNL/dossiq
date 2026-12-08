<?php

/**
 * Dossiq AdviceRequestBoardInterface.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

use OCP\IUser;

/**
 * Contract of AdviceRequestBoard.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface AdviceRequestBoardInterface {

	/**
	 * The open advice requests of the reader's teams, and per advisory body the figures for a coordinator.
	 *
	 * @param IUser         $user        The reader.
	 * @param callable|null $mayRead     Keeps a request on a case the reader may read.
	 * @param bool          $coordinator Whether the per-body figures are included.
	 *
	 * @return array<string, mixed> `teams`, `open`, `overdue`, `nearest`, `coordinator`, `bodies`, `bottlenecks` and `hasBottleneck`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public function board(IUser $user, ?callable $mayRead, bool $coordinator): array;

	/**
	 * The department advice inbox: one page of the reader's teams' open advice requests.
	 *
	 * @param IUser                $user    The reader.
	 * @param callable|null        $mayRead Keeps a request on a case the reader may read.
	 * @param array<string, mixed> $query   `search`, `status`, `orderField`, `orderDirection`, `page`, `limit`.
	 *
	 * @return array<string, mixed> `{results, total, page, pages, teams}`; a row's `id` is its case, `consultationId` the request.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function inbox(IUser $user, ?callable $mayRead, array $query): array;
}//end interface
