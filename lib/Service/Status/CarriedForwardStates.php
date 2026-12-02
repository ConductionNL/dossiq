<?php

/**
 * Dossiq CarriedForwardStates.
 *
 * Keeps the per-status field rules the projector wrote when a schema's
 * lifecycle annotation is reconciled from the register JSON.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Status
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Status;

/**
 * A lifecycle block with its projected `states` kept. A stateless reader: callers build it with `new` where they ask.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class CarriedForwardStates {
	/**
	 * Keep a projected `states` block across a reconcile of the lifecycle.
	 *
	 * 🔴 WITHOUT THIS THE RECONCILE SILENTLY UNPUBLISHES EVERY PER-STATUS FIELD
	 * RULE ON THE INSTANCE. {@see \OCA\Dossiq\Service\Settings\SchemaAnnotationReconciler}
	 * copies each annotation block wholesale from the register JSON onto the live
	 * schema, because OpenRegister's importer does not round-trip them. The
	 * states this class writes are not in that JSON and cannot be: they are keyed
	 * by statusType UUID, which only exists on a running instance. So a plain
	 * copy replaces a lifecycle carrying states with one carrying none, nothing
	 * errors, and OpenRegister simply stops refusing the saves the rules exist to
	 * refuse.
	 *
	 * It lives beside {@see CaseStateFieldRuleProjector} rather than in the
	 * reconciler because the projector owns the key. A register JSON that starts declaring `states` for a schema stays the
	 * authority for that schema, which is the promise every other annotation
	 * block already makes.
	 *
	 * @param string $annotationKey The annotation block being reconciled.
	 * @param mixed  $declared      The block as the register JSON declares it.
	 * @param mixed  $live          The block as it stands on the live schema.
	 *
	 * @return mixed The block to write.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function carryForwardStates(string $annotationKey, mixed $declared, mixed $live): mixed {
		if ($annotationKey !== CaseStateFieldRuleProjector::LIFECYCLE_KEY || is_array($declared) === false) {
			return $declared;
		}

		if (array_key_exists('states', $declared) === true || is_array($live) === false) {
			return $declared;
		}

		$states = ($live['states'] ?? null);
		if (is_array($states) === false || $states === []) {
			return $declared;
		}

		$declared['states'] = $states;

		return $declared;
	}//end carryForwardStates()
}//end class
