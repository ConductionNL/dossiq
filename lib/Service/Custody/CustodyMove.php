<?php

/**
 * One change of hands on the custody chain of a case.
 *
 * The case, the unit and person taking it, the reason, who made the move and
 * the moment it happened, carried as one value from the caller to the chain so
 * a move and the first holding of a backfill build their row the same way.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Custody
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Custody;

/**
 * A case moving into a holding, as the caller gave it (untrimmed).
 *
 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
 */
final class CustodyMove {
	/**
	 * The case that is moving.
	 *
	 * @var string
	 */
	public string $caseId = '';

	/**
	 * The unit taking the case.
	 *
	 * @var string
	 */
	public string $organisationUnit = '';

	/**
	 * The person on the seat, or an empty string when nobody is named.
	 *
	 * @var string
	 */
	public string $handler = '';

	/**
	 * Why the case is moving.
	 *
	 * @var string
	 */
	public string $reason = '';

	/**
	 * Who made the move.
	 *
	 * @var string
	 */
	public string $movedBy = '';

	/**
	 * The moment of the move in ISO 8601, or an empty string for now.
	 *
	 * @var string
	 */
	public string $movedAt = '';

	/**
	 * Whether the chain is written past the caller's write rules.
	 *
	 * Only for a move the case access guard already let the caller make on
	 * this case, such as a holder accepting a takeover: caseCustody declares
	 * no authorization, so a non-admin holder could not write the next holding.
	 *
	 * @var bool
	 */
	public bool $pastWriteRules = false;

	/**
	 * The open holding this move writes, every text value trimmed.
	 *
	 * @param string $from     The moment the holding begins, in ISO 8601.
	 * @param int    $sequence Its place on the chain, counting from one.
	 *
	 * @return array<string, mixed> The holding row.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public function openHolding(string $from, int $sequence): array {
		return [
			'caseId' => trim($this->caseId),
			'organisationUnit' => trim($this->organisationUnit),
			'handler' => trim($this->handler),
			'from' => $from,
			'until' => '',
			'open' => true,
			'reason' => trim($this->reason),
			'movedBy' => trim($this->movedBy),
			'sequence' => $sequence,
		];
	}//end openHolding()

	/**
	 * A move with every field the caller knows.
	 *
	 * @param string $caseId           The case that is moving.
	 * @param string $organisationUnit The unit taking the case.
	 * @param string $handler          The person on the seat, or an empty string when nobody is named.
	 * @param string $reason           Why the case is moving.
	 * @param string $movedBy          Who made the move.
	 * @param string $movedAt          The moment of the move in ISO 8601, or an empty string for now.
	 *
	 * @return self The move.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
	 */
	public static function create(
		string $caseId,
		string $organisationUnit,
		string $handler,
		string $reason,
		string $movedBy,
		string $movedAt = '',
	): self {
		$move = new self();
		$move->caseId = $caseId;
		$move->organisationUnit = $organisationUnit;
		$move->handler = $handler;
		$move->reason = $reason;
		$move->movedBy = $movedBy;
		$move->movedAt = $movedAt;

		return $move;
	}//end create()
}//end class
