<?php

/**
 * OpenRegister ObjectTaskReaderInterface (test stub, mirrors openregister main lib/Contract/ObjectTaskReaderInterface.php)
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

/**
 * Every task on an object, open and finished, oldest first.
 */
interface ObjectTaskReaderInterface {

	/**
	 * The tasks on an object.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return array<int, ObjectTaskRecord> The tasks.
	 */
	public function tasksOnObject(string $objectUuid): array;
}//end interface
