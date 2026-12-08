<?php

/**
 * The status configuration of one kind of decision document: where it freezes, and the names it stores statuses under.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-document/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use InvalidArgumentException;

/**
 * Which generic statuses freeze a kind, and the name each generic status is stored under.
 *
 * A kind that predates the core keeps its stored statuses (the beschikking
 * stores `approved` as `approved-mandate`): the lifecycle reads a stored name
 * as the generic status it stands for and writes the stored name back, so the
 * rows and the schema's lifecycle stay as they are.
 *
 * @spec openspec/specs/decision-document/spec.md
 */
final class DecisionDocumentStatuses {

	/**
	 * The generic statuses from which the kind is frozen.
	 *
	 * @var array<int, string>
	 */
	public readonly array $frozen;

	/**
	 * The name a status is stored under, per generic status (`approved` => `approved-mandate`).
	 *
	 * @var array<string, string>
	 */
	public readonly array $names;

	/**
	 * Stored statuses outside the five that act as a generic one (`received-confirmation` => `sent`).
	 *
	 * The lifecycle never writes them; a document stored under one moves on
	 * as from the generic status it acts as.
	 *
	 * @var array<string, string>
	 */
	public readonly array $aliases;

	/**
	 * Read and validate a kind's status configuration.
	 *
	 * @param string                $kind    The kind's slug, named in a refusal.
	 * @param array<int, string>    $frozen  The generic statuses from which it is frozen.
	 * @param array<string, string> $names   The stored name per generic status.
	 * @param array<string, string> $aliases Stored statuses that act as a generic one.
	 *
	 * @throws InvalidArgumentException When a status is not a decision document status, nothing freezes,
	 *                                  two statuses share a stored name, or an alias is itself a status name.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function __construct(string $kind, array $frozen, array $names, array $aliases = []) {
		if (array_diff(array_keys($names), DecisionDocumentDefinition::STATUSES) !== [] || count(array_unique($names)) !== count($names)) {
			throw new InvalidArgumentException(
				sprintf('Decision document %s renames a status that is not a decision document status, or two statuses to one name.', $kind)
			);
		}

		if (array_diff($frozen, DecisionDocumentDefinition::STATUSES) !== [] || $frozen === []) {
			throw new InvalidArgumentException(sprintf('Decision document %s freezes at a status that is not a decision document status.', $kind));
		}

		self::assertAliases(kind: $kind, names: $names, aliases: $aliases);

		$this->frozen  = $frozen;
		$this->names   = $names;
		$this->aliases = $aliases;
	}//end __construct()

	/**
	 * The name a generic status is stored under.
	 *
	 * @param string $status A generic status.
	 *
	 * @return string The stored name; the generic one when the kind renames none.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function stored(string $status): string {
		return ($this->names[$status] ?? $status);
	}//end stored()

	/**
	 * The generic status a stored status stands for.
	 *
	 * @param string $stored The status as stored on the document.
	 *
	 * @return string The generic status; the stored one when the kind renames none.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function generic(string $stored): string {
		$generic = array_search($stored, $this->names, true);
		if (is_string($generic) === true) {
			return $generic;
		}

		return ($this->aliases[$stored] ?? $stored);
	}//end generic()

	/**
	 * Refuse an alias that acts as no decision document status, or that is itself a status or a stored name.
	 *
	 * @param string                $kind    The kind's slug, named in a refusal.
	 * @param array<string, string> $names   The stored name per generic status.
	 * @param array<string, string> $aliases The stored statuses that act as a generic one.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an alias is not well formed.
	 */
	private static function assertAliases(string $kind, array $names, array $aliases): void {
		$taken = array_merge(DecisionDocumentDefinition::STATUSES, array_values($names));
		if (array_diff($aliases, DecisionDocumentDefinition::STATUSES) !== [] || array_intersect(array_keys($aliases), $taken) !== []) {
			throw new InvalidArgumentException(
				sprintf('Decision document %s declares a status alias that is a status itself, or that acts as no decision document status.', $kind)
			);
		}
	}//end assertAliases()
}//end class
