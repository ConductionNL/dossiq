<?php

/**
 * Dossiq MintedShare.
 *
 * One minted case access link as the share record is written for it: the
 * case, the label, who minted it, the link, what it grants, the files minted
 * beside it and any extra fields.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Sharing;

/**
 * A minted case access link, as its share record is written.
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
 */
final class MintedShare {

	/**
	 * The case UUID.
	 *
	 * @var string
	 */
	public readonly string $caseId;

	/**
	 * What the share is called.
	 *
	 * @var string
	 */
	public readonly string $label;

	/**
	 * Who minted it.
	 *
	 * @var string
	 */
	public readonly string $createdBy;

	/**
	 * The minted link.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $link;

	/**
	 * What the link grants.
	 *
	 * @var array<int, string>
	 */
	public readonly array $capabilities;

	/**
	 * The file links minted beside it.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public readonly array $documents;

	/**
	 * Extra fields to record.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $extra;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $fields The value: `caseId`, `label`, `createdBy`, `link`, `capabilities`, `documents`, `extra`.
	 *                                     Each is described on its property.
	 */
	public function __construct(array $fields) {
		$this->caseId       = (string) $fields['caseId'];
		$this->label        = (string) $fields['label'];
		$this->createdBy    = (string) $fields['createdBy'];
		$this->link         = (array) $fields['link'];
		$this->capabilities = (array) $fields['capabilities'];
		$this->documents    = (array) $fields['documents'];
		$this->extra        = (array) $fields['extra'];
	}//end __construct()
}//end class
