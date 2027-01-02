<?php

/**
 * Dossiq Decision Document Definition.
 *
 * What a case type configures about one kind of decision document: its
 * template, the fields it needs, the rules it must meet, its remedy clause,
 * whether it is signed, which delegated authority decides it, which number
 * series it takes and from which status it is frozen.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-document/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Service\FrozenRecord\FreezeDefinition;

/**
 * One `decisionDocuments.<kind>` block on a case type, validated.
 *
 * WHY NOT `decisionTypes`. The case type's `decisionTypes` already holds the
 * ZGW besluittype references as strings; giving its entries a second shape
 * would break the ZGW surface. The decision document is configured beside it.
 *
 * @spec openspec/specs/decision-document/spec.md
 */
final class DecisionDocumentDefinition {

	/**
	 * The case-type key the definitions live under.
	 *
	 * @var string
	 */
	public const CASE_TYPE_KEY = 'decisionDocuments';

	/**
	 * The statuses of a decision document, in order.
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = ['draft', 'approved', 'signed', 'sent', 'archived'];

	/**
	 * The statuses from which a decision document is frozen, unless the block names others.
	 *
	 * @var array<int, string>
	 */
	public const DEFAULT_FROZEN_STATUSES = ['signed', 'sent', 'archived'];

	/**
	 * The fields a decision document always freezes once signed.
	 *
	 * @var array<int, string>
	 */
	public const CONTENT_FIELDS = ['kind', 'caseId', 'template', 'decision', 'rationale', 'addressee', 'remedyClause', 'decisionKind'];

	/**
	 * The kind's slug.
	 *
	 * @var string
	 */
	public readonly string $kind;

	/**
	 * The template id the document renders from; '' for none.
	 *
	 * @var string
	 */
	public readonly string $template;

	/**
	 * Fields that must be filled before approval.
	 *
	 * @var array<int, string>
	 */
	public readonly array $requiredFields;

	/**
	 * Validity rules: each must hold.
	 *
	 * @var array<int, array{id: string, when?: mixed, message: string}>
	 */
	public readonly array $rules;

	/**
	 * Named conditions the rules may reference.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $conditions;

	/**
	 * The remedy clause text; '' for none.
	 *
	 * @var string
	 */
	public readonly string $remedyClause;

	/**
	 * Whether a remedy clause is required.
	 *
	 * @var bool
	 */
	public readonly bool $remedyRequired;

	/**
	 * Whether the document must be signed.
	 *
	 * @var bool
	 */
	public readonly bool $signed;

	/**
	 * The delegated-authority act that decides it; '' for none.
	 *
	 * @var string
	 */
	public readonly string $authorityAct;

	/**
	 * The act per kind of decision (`decisionType` => act), which wins over `authorityAct`.
	 *
	 * A toekenning and a rejection of the same document kind can sit under
	 * different mandates (decided 7 Dec 2026, option (c)), so one act per
	 * document kind is not enough. When the block names none, the case type's
	 * own `decisionActs` apply, the same map the beschikking approval reads.
	 *
	 * @var array<string, string>
	 */
	public readonly array $decisionActs;

	/**
	 * The decision kind recorded with decidiq; '' for none.
	 *
	 * @var string
	 */
	public readonly string $decisionKind;

	/**
	 * The number series; '' for unnumbered.
	 *
	 * @var string
	 */
	public readonly string $series;

	/**
	 * The series' default prefix.
	 *
	 * @var string
	 */
	public readonly string $defaultPrefix;

	/**
	 * Where it freezes and the names it stores statuses under.
	 *
	 * @var DecisionDocumentStatuses
	 */
	public readonly DecisionDocumentStatuses $statuses;

	/**
	 * Whether approval needs an act: a document whose act is '' is then refused, not approved unchecked.
	 *
	 * @var bool
	 */
	public readonly bool $authorityRequired;

	/**
	 * Read and validate one `decisionDocuments.<kind>` block.
	 *
	 * @param string               $kind  The kind's slug.
	 * @param array<string, mixed> $block The block: one key per field above, each optional.
	 *
	 * @throws InvalidArgumentException When the block is incomplete.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function __construct(string $kind, array $block) {
		$series = (array)($block['series'] ?? []);

		$this->kind           = $kind;
		$this->template       = trim((string)($block['template'] ?? ''));
		$this->requiredFields = array_values(array_filter((array)($block['requiredFields'] ?? []), 'is_string'));
		$this->rules          = self::rulesOf(block: $block);
		$this->conditions     = (array)($block['conditions'] ?? []);
		$this->remedyClause   = trim((string)($block['remedyClause'] ?? ''));
		$this->remedyRequired = (bool)($block['remedyRequired'] ?? true);
		$this->signed         = (bool)($block['signed'] ?? true);
		$this->authorityAct   = trim((string)($block['authorityAct'] ?? ''));
		$this->decisionActs   = self::stringMapOf(map: (array)($block['decisionActs'] ?? []));
		$this->decisionKind   = trim((string)($block['decisionKind'] ?? ''));
		$this->series         = trim((string)($series['name'] ?? ''));
		$this->defaultPrefix  = trim((string)($series['defaultPrefix'] ?? ''));
		$this->authorityRequired = (bool)($block['authorityRequired'] ?? false);
		$this->statuses       = new DecisionDocumentStatuses(
			kind: $kind,
			frozen: array_values(array_filter((array)($block['frozenStatuses'] ?? self::DEFAULT_FROZEN_STATUSES), 'is_string')),
			names: self::stringMapOf(map: (array)($block['statusNames'] ?? [])),
			aliases: self::stringMapOf(map: (array)($block['statusAliases'] ?? [])),
		);

		$this->assertComplete();
	}//end __construct()

	/**
	 * Read a kind from a case type.
	 *
	 * @param array<string, mixed> $caseType The effective case type.
	 * @param string $kind The kind's slug.
	 *
	 * @return self|null The definition, or null when the case type does not configure the kind.
	 *
	 * @throws InvalidArgumentException When the block is incomplete.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public static function fromCaseType(array $caseType, string $kind): ?self {
		$block = ($caseType[self::CASE_TYPE_KEY][$kind] ?? null);
		if (is_array($block) === false) {
			return null;
		}

		if (isset($block['decisionActs']) === false && is_array($caseType['decisionActs'] ?? null) === true) {
			$block['decisionActs'] = $caseType['decisionActs'];
		}

		return new self(kind: $kind, block: $block);
	}//end fromCaseType()

	/**
	 * The act that decides this document: its decision type's act, else the kind's own act.
	 *
	 * @param array<string, mixed> $document The decision document, with its `decisionType` when it has one.
	 *
	 * @return string The act; '' when nothing decides it.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function actFor(array $document): string {
		$type = trim((string)($document['decisionType'] ?? ''));
		if ($type !== '' && isset($this->decisionActs[$type]) === true) {
			return $this->decisionActs[$type];
		}

		return $this->authorityAct;
	}//end actFor()

	/**
	 * The non-empty string values of a string-keyed map (`decisionActs`, `statusNames`), trimmed.
	 *
	 * @param array<mixed, mixed> $map The map as configured.
	 *
	 * @return array<string, string>
	 */
	private static function stringMapOf(array $map): array {
		$clean = [];
		foreach ($map as $key => $value) {
			if (is_string($key) === true && is_string($value) === true && trim($value) !== '') {
				$clean[$key] = trim($value);
			}
		}

		return $clean;
	}//end stringMapOf()

	/**
	 * The name a generic status is stored under for this kind.
	 *
	 * @param string $status A generic status (one of STATUSES).
	 *
	 * @return string The stored name; the generic one when the kind renames none.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function storedStatus(string $status): string {
		return $this->statuses->stored(status: $status);
	}//end storedStatus()

	/**
	 * The generic status a stored status stands for.
	 *
	 * @param string $stored The status as stored on the document.
	 *
	 * @return string The generic status; the stored one when the kind renames none.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function genericStatus(string $stored): string {
		return $this->statuses->generic(stored: $stored);
	}//end genericStatus()

	/**
	 * The frozen-record entry (C04) for documents of this kind stored in a schema.
	 *
	 * @param string $schema The schema id, slug or `config:<key>` the documents live in.
	 *
	 * @return FreezeDefinition The freeze entry.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function freezeDefinition(string $schema): FreezeDefinition {
		$successor = $this->successorEntry();

		return new FreezeDefinition(
			entry: [
				'schema' => $schema,
				'frozenStatuses' => $this->statuses->frozen,
				'fields' => array_values(array_unique(array_merge(self::CONTENT_FIELDS, $this->requiredFields))),
				'writeOnce' => ['signature', 'sentAt'],
				'sealFields' => array_values(array_unique(array_merge(self::CONTENT_FIELDS, $this->requiredFields, ['reference']))),
				'successor' => $successor,
				'rule' => 'decision-document-frozen',
				'message' => 'This decision has been signed and cannot be changed. Issue a correcting or withdrawing decision instead.',
			]
		);
	}//end freezeDefinition()

	/**
	 * The numbering and supersession fields of a documents series; null when this kind has no series.
	 *
	 * @return array<string, string>|null The successor entry.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	private function successorEntry(): ?array {
		if ($this->series === '') {
			return null;
		}

		return [
			'series' => $this->series,
			'defaultPrefix' => $this->defaultPrefix,
			'numberField' => 'reference',
			'supersedesField' => 'supersedes',
			'supersededByField' => 'supersededBy',
		];
	}//end successorEntry()

	/**
	 * The validity rules of a block, each with an id, a message and, when given, a condition.
	 *
	 * @param array<string, mixed> $block The block.
	 *
	 * @return array<int, array{id: string, when?: mixed, message: string}> The rules.
	 */
	private static function rulesOf(array $block): array {
		$rules = [];
		foreach ((array)($block['rules'] ?? []) as $rule) {
			$rule  = (array)$rule;
			$entry = [
				'id' => trim((string)($rule['id'] ?? '')),
				'when' => ($rule['when'] ?? null),
				'message' => trim((string)($rule['message'] ?? '')),
			];
			if (array_key_exists('when', $rule) === false) {
				unset($entry['when']);
			}

			$rules[] = $entry;
		}

		return $rules;
	}//end rulesOf()

	/**
	 * Refuse a block that cannot describe a decision document.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the block is incomplete.
	 */
	private function assertComplete(): void {
		if (trim($this->kind) === '') {
			throw new InvalidArgumentException('A decision document definition must name its kind.');
		}

		if ($this->remedyRequired === true && $this->remedyClause === '') {
			throw new InvalidArgumentException(sprintf('Decision document %s requires a remedy clause but configures none.', $this->kind));
		}

		$this->assertRulesComplete();
	}//end assertComplete()

	/**
	 * Refuse a rule without an id or a condition.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a rule is incomplete.
	 */
	private function assertRulesComplete(): void {
		foreach ($this->rules as $rule) {
			if ($rule['id'] === '' || array_key_exists('when', $rule) === false) {
				throw new InvalidArgumentException(sprintf('Decision document %s declares a rule without an id or a condition.', $this->kind));
			}
		}
	}//end assertRulesComplete()
}//end class
