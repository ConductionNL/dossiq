<?php

/**
 * Dossiq Signing Conclusion Recorder
 *
 * Records on a decision how filinq concluded the signing request the decision
 * raised (see DocumentSigningRequester and SigningConcludedListener). Signed
 * moves the decision to signed; declined, cancelled and expired leave its
 * status and mark the request `not-concluded`, so the decision shows it and
 * the signature can be asked again.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Signing;

use DateTimeImmutable;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\CaseDocuments\RestrictedDocumentReaders;

/**
 * Records filinq's signing conclusion on the decision that asked for it.
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
 */
class SigningConclusionRecorder {
	/**
	 * A signing request filinq concluded as signed.
	 */
	public const SIGNING_CONCLUDED = 'concluded';

	/**
	 * A signing request filinq concluded unsigned: declined, expired or cancelled.
	 */
	public const SIGNING_NOT_CONCLUDED = 'not-concluded';

	/**
	 * The signature kind recorded for each level filinq signed at.
	 */
	private const SIGNATURE_KINDS = [
		'SES' => 'eenvoudige-elektronische-handtekening',
		'AdES' => 'geavanceerde-elektronische-handtekening',
		'QES' => 'gekwalificeerde-elektronische-handtekening',
	];

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentRepository $repository Decision persistence.
	 * @param DecisionDocumentSteps $steps The declared lifecycle's guard, the core's answer to the move and the log (T08).
	 * @param RestrictedDocumentReaders|null $readers Gives a signed version its original's access exception.
	 */
	public function __construct(
		private readonly DecisionDocumentRepository $repository,
		private readonly DecisionDocumentSteps $steps,
		private readonly ?RestrictedDocumentReaders $readers = null,
	) {
	}//end __construct()

	/**
	 * Record how filinq concluded a signing request this decision raised.
	 *
	 * Signed moves the decision to signed. Declined, expired and cancelled mark
	 * the request `not-concluded` with filinq's status, leave the decision's
	 * status as it was, and let it be asked for again. A conclusion for a request
	 * the decision is not waiting on changes nothing.
	 *
	 * @param SigningConclusion $conclusion The decision, filinq's request id and how it ended.
	 *
	 * @return bool Whether the decision took the conclusion.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function record(SigningConclusion $conclusion): bool {
		$decision = $this->repository->find(decisionId: $conclusion->decisionId);
		if ($this->awaits(decision: $decision, requestId: $conclusion->requestId) === false) {
			return false;
		}

		$signing = (array)$decision['signing'];
		$signing['concludedAt'] = (new DateTimeImmutable())->format('c');
		$signing['outcome']     = $conclusion->status;
		$signed = $decision;
		$signed['signature'] = self::signatureOf(signing: $signing, requestId: $conclusion->requestId, signedAt: $conclusion->signedAt);
		$stored = $this->signedStatus(conclusion: $conclusion, signed: $signed);
		if ($stored === null) {
			$this->storeUnsigned(decision: $decision, signing: $signing);
			return true;
		}

		$signed['signing'] = array_replace($signing, ['state' => self::SIGNING_CONCLUDED]);
		$this->storeSigned(conclusion: $conclusion, move: ['decision' => $signed, 'stored' => $stored]);

		return true;
	}//end record()

	/**
	 * Whether the decision waits on this signing request.
	 *
	 * @param array<string, mixed>|null $decision  The decision, or null when it was not found.
	 * @param string                    $requestId Filinq's request id.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array{signing: array<string, mixed>} $decision
	 */
	private function awaits(?array $decision, string $requestId): bool {
		if ($decision === null || is_array($decision['signing'] ?? null) === false) {
			return false;
		}

		return (string)($decision['signing']['state'] ?? '') === DecisionLifecycleService::SIGNING_REQUESTED
			&& (string)($decision['signing']['requestId'] ?? '') === $requestId;
	}//end awaits()

	/**
	 * The status the core stores a signed decision under, or null when it was not signed or the core refuses.
	 *
	 * @param SigningConclusion    $conclusion How the request ended.
	 * @param array<string, mixed> $signed     The decision with its signature.
	 *
	 * @return string|null
	 */
	private function signedStatus(SigningConclusion $conclusion, array $signed): ?string {
		if ($conclusion->status !== 'signed') {
			return null;
		}

		return $this->steps->signedStatus(
			decisionId: $conclusion->decisionId,
			decision: $signed,
			signatory: (string)($signed['signing']['signatory'] ?? '')
		);
	}//end signedStatus()

	/**
	 * Mark the request not concluded and leave the decision's status as it was.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param array<string, mixed> $signing  The request, concluded.
	 *
	 * @return void
	 */
	private function storeUnsigned(array $decision, array $signing): void {
		$signing['state']    = self::SIGNING_NOT_CONCLUDED;
		$decision['signing'] = $signing;
		$this->repository->save(decision: $decision);
	}//end storeUnsigned()

	/**
	 * Store the signed decision on the signed version, carry the access exception, and log the move.
	 *
	 * @param SigningConclusion                                    $conclusion How the request ended.
	 * @param array{decision: array<string, mixed>, stored: string} $move       The signed decision, and the status to store.
	 *
	 * @return void
	 */
	private function storeSigned(SigningConclusion $conclusion, array $move): void {
		$decision = $move['decision'];
		$fileId   = (string)($decision['compositeContent']['fileId'] ?? '');
		$decision['compositeContent']['fileId'] = (string)($conclusion->signedDocumentRef ?? $fileId);
		$decision['currentStatus'] = $move['stored'];

		$this->repository->save(decision: $decision);
		$this->inheritAccessException(
			originalId: $fileId,
			signedDocumentRef: $conclusion->signedDocumentRef,
			signatory: (string)($decision['signing']['signatory'] ?? '')
		);
		$this->logSigned(conclusion: $conclusion, move: $move);
	}//end storeSigned()

	/**
	 * Log the move to signed in the state-machine log.
	 *
	 * @param SigningConclusion                                    $conclusion How the request ended.
	 * @param array{decision: array<string, mixed>, stored: string} $move       The signed decision before the move, and the status stored.
	 *
	 * @return void
	 */
	private function logSigned(SigningConclusion $conclusion, array $move): void {
		$this->steps->logMove(
			decisionId: $conclusion->decisionId,
			from: (string)($move['decision']['currentStatus'] ?? ''),
			stored: $move['stored'],
			metadata: [
				'actor' => (string)($move['decision']['signing']['signatory'] ?? ''),
				'actorType' => 'employee',
				'trigger' => 'signing-concluded',
				'evidenceMaterial' => ['kind' => 'signing-request', 'signingRequestId' => $conclusion->requestId],
			],
		);
	}//end logSigned()

	/**
	 * The signature a concluded request puts on the decision.
	 *
	 * @param array<string, mixed> $signing   The request as the decision records it, concluded.
	 * @param string               $requestId Filinq's request id.
	 * @param string|null          $signedAt  When filinq says it was signed; the conclusion's moment when null.
	 *
	 * @return array<string, string> The `signature` record.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	private static function signatureOf(array $signing, string $requestId, ?string $signedAt): array {
		return [
			'tspProvider' => (string)($signing['tspProvider'] ?? ''),
			'signatory' => (string)($signing['signatory'] ?? ''),
			'signingMoment' => (string)($signedAt ?? $signing['concludedAt']),
			'kind' => self::SIGNATURE_KINDS[(string)($signing['level'] ?? '')] ?? self::SIGNATURE_KINDS['SES'],
			'level' => (string)($signing['level'] ?? ''),
			'signingRequestId' => $requestId,
		];
	}//end signatureOf()

	/**
	 * The signed version of a document only some people may see is seen by the same people.
	 *
	 * @param string      $originalId        The document that was signed.
	 * @param string|null $signedDocumentRef The signed version filinq wrote, as a file id.
	 * @param string      $signatory         Who signed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-copy-of-a-document-carries-its-exception
	 */
	private function inheritAccessException(string $originalId, ?string $signedDocumentRef, string $signatory): void {
		if ($this->readers === null
			|| $originalId === ''
			|| $signedDocumentRef === null
			|| $signedDocumentRef === $originalId
			|| ctype_digit($signedDocumentRef) === false
		) {
			return;
		}

		$this->readers->inheritFromId(originalId: $originalId, fileId: (int)$signedDocumentRef, madeBy: $signatory);
	}//end inheritAccessException()
}//end class
