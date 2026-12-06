<?php

/**
 * Dossiq repair step: give existing cases the what-now stage of the status they sit in.
 *
 * `case.statusStage` is computed by OpenRegister from the linked status type's
 * `stage`, and only when a case is SAVED. A complaint saved before the field
 * existed has none, so its case page draws the generic what-now card instead
 * of the complaint's own step until somebody edits it.
 *
 * The same job as BackfillCaseStatusRole, over another field: only a case
 * whose status type DECLARES a stage and whose `statusStage` differs is
 * re-saved unchanged, in system context, so a second run is a no-op and no
 * status moves. It never throws; a row that refuses is logged and counted.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-complaint-step-has-its-own-what-now-card-req-cmp-ct-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use Override;

/**
 * Backfill `statusStage` on the cases that exist.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-complaint-step-has-its-own-what-now-card-req-cmp-ct-04
 */
class BackfillCaseStatusStage extends BackfillReferencedCaseValue {

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-complaint-step-has-its-own-what-now-card-req-cmp-ct-04
	 */
	#[Override]
	public function getName(): string {
		return 'Give existing cases the what-now stage of the status they sit in (statusStage)';
	}//end getName()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The field.
	 */
	#[Override]
	protected function field(): string {
		return 'statusStage';
	}//end field()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The reference field.
	 */
	#[Override]
	protected function referenceField(): string {
		return 'status';
	}//end referenceField()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The config key.
	 */
	#[Override]
	protected function targetSchemaKey(): string {
		return 'status_type_schema';
	}//end targetSchemaKey()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The property.
	 */
	#[Override]
	protected function targetProperty(): string {
		return 'stage';
	}//end targetProperty()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The words.
	 */
	#[Override]
	protected function missingWhat(): string {
		return 'a stage';
	}//end missingWhat()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The words.
	 */
	#[Override]
	protected function schemasWhat(): string {
		return 'the case or status type schema';
	}//end schemasWhat()
}//end class
