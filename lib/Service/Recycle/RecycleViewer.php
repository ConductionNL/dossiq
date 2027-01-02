<?php

/**
 * Dossiq recycle viewer.
 *
 * Who is reading the recycle lens, and with what authority.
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

/**
 * The caller of the recycle lens: their user id and whether they are an administrator.
 *
 * Both values are required and have no default, so a plain call cannot widen the
 * trash scope; RecycleFlagsArePassedTest guards that.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class RecycleViewer {

	/**
	 * Constructor.
	 *
	 * @param string $forUser The caller's user id; an empty id sees nothing.
	 * @param bool   $isAdmin Whether the caller is an administrator: the caller's authority,
	 *                        resolved once by the controller and always passed.
	 */
	public function __construct(
		public readonly string $forUser,
		public readonly bool $isAdmin,
	) {
	}//end __construct()

	/**
	 * The viewer in the array shape the visibility check reads.
	 *
	 * @return array{forUser: string, isAdmin: bool}
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function toArray(): array {
		return ['forUser' => $this->forUser, 'isAdmin' => $this->isAdmin];
	}//end toArray()
}//end class
