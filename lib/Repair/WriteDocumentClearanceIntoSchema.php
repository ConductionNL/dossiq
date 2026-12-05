<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceSync;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Write the tenant's document clearances into the document schema after the register import.
 *
 * The register ships the classification block without `clearances`, and a re-import may reset what
 * an instance stored. This step runs on every upgrade, after InitializeSettings imported the register,
 * so a tenant mapping a group to `geheim` keeps reading its `geheim` documents. It never throws: a
 * failed write is logged and the next upgrade or settings save writes it again.
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */
class WriteDocumentClearanceIntoSchema implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param DocumentClearanceSync $sync Copies the settings onto the schema.
	 */
	public function __construct(
		private readonly DocumentClearanceSync $sync,
	) {
	}//end __construct()

	/**
	 * The name the upgrade log prints.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function getName(): string {
		return 'Write the document clearances into the Dossiq document schema';
	}//end getName()

	/**
	 * Copy the clearance settings onto the schema.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function run(IOutput $output): void {
		$output->info('Dossiq document clearance: ' . $this->sync->sync() . '.');
	}//end run()
}//end class
