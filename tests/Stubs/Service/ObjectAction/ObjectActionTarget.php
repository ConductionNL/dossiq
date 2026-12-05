<?php

/**
 * Test stub for OpenRegister's ObjectActionTarget (lib/Service/ObjectAction), same signature.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The subject of a run, its schema and its address.
 */
final class ObjectActionTarget {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object    The object.
	 * @param Schema       $schema    Its schema.
	 * @param string       $register  The register as named.
	 * @param string       $schemaRef The schema as named.
	 */
	public function __construct(
		public ObjectEntity $object,
		public Schema $schema,
		public string $register,
		public string $schemaRef,
	) {
	}//end __construct()
}//end class
