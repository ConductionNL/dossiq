<?php

/**
 * Dossiq Decision Document Lifecycle.
 *
 * Drafts a decision document and moves it through approval, signing, sending and archiving.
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

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use Psr\Container\ContainerInterface;

/**
 * One lifecycle for every kind of decision document.
 *
 * It returns the fields to write and never writes them: the caller saves
 * through OpenRegister, where the frozen-record capability (C04, through
 * {@see DecisionDocumentDefinition::freezeDefinition()}) holds a signed
 * document still, whatever API writes it.
 *
 * The statuses are fixed and generic (draft, approved, signed, sent,
 * archived). What differs per procedure is configuration: the fields, the
 * rules, the remedy clause, the authority, the number series.
 *
 * @spec openspec/specs/decision-document/spec.md
 */
class DecisionDocumentLifecycle {

	/**
	 * The transitions a decision document may make.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const TRANSITIONS = [
		'draft' => ['approved'],
		'approved' => ['draft', 'signed'],
		'signed' => ['sent'],
		'sent' => ['archived'],
		'archived' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentValidator $validator The validity check.
	 * @param DocumentSeriesNumberer $numberer Issues the number at signing.
	 * @param ContainerInterface $container Resolves the bound {@see DecisionAuthority}, when there is one.
	 */
	public function __construct(
		private readonly DecisionDocumentValidator $validator,
		private readonly DocumentSeriesNumberer $numberer,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * A new draft of a kind on a case.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition.
	 * @param string $caseId The case.
	 * @param array<string, mixed> $fields The drafter's fields; they win over the defaults.
	 *
	 * @return array<string, mixed> The draft.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function draft(DecisionDocumentDefinition $definition, string $caseId, array $fields = []): array {
		$defaults = [
			'kind' => $definition->kind,
			'caseId' => $caseId,
			'template' => $definition->template,
			'remedyClause' => $definition->remedyClause,
			'decisionKind' => $definition->decisionKind,
		];

		return array_merge($defaults, $fields, ['currentStatus' => 'draft', 'kind' => $definition->kind, 'caseId' => $caseId]);
	}//end draft()

	/**
	 * The fields to write to move a document to a status.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition.
	 * @param array<string, mixed> $document The document as stored.
	 * @param string $to The target status, generic; the changes carry the name the kind stores it under.
	 * @param string $actor The acting user.
	 * @param DateTimeImmutable|null $moment The moment; now when null.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws RefusedException 409 for a transition that does not exist; 422 when the document is
	 *                          invalid or unsigned; 403 or 503 from the authority check; 503 when no
	 *                          number can be issued.
	 *
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function transition(
		DecisionDocumentDefinition $definition,
		array $document,
		string $to,
		string $actor,
		?DateTimeImmutable $moment = null,
	): array {
		self::assertMove(definition: $definition, document: $document, to: $to);

		$changes = $this->changesTo(
			to: $to,
			move: new DecisionDocumentMove(definition: $definition, document: $document, actor: $actor, moment: ($moment ?? new DateTimeImmutable()))
		);
		$changes['currentStatus'] = $definition->storedStatus(status: (string)$changes['currentStatus']);

		return $changes;
	}//end transition()

	/**
	 * The fields that move the document to the status.
	 *
	 * @param string               $to   The target status, already allowed from the current one.
	 * @param DecisionDocumentMove $move The kind's definition, the document, the acting user and the moment.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws RefusedException 422 when the document is invalid or unsigned; 403 or 503 from the authority
	 *                          check; 503 when no number can be issued.
	 */
	private function changesTo(string $to, DecisionDocumentMove $move): array {
		$stamp = $move->moment->format(DateTimeInterface::ATOM);

		return match ($to) {
			'approved' => $this->approve(move: $move),
			'signed' => $this->sign(move: $move),
			'sent' => ['currentStatus' => 'sent', 'sentAt' => $stamp],
			'archived' => ['currentStatus' => 'archived', 'archivedAt' => $stamp],
			default => ['currentStatus' => 'draft', 'approvedBy' => null, 'approvedAt' => null],
		};
	}//end changesTo()

	/**
	 * Refuse a move the lifecycle does not allow from the document's current status.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition, which reads a stored status as a generic one.
	 * @param array<string, mixed>       $document   The document, with its `currentStatus` (draft when absent).
	 * @param string                     $to         The generic status it would move to.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the move is not allowed.
	 */
	private static function assertMove(DecisionDocumentDefinition $definition, array $document, string $to): void {
		$from = $definition->genericStatus(stored: (string)($document['currentStatus'] ?? 'draft'));
		if (in_array($to, (self::TRANSITIONS[$from] ?? []), true) === false) {
			throw new RefusedException(
				rule: 'decision-document-transition',
				sentence: sprintf('A decision cannot move from %s to %s.', $from, $to),
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertMove()

	/**
	 * Approval: valid, and decided by someone who holds the authority.
	 *
	 * @param DecisionDocumentMove $move The kind's definition, the document, the approving user and the moment.
	 *
	 * @return array<string, mixed> The changes; with an act, also the act (`approvedAct`) and what authorised it (`approvedUnder`).
	 *
	 * @throws RefusedException 422 when invalid; 409 when the kind requires an act and has none; 403 or 503 from the authority.
	 */
	private function approve(DecisionDocumentMove $move): array {
		$definition = $move->definition;
		$document = $move->document;
		$actor = $move->actor;
		$this->refuseWhenInvalid(definition: $definition, document: $document);

		$changes = ['currentStatus' => 'approved', 'approvedBy' => $actor, 'approvedAt' => $move->moment->format(DateTimeInterface::ATOM)];
		$act = $definition->actFor(document: $document);
		if ($act === '') {
			self::refuseAnUndeclaredAct(definition: $definition);
			return $changes;
		}

		$changes['approvedAct'] = $act;
		$changes['approvedUnder'] = $this->authority()->assertMayDecide(
			caseId: (string)($document['caseId'] ?? ''),
			act: $act,
			actor: $actor,
			document: $document,
		);

		return $changes;
	}//end approve()

	/**
	 * Refuse approving a document without an act when the kind requires one.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition.
	 *
	 * @return void
	 *
	 * @throws RefusedException 409 when the kind requires an act and names none for this document.
	 */
	private static function refuseAnUndeclaredAct(DecisionDocumentDefinition $definition): void {
		if ($definition->authorityRequired === true) {
			throw new RefusedException(
				rule: 'decision-authority-undeclared',
				sentence: 'The case type names no mandate act for this kind of decision, so it cannot be approved under mandate.',
			);
		}
	}//end refuseAnUndeclaredAct()

	/**
	 * Refuse approving a document that fails the kind's validation.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition.
	 * @param array<string, mixed>       $document   The document.
	 *
	 * @return void
	 *
	 * @throws RefusedException 422 when the document has problems.
	 */
	private function refuseWhenInvalid(DecisionDocumentDefinition $definition, array $document): void {
		$problems = $this->validator->problems(definition: $definition, document: $document);
		if ($problems !== []) {
			throw new RefusedException(
				rule: 'decision-document-invalid',
				sentence: implode(' ', array_column($problems, 'message')),
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}
	}//end refuseWhenInvalid()

	/**
	 * Refuse signing a document that needs a signature and has none.
	 *
	 * @param DecisionDocumentDefinition $definition The kind's definition.
	 * @param array<string, mixed>       $document   The document.
	 *
	 * @return void
	 *
	 * @throws RefusedException 422 when the kind is signed and the document has no signature.
	 */
	private static function refuseWhenUnsigned(DecisionDocumentDefinition $definition, array $document): void {
		if ($definition->signed === true && empty($document['signature']) === true) {
			throw new RefusedException(
				rule: 'decision-document-unsigned',
				sentence: 'The decision has no signature yet, so it cannot be marked as signed.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}
	}//end refuseWhenUnsigned()

	/**
	 * Signing: the signature is present, and the document takes its number.
	 *
	 * @param DecisionDocumentMove $move The kind's definition, the document and the moment.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws RefusedException 422 when unsigned; 503 when no number can be issued.
	 */
	private function sign(DecisionDocumentMove $move): array {
		$definition = $move->definition;
		$document = $move->document;
		$moment = $move->moment;
		self::refuseWhenUnsigned(definition: $definition, document: $document);

		$changes = ['currentStatus' => 'signed', 'signedAt' => $moment->format(DateTimeInterface::ATOM)];
		if ($definition->series !== '' && trim((string)($document['reference'] ?? '')) === '') {
			$changes['reference'] = $this->numberer->issue(
				caseId: (string)($document['caseId'] ?? ''),
				series: $definition->series,
				defaultPrefix: $definition->defaultPrefix,
				moment: $moment,
			);
		}

		return $changes;
	}//end sign()

	/**
	 * The bound authority check, or a refusal when none is bound.
	 *
	 * @return DecisionAuthority The check.
	 *
	 * @throws RefusedException 503 when no authority check is bound.
	 */
	private function authority(): DecisionAuthority {
		if ($this->container->has(DecisionAuthority::class) === true) {
			$authority = $this->container->get(DecisionAuthority::class);
			if ($authority instanceof DecisionAuthority) {
				return $authority;
			}
		}

		throw new RefusedException(
			rule: 'decision-authority-unavailable',
			sentence: 'Who may decide this could not be checked, so the decision was not approved. Try again later.',
			status: RefusedException::STATUS_INDETERMINATE,
		);
	}//end authority()
}//end class
