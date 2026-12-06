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
 * The subject of a run, its schema and its address (register and schema private, as in OpenRegister).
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
		public readonly ObjectEntity $object,
		public readonly Schema $schema,
		private readonly string $register,
		private readonly string $schemaRef,
	) {
	}//end __construct()

	/**
	 * The subject as the caller named it.
	 *
	 * @return array{uuid: string, register: string, schema: string} The subject.
	 */
	public function subject(): array {
		return ['uuid' => (string)$this->object->getUuid(), 'register' => $this->register, 'schema' => $this->schemaRef];
	}//end subject()
}//end class
