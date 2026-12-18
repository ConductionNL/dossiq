<?php

/**
 * Test stub for OpenRegister's ObjectActionRunnerInterface (lib/Service/ObjectAction), same signature.
 *
 * @category Stub
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

/**
 * Runs a declared action on an object.
 */
interface ObjectActionRunnerInterface {

	/**
	 * Run an action on an object.
	 *
	 * @param ObjectActionTarget  $target  The subject.
	 * @param ObjectActionRequest $request The key and the inputs.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and body.
	 */
	public function run(ObjectActionTarget $target, ObjectActionRequest $request): array;
}//end interface
