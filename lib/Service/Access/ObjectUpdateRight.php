<?php

/**
 * Asks OpenRegister whether the signed-in user may update one object.
 *
 * The answer is OpenRegister's own RBAC verdict for `update` on the object's
 * schema, with the object passed along so object-level and conditional rules
 * count. Dossiq adds no rule of its own.
 *
 * It answers `false` whenever OpenRegister cannot be asked: a write that
 * cannot be checked is not made.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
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
 * @spec openspec/changes/archive/2026-11-24-inspection-conflict-card/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

/**
 * The update right on one object, as OpenRegister decides it.
 *
 * The update case of {@see ObjectActionRight}, asked about the signed-in user.
 *
 * @spec openspec/changes/archive/2026-11-24-inspection-conflict-card/tasks.md
 */
class ObjectUpdateRight extends ObjectActionRight {

	/**
	 * Whether the signed-in user may update this object.
	 *
	 * @param object $object The object as OpenRegister returned it.
	 * @param string $schema The object's schema id or slug, used when the object names none.
	 *
	 * @return bool True only when OpenRegister grants the update.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspection-conflict-card/tasks.md
	 */
	public function allows(object $object, string $schema): bool {
		return $this->permits(object: $object, schema: $schema, action: 'update');
	}//end allows()
}//end class
