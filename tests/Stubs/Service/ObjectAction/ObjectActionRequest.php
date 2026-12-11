<?php

/**
 * Test stub for OpenRegister's ObjectActionRequest (lib/Service/ObjectAction), same signature.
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
 * The action key and the inputs the caller sent.
 */
final class ObjectActionRequest {

	/**
	 * Constructor.
	 *
	 * @param string               $key   The action key.
	 * @param array<string, mixed> $given The inputs.
	 */
	public function __construct(
		public string $key,
		public array $given,
	) {
	}//end __construct()
}//end class
