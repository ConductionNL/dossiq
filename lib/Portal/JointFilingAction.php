<?php

/**
 * Dossiq Joint Filing Action
 *
 * The create action a resident files a case with together with a co-applicant,
 * one per case type that declares `portalJointFiling`. The resident types the
 * co-applicant's citizen service number and name; portaliq's `namedResident`
 * step (REQ-RSP-017) takes the number out of the body before anything is
 * written, provisions the co-applicant's own pending portal account and writes
 * its pseudonymous subject into `coApplicantSubject`. Dossiq never receives
 * the number, and the case schema has no property for it. On receipt
 * {@see \OCA\Dossiq\Service\People\CoApplicantSeat} seats that subject as the
 * co_initiator role row "Gedeelde zaken" reads.
 *
 * 🔴 `coApplicantSubject` IS NEVER A CLIENT FIELD. Portaliq drops whatever
 * the client sends under that name and only the server writes it; listing it
 * in `fields` would invite a body to seat an arbitrary subject on the case.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Service\People\CoApplicantSeat;

/**
 * Builds the joint filing's create action from a case type's declaration.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */
class JointFilingAction {

	/**
	 * The start of every joint filing's action id.
	 */
	public const ID_PREFIX = 'startJointCase';

	/**
	 * The form field the co-applicant's citizen service number is typed in.
	 * Portaliq removes it from the body before the write.
	 */
	public const BSN_FIELD = 'coApplicantBsn';

	/**
	 * The name field's label when the case type names none.
	 */
	public const DEFAULT_NAME_LABEL = 'Naam van de mede-aanvrager';

	/**
	 * The create action for one declared joint filing.
	 *
	 * @param array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string} $filing The declaration.
	 * @param array<string, mixed> $base What every resident filing that opens a case shares.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function declaration(array $filing, array $base): array {
		return $this->head(filing: $filing) + [...$base, ...$this->form(filing: $filing)];
	}//end declaration()

	/**
	 * The action's id, type, label and, when it has one, its summary.
	 *
	 * @param array<string, string> $filing The joint filing.
	 *
	 * @return array<string, string> The head of the action.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	private function head(array $filing): array {
		$action = [
			'id' => $this->idOf(filing: $filing),
			'type' => 'create',
			'label' => $filing['label'],
		];
		if ($filing['summary'] !== '') {
			$action['summary'] = $filing['summary'];
		}

		return $action;
	}//end head()

	/**
	 * The form: who signs, which fields, the named co-applicant, the defaults and the success message.
	 *
	 * @param array<string, string> $filing The joint filing.
	 *
	 * @return array<string, mixed> The form keys, which win over the base action's.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	private function form(array $filing): array {
		return [
			// Naming another person shares the case with them, so the
			// applicant signs in at DigiD substantial, as for a fee.
			'minTrust' => 'substantial',
			'fields' => ['title', 'description', 'attachments', self::BSN_FIELD, CoApplicantSeat::NAME_FIELD],
			'requiredFields' => ['title', 'description', self::BSN_FIELD],
			'fieldConfigs' => $this->fieldConfigs(filing: $filing),
			'namedResident' => [
				'bsnField' => self::BSN_FIELD,
				'subjectField' => CoApplicantSeat::SUBJECT_FIELD,
				'nameField' => CoApplicantSeat::NAME_FIELD,
			],
			// The case type is not the resident's to choose.
			'defaults' => ['caseType' => $filing['caseType'], 'intakeChannel' => 'website'],
			'successMessage' => 'Uw aanvraag is ontvangen. De mede-aanvrager ziet de zaak na het inloggen met DigiD onder Gedeelde zaken.',
		];
	}//end form()

	/**
	 * The field labels; the co-applicant's name field takes the filing's label, else the default.
	 *
	 * @param array<string, string> $filing The joint filing.
	 *
	 * @return array<string, array<string, string>> The field configs.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	private function fieldConfigs(array $filing): array {
		$nameLabel = $filing['nameLabel'];
		if ($nameLabel === '') {
			$nameLabel = self::DEFAULT_NAME_LABEL;
		}

		return [
			'title' => ['label' => 'Waar gaat uw aanvraag over?'],
			'description' => ['label' => 'Vertel ons meer over uw aanvraag', 'size' => 'large'],
			'attachments' => ['label' => 'Stukken die u meestuurt'],
			self::BSN_FIELD => ['label' => 'Burgerservicenummer van de mede-aanvrager'],
			CoApplicantSeat::NAME_FIELD => ['label' => $nameLabel],
		];
	}//end fieldConfigs()

	/**
	 * The action id: the prefix and the case type's identifier in camel case, else its id.
	 *
	 * @param array{caseType: string, identifier: string} $filing The declaration.
	 *
	 * @return string
	 */
	private function idOf(array $filing): string {
		$source = $filing['identifier'];
		if ($source === '') {
			$source = $filing['caseType'];
		}

		$id    = self::ID_PREFIX;
		$words = preg_split('/[^A-Za-z0-9]+/', $source, -1, PREG_SPLIT_NO_EMPTY);
		foreach ((array)$words as $word) {
			$id .= ucfirst(strtolower((string)$word));
		}

		return $id;
	}//end idOf()
}//end class
