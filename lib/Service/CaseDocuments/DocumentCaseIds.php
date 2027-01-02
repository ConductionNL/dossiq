<?php

/**
 * Dossiq document case ids
 *
 * The cases a document is joined to, read for an authorization check. The
 * read runs regardless of the caller, because a case the caller cannot see is
 * exactly the one that must refuse, so only the ids leave this class.
 *
 * Kept apart from DocumentRecordStore, whose reads are the caller's: this is
 * the one unscoped read in the document projection, and it answers an access
 * question, not a projection one.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-writes-need-every-case/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * Reads the ids of the cases a document belongs to, whoever asks.
 *
 * @spec openspec/specs/document-writes-need-every-case/spec.md
 */
class DocumentCaseIds {
	use ReadsDossierRegister;
	use SearchesObjects;

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService OpenRegister access and the configured register and schemas.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * The ids of every case a document is joined to, read regardless of the
	 * caller: an authorization check must also see a case the caller cannot.
	 * Only the ids leave this method.
	 *
	 * @param string $recordId The document uuid.
	 *
	 * @return list<string> The case ids.
	 *
	 * @spec openspec/specs/document-writes-need-every-case/spec.md#requirement-a-document-write-needs-the-change-right-on-every-case-of-the-document
	 */
	public function caseIdsOf(string $recordId): array {
		return self::distinctIds(rows: $this->joinRows(filters: ['informatieobject' => $recordId]), field: 'case');
	}//end caseIdsOf()

	/**
	 * The ids of every document joined to a case, read regardless of the caller: a handler change must reach the
	 * documents the new handler cannot read yet. Only the ids leave this method.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<string> The document ids.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
	 */
	public function documentIdsOf(string $caseId): array {
		return self::distinctIds(rows: $this->joinRows(filters: ['case' => $caseId]), field: 'informatieobject');
	}//end documentIdsOf()

	/**
	 * The case-document join rows matching the filters, read regardless of the caller, at most 500.
	 *
	 * @param array<string, string> $filters The join field to match.
	 *
	 * @return array<int, array<string, mixed>> The join rows.
	 *
	 * @spec openspec/specs/document-writes-need-every-case/spec.md#requirement-a-document-write-needs-the-change-right-on-every-case-of-the-document
	 */
	private function joinRows(array $filters): array {
		[$objectService, $register] = $this->requireRegister();

		return $this->searchObjectsAsArraysUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: 'dossier_zaakinformatieobject_schema'),
			filters: array_merge($filters, ['_limit' => 500]),
		);
	}//end joinRows()

	/**
	 * The ids one field of the join rows names, each once, in order; an expanded object reads as its id.
	 *
	 * @param array<int, array<string, mixed>> $rows  The join rows.
	 * @param string                           $field The field: 'case' or 'informatieobject'.
	 *
	 * @return list<string> The ids.
	 *
	 * @spec openspec/specs/document-writes-need-every-case/spec.md#requirement-a-document-write-needs-the-change-right-on-every-case-of-the-document
	 */
	private static function distinctIds(array $rows, string $field): array {
		$ids = [];
		foreach ($rows as $row) {
			$id = ($row[$field] ?? '');
			if (is_array($id) === true) {
				$id = ($id['id'] ?? '');
			}

			$id = (string)$id;
			if ($id !== '' && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end distinctIds()
}//end class
