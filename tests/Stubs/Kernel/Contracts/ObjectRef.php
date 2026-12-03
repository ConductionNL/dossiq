<?php

/**
 * OpenRegister ObjectRef (test stub)
 *
 * The register, schema and id of one object, as OpenRegister's integration
 * leaves take it (shillinq's `PaymentRequestLeafProvider::list()` among them).
 * Mirrors `openregister/lib/Kernel/Contracts/ObjectRef.php` without
 * `registerSchema()`, which nothing in dossiq calls.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Value object of OpenRegister's integration leaf contract; the read is owned by financial-integration.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * One object by register, schema and id.
 *
 * @spec exclude Value object of OpenRegister's integration leaf contract; the read is owned by financial-integration.
 */
final class ObjectRef {

	/**
	 * Constructor.
	 *
	 * @param string|int $register The register id or slug.
	 * @param string|int $schema   The schema id or slug.
	 * @param string     $id       The object id.
	 */
	public function __construct(
		public readonly string|int $register,
		public readonly string|int $schema,
		public readonly string $id,
	) {
	}//end __construct()
}//end class
