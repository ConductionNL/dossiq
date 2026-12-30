<?php

/**
 * One access link to mint: who mints it, what it opens, what the holder may do and its terms.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Sharing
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
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Sharing;

/**
 * One access link to mint: who mints it, what it opens, what the holder may do and its terms.
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
 */
final class AccessLinkRequest {

	/**
	 * The principal minting it.
	 *
	 * @var string
	 */
	public readonly string $userId;

	/**
	 * `object` or `file`.
	 *
	 * @var string
	 */
	public readonly string $subjectType;

	/**
	 * The subject.
	 *
	 * @var string
	 */
	public readonly string $subjectId;

	/**
	 * What the holder may do.
	 *
	 * @var array<int, string>
	 */
	public readonly array $capabilities;

	/**
	 * When the link stops answering.
	 *
	 * @var string|null
	 */
	public readonly ?string $expiresAt;

	/**
	 * An optional password.
	 *
	 * @var string|null
	 */
	public readonly ?string $password;

	/**
	 * What the link is called.
	 *
	 * @var string|null
	 */
	public readonly ?string $label;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $fields The value: `userId`, `subjectType`, `subjectId`, `capabilities`, `expiresAt`, `password`, `label`.
	 *                                     Each is described on its property.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-a-case-share-mints-an-openregister-access-link-req-cal-01
	 */
	public function __construct(array $fields) {
		$this->userId       = (string) $fields['userId'];
		$this->subjectType  = (string) $fields['subjectType'];
		$this->subjectId    = (string) $fields['subjectId'];
		$this->capabilities = (array) $fields['capabilities'];
		$this->expiresAt    = ($fields['expiresAt'] ?? null);
		$this->password     = ($fields['password'] ?? null);
		$this->label        = ($fields['label'] ?? null);
	}//end __construct()
}//end class
