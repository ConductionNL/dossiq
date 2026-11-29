<?php

/**
 * Dossiq BeschikkingChain.
 *
 * The beschikkingen of one case as the case page lists them: in issue order,
 * each with its number, its kind, and whether it is in force, replaced (and
 * by which number) or still a draft. A beschikking is in force while it names
 * no successor and has been signed.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Beschikking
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
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Beschikking;

use OCA\Dossiq\Service\StateMachineService;

/**
 * Orders a case's beschikkingen and says per beschikking what holds.
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */
final class BeschikkingChain {

	/**
	 * In force: signed, and no successor names it.
	 *
	 * @var string
	 */
	public const IN_FORCE = 'in-force';

	/**
	 * Replaced: a wijzigings- or intrekkingsbeschikking was issued for it.
	 *
	 * @var string
	 */
	public const REPLACED = 'replaced';

	/**
	 * Draft: not signed yet, so it does not hold.
	 *
	 * @var string
	 */
	public const DRAFT = 'draft';

	/**
	 * The chain rows of a case's stored beschikkingen.
	 *
	 * Each row carries the beschikking's id and number, one of
	 * `decisionReference`, `amendmentReference` or `withdrawalReference` (its
	 * number under the field of its kind, so a page can name the kind in its
	 * own words), its state, the number of the beschikking that replaced it,
	 * the date it was issued (signed ones) and, for a draft correction, the
	 * number it corrects and the day it was started.
	 *
	 * @param array<int, array<string, mixed>> $rows The case's stored beschikkingen.
	 *
	 * @return array<int, array<string, string>> The rows in issue order.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	public function of(array $rows): array {
		$references = [];
		foreach ($rows as $row) {
			$references[$this->idOf(row: $row)] = (string)($row['reference'] ?? '');
		}

		$chain = [];
		foreach ($rows as $row) {
			$chain[] = $this->rowOf(row: $row, references: $references);
		}

		usort($chain, static fn (array $a, array $b): int => [$a['startedOn'], $a['reference']] <=> [$b['startedOn'], $b['reference']]);

		return array_map(
			static function (array $row): array {
				unset($row['startedOn']);
				return $row;
			},
			$chain
		);
	}//end of()

	/**
	 * One chain row.
	 *
	 * @param array<string, mixed>  $row        The stored beschikking.
	 * @param array<string, string> $references The numbers of the case's beschikkingen by id.
	 *
	 * @return array<string, string> The row, with `startedOn` (its created moment) to sort by.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	private function rowOf(array $row, array $references): array {
		$reference = (string)($row['reference'] ?? '');
		$state = $this->stateOf(row: $row);
		$kind = (string)($row['decisionType'] ?? '');
		$supersedes = (string)($row['supersedes'] ?? '');
		$created = (string)($row['@self']['created'] ?? ($row['created'] ?? ''));

		return [
			'id' => $this->idOf(row: $row),
			'reference' => $reference,
			'decisionReference' => in_array($kind, SuccessorRequest::KINDS, true) === false ? $reference : '',
			'amendmentReference' => $kind === 'amendment' ? $reference : '',
			'withdrawalReference' => $kind === 'withdrawal' ? $reference : '',
			'state' => $state,
			'replacedBy' => $references[(string)($row['supersededBy'] ?? '')] ?? '',
			'issuedOn' => $state === self::DRAFT ? '' : $this->issuedOn(row: $row),
			'draftOf' => $state === self::DRAFT && $supersedes !== '' ? ($references[$supersedes] ?? '') : '',
			'draftStartedOn' => $state === self::DRAFT ? substr($created, 0, 10) : '',
			'startedOn' => $created,
		];
	}//end rowOf()

	/**
	 * Whether a beschikking is replaced, in force or a draft.
	 *
	 * @param array<string, mixed> $row The stored beschikking.
	 *
	 * @return string One of the state constants.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	private function stateOf(array $row): string {
		if ((string)($row['supersededBy'] ?? '') !== '') {
			return self::REPLACED;
		}

		if (in_array((string)($row['currentStatus'] ?? ''), StateMachineService::IMMUTABLE_STATUSES, true) === true) {
			return self::IN_FORCE;
		}

		return self::DRAFT;
	}//end stateOf()

	/**
	 * The day a beschikking was issued: its announcement date, else the day it was signed.
	 *
	 * @param array<string, mixed> $row The stored beschikking.
	 *
	 * @return string The date (Y-m-d), or '' when neither is known.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	private function issuedOn(array $row): string {
		$announced = (string)($row['announcementDate'] ?? '');
		if ($announced !== '') {
			return substr($announced, 0, 10);
		}

		return substr((string)($row['signature']['signingMoment'] ?? ''), 0, 10);
	}//end issuedOn()

	/**
	 * The id of a stored beschikking.
	 *
	 * @param array<string, mixed> $row The stored beschikking.
	 *
	 * @return string The id, or ''.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end idOf()
}//end class
