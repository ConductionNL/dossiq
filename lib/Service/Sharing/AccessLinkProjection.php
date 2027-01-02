<?php

/**
 * Dossiq access link projection.
 *
 * What dossiq will render from a body OpenRegister served through an access
 * link, reduced a second time on this side of the boundary.
 *
 * OpenRegister's AccessLinkReader already applies this allow-list. Dossiq
 * applies it again on purpose: the two lists have to drift apart before an
 * internal reaches somebody with no account, rather than one change being
 * enough.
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
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Sharing;

/**
 * Strips a link body down to what its holder may read.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
 */
class AccessLinkProjection {
	/**
	 * The `@self` keys a holder may be shown.
	 *
	 * Mirrors `OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader`'s own
	 * allow-list. Dossiq applies it a second time on everything it renders
	 * from a link body, so an internal that OpenRegister starts publishing
	 * tomorrow does not reach a holder through dossiq today.
	 *
	 * @var array<int, string>
	 */
	public const PUBLISHABLE_SELF_KEYS = [
		'id',
		'uuid',
		'name',
		'description',
		'summary',
		'register',
		'schema',
		'published',
		'depublished',
		'created',
		'updated',
	];

	/**
	 * Reduce a link body to what a holder may be shown.
	 *
	 * Every `@self` is cut down to the keys OpenRegister publishes, and every
	 * other top-level key starting with `@` is dropped. This runs on dossiq's
	 * side of a boundary OpenRegister already guards, on purpose: the two
	 * allow-lists have to drift apart before an internal reaches a holder.
	 *
	 * @param array<string, mixed> $body The body OpenRegister returned.
	 *
	 * @return array<string, mixed> The body, stripped.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
	 */
	public function strip(array $body): array {
		if (isset($body['subject']) === true && is_array($body['subject']) === true) {
			$body['subject'] = $this->strippedRow(row: $body['subject']);
		}

		if (isset($body['results']) === true && is_array($body['results']) === true) {
			$rows = [];
			foreach ($body['results'] as $row) {
				if (is_array($row) === false) {
					continue;
				}

				$rows[] = $this->strippedRow(row: $row);
			}

			$body['results'] = $rows;
		}

		return $body;
	}//end strip()

	/**
	 * One row of a link body, reduced.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The row, stripped.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
	 */
	private function strippedRow(array $row): array {
		$stripped = [];
		foreach ($row as $key => $value) {
			if ($this->isHiddenKey(key: (string)$key) === true) {
				continue;
			}

			$stripped[$key] = $value;
		}

		if (isset($stripped['@self']) === true) {
			$stripped['@self'] = $this->publishableSelf(selfBlock: $stripped['@self']);
		}

		return $stripped;
	}//end strippedRow()

	/**
	 * Whether a row key is left out: every `@` key except `@self`.
	 *
	 * @param string $key The key.
	 *
	 * @return bool True when the key is left out.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
	 */
	private function isHiddenKey(string $key): bool {
		return str_starts_with($key, '@') === true && $key !== '@self';
	}//end isHiddenKey()

	/**
	 * The `@self` block reduced to its publishable keys; an empty array when
	 * it is not an array.
	 *
	 * @param mixed $selfBlock The row's `@self` value.
	 *
	 * @return array<string, mixed> The publishable keys that are present.
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md#requirement-the-sharing-tab-names-each-links-state-and-a-holder-never-reads-case-internals-req-cal-04
	 */
	private function publishableSelf(mixed $selfBlock): array {
		if (is_array($selfBlock) === false) {
			return [];
		}

		$kept = [];
		foreach (self::PUBLISHABLE_SELF_KEYS as $allowed) {
			if (array_key_exists($allowed, $selfBlock) === true) {
				$kept[$allowed] = $selfBlock[$allowed];
			}
		}

		return $kept;
	}//end publishableSelf()
}//end class
