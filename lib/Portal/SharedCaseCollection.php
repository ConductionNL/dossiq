<?php

/**
 * Dossiq shared case collection.
 *
 * The cases a resident shares with their applicant: "Gedeelde zaken", the
 * cases on which the resident holds a co-applicant seat. It is a collection of
 * its own beside "Mijn zaken" (decision 2026-11-30T10:50Z, option c), so the
 * applicant's own list keeps its `portalSubject` scope and never depends on a
 * role row.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Listener\RoleGenericRoleStampListener;

/**
 * Declares the co-applicant's shared case collection; {@see CitizenManifest::collections()} hands it on.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */
final class SharedCaseCollection {

	/**
	 * The collection id, English per ADR-007; the resident reads the label.
	 */
	public const ID = 'sharedCases';

	/**
	 * The generic role whose rows open a case. Only this one: a stakeholder,
	 * a contact or an authorised representative (gemachtigde) on a case does
	 * not see it in the portal through this collection.
	 */
	public const SHARING_ROLE = 'co_initiator';

	/**
	 * The case collection: one hop over the case's role rows.
	 *
	 * Portaliq reads the role rows whose `portalSubject` is the signed-in
	 * resident's subject and whose `genericRole` is `co_initiator`, then the
	 * cases their `case` field names. `genericRole` is stamped from the role
	 * type on every save of the row ({@see RoleGenericRoleStampListener}), so
	 * a row cannot be typed into a grant. The case fields are those "Mijn
	 * zaken" projects, so a shared case reads the same as an own one.
	 *
	 * @return array<string, mixed> The collection.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	public function declaration(): array {
		return [
			'id' => self::ID,
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'case',
			'via' => [
				'register' => PortalContributionProvider::REGISTER,
				'schema' => 'role',
				'scopeField' => 'portalSubject',
				'targetField' => 'case',
				'when' => ['field' => RoleGenericRoleStampListener::FIELD, 'in' => [self::SHARING_ROLE]],
			],
			'label' => 'Gedeelde zaken',
			'listable' => true,
			'minTrust' => 'low',
			'fields' => PortalContributionProvider::CITIZEN_CASE_FIELDS,
			'columns' => PortalContributionProvider::CITIZEN_CASE_COLUMNS,
			'detail' => [
				'layout' => 'card',
				'fields' => PortalContributionProvider::CITIZEN_CASE_DETAIL_FIELDS,
			],
			'fieldConfigs' => PortalContributionProvider::CITIZEN_CASE_DETAIL_LABELS,
		];
	}//end declaration()
}//end class
