<?php

/**
 * Dossiq Beschikking Service.
 *
 * Orchestrates the full beschikking lifecycle: composition (via the Docudesk
 * template-engine adapter), mandaat-verificatie at the akkoord step, eIDAS-TSP
 * signing (via the OpenConnector signing adapter), delivery through the
 * requester notice sender (sent only when a transport took it), the
 * field-edit immutability contract, and the verifiable audit-pakket export.
 *
 * All state changes go through DecisionMoves, which enforces the formal
 * transition rules and writes an immutable stateMachineLog record. This class
 * owns the transitions themselves and nothing else: persistence lives in
 * {@see DecisionDocumentRepository}, the authority rules in {@see MandaatVerifier},
 * the export in {@see \OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder}, and the Awb 6:7 objection period in
 * {@see ObjectionTermScheduler}.
 *
 * Special-category identifiers (BSN) are never logged raw; only masked.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T14
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\BeschikkingServiceInterface;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending;
use OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\DecisionDocument\SuccessorRequest;
use OCA\Dossiq\Service\DecisionDocument\TemplateEngineAdapterInterface;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use RuntimeException;

/**
 * Beschikking lifecycle orchestrator.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T14
 *
 * Sending a beschikking ({@see DecisionDocumentSending}) and asking for its
 * signature ({@see DecisionSignatureRequest}) are classes of their own, as
 * is what is kept of it, the archived copy and the audit packet
 * ({@see DecisionDocumentArchive}) (method-decomposition slice 8fp); the service keeps the lifecycle order,
 * the mandate, the number and the successors. `CoordinatorRequirement`, the
 * seat a case type may insist on, is checked inside the signature request, so
 * every caller of `onderteken()` still meets it.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class BeschikkingService implements BeschikkingServiceInterface {

	/**
	 * The document series beschikkingen are numbered in (decision 167).
	 *
	 * @var string
	 */
	public const NUMBER_SERIES = 'beschikking';

	/**
	 * The prefix when the case type configures none under
	 * `documentSeries.beschikking.prefix`.
	 *
	 * @var string
	 */
	public const NUMBER_PREFIX = 'B';

	/**
	 * The kinds a successor may be: a wijzigingsbeschikking or an intrekkingsbeschikking.
	 * Kept as an alias; the request owns the list.
	 *
	 * @var array<int, string>
	 */
	public const SUCCESSOR_KINDS = SuccessorRequest::KINDS;

	/**
	 * A signing request filinq took and has not concluded. Kept as an alias;
	 * the signature request owns it.
	 *
	 * @var string
	 */
	public const SIGNING_REQUESTED = DecisionSignatureRequest::REQUESTED;

	/**
	 * Constructor.
	 *
	 * @param DecisionMoves $stateMachine The state-machine guard.
	 * @param DecisionDocumentSending $sending Sends the beschikking and, only when a transport took it, marks it sent.
	 * @param DecisionSignatureRequest $signatureRequest Asks filinq for the signature.
	 * @param DecisionDocumentArchive $archive Archives the beschikking and assembles its audit packet.
	 * @param TemplateEngineAdapterInterface $templateAdapter The Docudesk template adapter.
	 * @param DecisionDocumentRepository $repository Beschikking persistence.
	 * @param MandaatVerifier $mandateVerifier Mandaat resolution + verification.
	 * @param CaseRemedy $remedy The remedy clause this case's decisions carry.
	 * @param DocumentSeriesNumberer $numberer Issues the beschikking's number from its document series (decision 167).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly DecisionMoves $stateMachine,
		private readonly DecisionDocumentSending $sending,
		private readonly DecisionSignatureRequest $signatureRequest,
		private readonly DecisionDocumentArchive $archive,
		private readonly TemplateEngineAdapterInterface $templateAdapter,
		private readonly DecisionDocumentRepository $repository,
		private readonly MandaatVerifier $mandateVerifier,
		private readonly CaseRemedy $remedy,
		private readonly DocumentSeriesNumberer $numberer,
	) {
	}//end __construct()

	/**
	 * Compose a new beschikking from zaakdata (status: ontwerp). [T05]
	 *
	 * @param string $caseId The case UUID.
	 * @param string|null $templateId The chosen template, or null to auto-select.
	 * @param array<string, mixed> $overrides Optional geadresseerde/field overrides.
	 *
	 * @return array<string, mixed> The created beschikking, with `_required` flags on missing fields.
	 *
	 * @throws RefusedException 503 when no number can be reserved for it.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function compose(string $caseId, ?string $templateId = null, array $overrides = []): array {
		if ($caseId === '') {
			throw new RuntimeException('zaakId_required');
		}

		$effectiveDate = (new DateTimeImmutable())->format('Y-m-d');
		$resolvedTemplate = ($templateId ?? 'tpl-default');
		$version = $this->versionOf(templateId: $resolvedTemplate, effectiveDate: $effectiveDate);

		$decision = $this->newDecision(caseId: $caseId, version: $version, overrides: $overrides);
		$decision = $this->withOverrideFields(decision: $decision, overrides: $overrides);

		$saved = $this->repository->save(decision: $decision);
		return $this->markRequiredFields(decision: $saved);
	}//end compose()

	/**
	 * The template version in force, or a refusal naming a template the renderer does not hold.
	 *
	 * Filinq renders when it is installed, and a fresh filinq holds no
	 * `tpl-default`: every beschikking that names no template asked for it and
	 * came back as a bare 500. A template the renderer does not know is the
	 * caller's choice to correct, so it is refused with a sentence instead;
	 * every other renderer failure stays what it was.
	 *
	 * @param string $templateId    The template asked for.
	 * @param string $effectiveDate The ISO date the beschikking is effective.
	 *
	 * @return array<string, mixed> The resolved version.
	 *
	 * @throws RefusedException 422 when the renderer does not know the template.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function versionOf(string $templateId, string $effectiveDate): array {
		try {
			return $this->templateAdapter->resolveVersion($templateId, $effectiveDate);
		} catch (RuntimeException $e) {
			if (str_starts_with($e->getMessage(), 'filinq_template_unknown') === false) {
				throw $e;
			}

			throw new RefusedException(
				rule: 'decision-template-unknown',
				sentence: sprintf(
					'Filinq has no decision template "%s". Choose a decision template that exists in Filinq, or add one there.',
					$templateId
				),
				status: RefusedException::STATUS_UNPROCESSABLE,
				previous: $e
			);
		}//end try
	}//end versionOf()

	/**
	 * Render the chosen template version and build the beschikking draft around it.
	 *
	 * @param string               $caseId    The case UUID.
	 * @param array<string, mixed> $version   The resolved template version.
	 * @param array<string, mixed> $overrides Optional geadresseerde/field overrides.
	 *
	 * @return array<string, mixed> The beschikking to save.
	 *
	 * @throws RefusedException 503 when no number can be reserved for it.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function newDecision(string $caseId, array $version, array $overrides): array {
		$composition = $this->templateAdapter->render(
			$version['templateId'],
			['caseId' => $caseId, 'overrides' => $overrides],
		);

		return [
			'caseId' => $caseId,
			// THE NUMBER IS WRITTEN HERE, AT BIRTH (decision 167). It was
			// declared and never written, so the first beschikking served would
			// have reached the Berichtenbox and its audit packet with an empty
			// reference. Reserved before the save: a save that then fails
			// spends a number, which leaves a gap, and a gap is allowed where a
			// repeat is not. A correction is composed here too, so it gets its
			// own new number rather than a suffix on the one it replaces.
			'reference' => $this->numberer->issue(caseId: $caseId, series: self::NUMBER_SERIES, defaultPrefix: self::NUMBER_PREFIX),
			'decisionType' => (string)($overrides['decisionType'] ?? 'toekenning'),
			'templateId' => $version['templateId'],
			// The resolved version is STORED, not just resolved. It was
			// computed here and dropped on the floor: every beschikking
			// recorded which template made it and never which version of it,
			// so a template edited after a decision issued left the appeal
			// against that decision reading the wrong text. `draftVersion`
			// below counts re-renders of this beschikking and answers a
			// different question.
			'templateVersion' => $version['version'],
			'draftVersion' => 1,
			'currentStatus' => 'draft',
			'compositeContent' => $composition,
			'rationale' => ($overrides['rationale'] ?? null),
			// 🔴 THE CLAUSE COMES FROM THE CASE TYPE, NOT FROM THE TEMPLATE
			// (REQ-DEC-03). Two case types sharing one template print
			// different terms, and a change in the law is one configuration
			// change rather than forty template edits with a guess about
			// which were missed. A case type that declares no remedy prints
			// nothing here and is warned about at publication; a default
			// clause would put a term nobody chose onto a decision somebody
			// has to act on.
			'legalRemediesClause' => $this->remedy->clauseFor(caseId: $caseId),
		];
	}//end newDecision()

	/**
	 * Copy the non-empty object fields and the successor pointer from the overrides.
	 *
	 * @param array<string, mixed> $decision  The beschikking to save.
	 * @param array<string, mixed> $overrides Optional geadresseerde/field overrides.
	 *
	 * @return array<string, mixed> The beschikking to save.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function withOverrideFields(array $decision, array $overrides): array {
		// Only when there is something in them. Both are `type: object`, and
		// an empty PHP array is saved as the JSON LIST `[]`, which the
		// schema refuses: a compose with no addressee yet was a failed save.
		foreach (['addressee', 'decision'] as $objectField) {
			$value = (array)($overrides[$objectField] ?? []);
			if ($value !== []) {
				$decision[$objectField] = $value;
			}
		}

		// The successor's backward pointer (REQ-BES-012), set only by
		// issueSuccessor(). The create route never forwards it.
		$supersedes = trim((string)($overrides['supersedes'] ?? ''));
		if ($supersedes !== '') {
			$decision['supersedes'] = $supersedes;
		}

		return $decision;
	}//end withOverrideFields()

	/**
	 * Load a single beschikking by id. [T06]
	 *
	 * Delegates to {@see DecisionDocumentRepository::find()}.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T06
	 */
	public function find(string $decisionId): ?array {
		return $this->repository->find(decisionId: $decisionId);
	}//end find()

	/**
	 * Grant mandaat-approval and transition to akkoord-mandaat. [T07]
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $approvedBy The approver's Nextcloud UID.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException On a missing beschikking, invalid transition, or insufficient mandaat.
	 * @throws RefusedException When the mandate scheme could not be read, so the mandate cannot be checked.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T07
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	public function akkoord(string $decisionId, string $approvedBy): array {
		$decision = $this->repository->requireBeschikking(decisionId: $decisionId);
		$current = (string)($decision['currentStatus'] ?? '');

		$this->requireTransition(decisionId: $decisionId, target: 'approved-mandate');

		$decision['mandateGranted'] = $this->grantedMandate(decision: $decision, approvedBy: $approvedBy);
		$decision['currentStatus'] = 'approved-mandate';

		$saved = $this->repository->save(decision: $decision);
		$this->stateMachine->logTransition(
			$decisionId,
			$current,
			'approved-mandate',
			['actor' => $approvedBy, 'actorType' => 'employee', 'trigger' => 'manual'],
		);

		return $saved;
	}//end akkoord()

	/**
	 * Refuse a move the beschikking's declared lifecycle does not allow.
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $target     The status to move to.
	 *
	 * @return void
	 *
	 * @throws RuntimeException On an invalid transition.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T07
	 */
	private function requireTransition(string $decisionId, string $target): void {
		if ($this->stateMachine->allowsMove(decisionId: $decisionId, nextStatus: $target) === false) {
			throw new RuntimeException('invalid_transition');
		}
	}//end requireTransition()

	/**
	 * The mandate the approver holds for this beschikking.
	 *
	 * @param array<string, mixed> $decision   The beschikking.
	 * @param string               $approvedBy The approver's Nextcloud UID.
	 *
	 * @return array<string, mixed> The `mandateGranted` record.
	 *
	 * @throws RuntimeException When the approver's mandaat is insufficient.
	 * @throws RefusedException When the mandate scheme could not be read, so the mandate cannot be checked.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T07
	 */
	private function grantedMandate(array $decision, string $approvedBy): array {
		$regeling = $this->mandateVerifier->resolveMandaatRegeling(caseType: (string)($decision['caseType'] ?? ''));
		$level = $this->mandateVerifier->resolveNiveauForUser(regeling: $regeling, decision: $decision, approvedBy: $approvedBy);

		if ($level === null) {
			throw new RuntimeException('mandaat_insufficient');
		}

		return [
			'mandateSchemeId' => (string)($regeling['id'] ?? ($regeling['@self']['slug'] ?? '')),
			'mandateLevel' => $level,
			'approvedBy' => $approvedBy,
			'approvedDate' => (new DateTimeImmutable())->format('c'),
		];
	}//end grantedMandate()

	/**
	 * Ask filinq to have the beschikking signed. [T08]
	 *
	 * Nothing is signed here. Filinq takes the request, the signer signs in
	 * filinq's flow, and filinq concludes the request: SigningConclusionRecorder then
	 * moves the decision to signed, or marks the request not concluded. Until
	 * then the decision keeps its status and carries `signing.state = requested`.
	 * Filinq ends every request it took, at the latest after its expiry
	 * (`signing_request_expiry_days`, 30 by default), so no decision waits on it
	 * without end.
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $tspProvider The provider the caller named; recorded, filinq chooses its own.
	 * @param string $signatory The signer's Nextcloud UID.
	 *
	 * @return array<string, mixed> The beschikking, waiting on the signature.
	 *
	 * @throws RuntimeException invalid_transition; signing_in_progress while a request is open;
	 *                          signing_unavailable when filinq is absent or did not take the request.
	 *
	 * @spec openspec/changes/signing-through-filinq/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function onderteken(string $decisionId, string $tspProvider, string $signatory): array {
		return $this->signatureRequest->request(decisionId: $decisionId, tspProvider: $tspProvider, signatory: $signatory);
	}//end onderteken()

	/**
	 * Send the beschikking to the requester and, only when a transport took it, transition to sent. [T09]
	 *
	 * Creates a BezwaarTrigger with the objection term (Awb 6:7) once the
	 * letter went out. A beschikking no transport took stays where it was: no
	 * status change, no clock, no public line. An internal line says why, and
	 * the refusal carries the transport's sentence (decision 148).
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $actor The dispatching user's UID.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 * @throws RefusedException When no transport took the beschikking.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-records-the-day-its-decision-was-sent-req-cap-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function verzend(string $decisionId, string $actor): array {
		return $this->sending->send(decisionId: $decisionId, actor: $actor);
	}//end verzend()

	/**
	 * Field-edit a beschikking, honouring the immutability contract. [T11]
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param array<string, mixed> $updates The field updates.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException 'immutable' when the beschikking is ondertekend or later and a content field is touched.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T11
	 */
	public function updateFields(string $decisionId, array $updates): array {
		$decision = $this->repository->requireBeschikking(decisionId: $decisionId);

		// The freeze is the register's (x-openregister-lifecycle readOnly from
		// `signed`, `supersededBy` immutable); the save answers 'immutable'.
		foreach ($updates as $field => $value) {
			$decision[$field] = $value;
		}

		$decision['draftVersion'] = ((int)($decision['draftVersion'] ?? 1)) + 1;

		return $this->repository->save(decision: $decision);
	}//end updateFields()

	/**
	 * Verify whether a mandaat covers a decision. [T14 verifyMandaat]
	 *
	 * Delegates to {@see MandaatVerifier::verifyMandaat()}.
	 *
	 * @param array<string, mixed> $regeling The mandaatRegeling object.
	 * @param string $level The proposed approver level.
	 * @param float $amount The decision bedrag.
	 * @param string $decisionType The decision type.
	 * @param string $caseType The case type.
	 *
	 * @return bool True when the level may sign this decision within its limit.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T14
	 */
	public function verifyMandaat(
		array $regeling,
		string $level,
		float $amount,
		string $decisionType,
		string $caseType,
	): bool {
		return $this->mandateVerifier->verifyMandaat(
			regeling: $regeling,
			level: $level,
			amount: $amount,
			decisionType: $decisionType,
			caseType: $caseType,
		);
	}//end verifyMandaat()

	/**
	 * Assemble and PKCS#7-sign the verifiable audit-pakket ZIP. [T10]
	 *
	 * Delegates to {@see DecisionDocumentArchive::auditPacket()}.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return string The ZIP bytes.
	 *
	 * @throws RuntimeException On a missing beschikking or when ZIP support is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T10
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function exportAuditPacket(string $decisionId): string {
		return $this->archive->auditPacket(decisionId: $decisionId);
	}//end exportAuditPacket()

	/**
	 * Archive a beschikking to durable storage and transition to gearchiveerd. [T13]
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T13
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function archive(string $decisionId): array {
		return $this->archive->archive(decisionId: $decisionId);
	}//end archive()

	/**
	 * Issue a successor to a signed beschikking.
	 *
	 * @param string               $originalId The beschikking being corrected or withdrawn.
	 * @param string               $kind       `amendment` or `withdrawal`.
	 * @param array<string, mixed> $overrides  Content of the successor: rationale, decision, addressee.
	 * @param string|null          $templateId The template; the original's when null.
	 *
	 * @return array<string, mixed> The successor, a draft with its own number.
	 *
	 * @throws RefusedException 422 for an unknown kind; 409 when the original is
	 *                          still a draft or has already been replaced.
	 * @throws \RuntimeException 'not_found' when the original does not exist.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/specs/numbered-document-series/spec.md
	 */
	public function issueSuccessor(string $originalId, string $kind, array $overrides = [], ?string $templateId = null): array {
		return $this->issue(
			request: new SuccessorRequest(originalId: $originalId, kind: $kind, overrides: $overrides, templateId: $templateId)
		);
	}//end issueSuccessor()

	/**
	 * Issue the successor a request describes, as issueSuccessor() does.
	 *
	 * @param SuccessorRequest $request The original, the kind, the written content and the template.
	 *
	 * @return array<string, mixed> The successor, a draft with its own number.
	 *
	 * @throws RefusedException 422 for an unknown kind; 409 when the original is
	 *                          still a draft or has already been replaced.
	 * @throws \RuntimeException 'not_found' when the original does not exist.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function issue(SuccessorRequest $request): array {
		$request->assertKnownKind();

		$original = $this->repository->requireBeschikking(decisionId: $request->originalId);
		$this->refuseASuccessorOfADraft(original: $original);
		$this->refuseASecondSuccessor(original: $original);

		$successor = $this->compose(
			caseId: $request->caseIdFrom(original: $original),
			templateId: $request->templateFrom(original: $original),
			overrides: $request->fieldsFrom(original: $original),
		);

		$original['id'] = $request->originalId;
		$original['supersededBy'] = (string)($successor['id'] ?? '');
		$this->repository->save(decision: $original);

		return $successor;
	}//end issue()

	/**
	 * Refuse a successor to a beschikking that has not been signed.
	 *
	 * @param array<string, mixed> $original The stored original.
	 *
	 * @return void
	 *
	 * @throws RefusedException 409 when the original is still a draft.
	 */
	private function refuseASuccessorOfADraft(array $original): void {
		if ($this->stateMachine->isImmutable(status: (string)($original['currentStatus'] ?? '')) === false) {
			throw new RefusedException(
				rule: 'successor-of-a-draft',
				sentence: 'This beschikking has not been signed yet. Change the draft instead of issuing a correction.',
			);
		}
	}//end refuseASuccessorOfADraft()

	/**
	 * Refuse when the original already names a successor, and name that one.
	 *
	 * @param array<string, mixed> $original The stored original.
	 *
	 * @return void
	 *
	 * @throws RefusedException 409 naming the successor to correct instead.
	 */
	private function refuseASecondSuccessor(array $original): void {
		$successorId = trim((string)($original['supersededBy'] ?? ''));
		if ($successorId === '') {
			return;
		}

		$successor = $this->repository->find(decisionId: $successorId);
		$reference = trim((string)($successor['reference'] ?? ''));
		if ($reference === '') {
			$reference = $successorId;
		}

		throw new RefusedException(
			rule: 'already-superseded',
			sentence: 'This beschikking has already been replaced by '.$reference.'. Correct that beschikking instead.',
		);
	}//end refuseASecondSuccessor()

	/**
	 * Flag required-but-empty fields with `_required` markers.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, mixed>
	 */
	private function markRequiredFields(array $decision): array {
		if (($decision['rationale'] ?? null) === null || $decision['rationale'] === '') {
			$decision['motivering_required'] = true;
		}

		$addressee = (array)($decision['addressee'] ?? []);
		if (($addressee['name'] ?? '') === '') {
			$decision['geadresseerde_required'] = true;
		}

		return $decision;
	}//end markRequiredFields()
}//end class
