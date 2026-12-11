<?php

/**
 * Test stub for OpenRegister's ObjectActionDefinitionsInterface (lib/Service/ObjectAction), same signature.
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

use OCA\OpenRegister\Db\Schema;

/**
 * The declared actions of a schema.
 */
interface ObjectActionDefinitionsInterface {

	/**
	 * The well-formed actions of a schema, inherited ones included.
	 *
	 * @param Schema $schema   The schema.
	 * @param mixed  $register The register, or its id, or null when unknown.
	 *
	 * @return array<string, mixed> Action key => definition.
	 */
	public function forSchema(Schema $schema, mixed $register = null): array;
}//end interface
