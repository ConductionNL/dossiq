<?php

/**
 * Test stub mirroring OpenRegister's RegisterSchemaRef.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * A register and schema pair.
 */
final class RegisterSchemaRef {
	/**
	 * Constructor.
	 *
	 * @param string|int $register The register.
	 * @param string|int $schema   The schema.
	 */
	public function __construct(
		public readonly string|int $register,
		public readonly string|int $schema,
	) {
	}//end __construct()
}//end class
