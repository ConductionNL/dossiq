<?php

/**
 * A Task that declares getObjectUuid(), for tests that stub it.
 *
 * OpenRegister's Task reaches `getObjectUuid()` through the Entity magic, so PHPUnit cannot stub
 * it with onlyMethods(). PHPUnit 12 removed addMethods(), so a test mocks this subclass instead.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec none, test support
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use OCA\OpenRegister\Db\Task;

class TaskWithObjectUuid extends Task {

	/**
	 * The uuid of the object the task belongs to.
	 *
	 * @return string|null
	 */
	public function getObjectUuid(): ?string {
		return null;
	}//end getObjectUuid()
}//end class
