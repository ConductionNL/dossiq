<?php

/**
 * Dossiq DecidiqDecisionStore
 *
 * Writes a new BRC besluit into decidiq's register through the decision seam
 * and reads it back in the shape the BRC mapping answers.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\DelegatedDecisionRequest;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUserSession;
use RuntimeException;

/**
 * A new besluit goes to decidiq as a taken decision, through the seam.
 *
 * The seam (ContractDecisionDelegationService, DecisionRequestedEvent) keeps
 * decidiq's mandate check and the fail-closed rule (REQ-PDCD-002) on BRC writes:
 * a refused or unanswered delegation throws, and nothing is written here. The
 * besluit travels as decision type `zgw-besluit` with its ZTC besluittype in the
 * `record` block (FINISH-ORDER DECISIONS 29 Nov 2026, "where the ZGW besluittype
 * lives", option (a)); decidiq writes it as a decided decision.
 *
 * The projection is the one `occ dossiq:migrate-besluiten` writes
 * (DecisionMigrationService::FIELD_MAP), so a besluit reads back the same
 * whether it was written here or migrated.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 */
class DecidiqDecisionStore {

	/**
	 * decidiq's vocabulary entry for a ZGW besluit.
	 *
	 * @var string
	 */
	public const DECISION_TYPE = 'zgw-besluit';

	/**
	 * decidiq's register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * Prefix of the reference that makes each new besluit its own decision.
	 *
	 * @var string
	 */
	private const REFERENCE_PREFIX = 'brc:';

	/**
	 * Besluit field (the BRC mapping's name) to the field of decidiq's record block.
	 *
	 * @var array<string, string>
	 */
	private const RECORD_FIELDS = [
		'decisionType' => 'besluittype',
		'effectiveDate' => 'effectiveDate',
		'expiryDate' => 'expiryDate',
		'publicationDate' => 'publicationDate',
		'deliveryDate' => 'deliveryDate',
		'responsibleOrganisation' => 'responsibleOrganisation',
		'governingBody' => 'governingBody',
		'explanation' => 'background',
	];

	/**
	 * decidiq Decision field to the besluit field the BRC mapping reads, for the
	 * fields outside the record block (those read back through RECORD_FIELDS).
	 *
	 * @var array<string, string>
	 */
	private const READ_BACK = [
		'title' => 'title',
		'text' => 'description',
		'decisionDate' => 'decisionDate',
		'subjectId' => 'case',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService                   $settings    Resolves decidiq's schema and the object store.
	 * @param ContractDecisionDelegationService $delegation  The decision seam.
	 * @param CaseDateNormaliser                $dates       The one date write path.
	 * @param IUserSession                      $userSession The caller, named on the raised decision.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ContractDecisionDelegationService $delegation,
		private readonly CaseDateNormaliser $dates,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Whether decidiq is installed and carries its decision schema.
	 *
	 * @return bool True when new besluiten go to decidiq
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	public function receivesNewDecisions(): bool {
		return $this->settings->decidiqDecisionSchemaId() !== '';
	}//end receivesNewDecisions()

	/**
	 * Raise the besluit in decidiq and answer the stored decision as a besluit.
	 *
	 * @param array<string, mixed> $besluit The besluit, after the BRC inbound mapping
	 *
	 * @return array<string, mixed> The stored besluit, in the shape the BRC mapping reads
	 *
	 * @throws RuntimeException When decidiq refused or did not answer, or the decision cannot be read back
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	public function write(array $besluit): array {
		$decisionId = $this->delegation->raiseRecordedDecision(request: $this->requestFor(besluit: $besluit));

		return $this->readBack(decisionId: $decisionId);
	}//end write()

	/**
	 * The seam request for a besluit.
	 *
	 * @param array<string, mixed> $besluit The besluit, after the BRC inbound mapping
	 *
	 * @return DelegatedDecisionRequest The filled request
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	public function requestFor(array $besluit): DelegatedDecisionRequest {
		$request = new DelegatedDecisionRequest(
			decisionType: self::DECISION_TYPE,
			externalReference: self::REFERENCE_PREFIX.self::newId()
		);

		$title = self::text(value: ($besluit['title'] ?? ''));
		$request->subject = self::subjectOf(case: self::text(value: ($besluit['case'] ?? '')), title: $title);
		$request->actorId = (string)($this->userSession->getUser()?->getUID() ?? '');
		$request->payload = $this->payloadOf(besluit: $besluit, title: $title);

		return $request;
	}//end requestFor()

	/**
	 * The subject of the request: the case it is about, in the dossiq register, or none.
	 *
	 * @param string $case  The case id, or ''.
	 * @param string $title The besluit's title.
	 *
	 * @return array<string, string> The subject.
	 */
	private static function subjectOf(string $case, string $title): array {
		$subject = ['subjectRegister' => '', 'subjectSchema' => '', 'subjectId' => $case, 'subjectLabel' => $title];
		if ($case !== '') {
			$subject['subjectRegister'] = 'dossiq';
			$subject['subjectSchema']   = 'case';
		}

		return $subject;
	}//end subjectOf()

	/**
	 * The payload of the request, without the empty fields.
	 *
	 * @param array<string, mixed> $besluit The besluit.
	 * @param string               $title   The besluit's title.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function payloadOf(array $besluit, string $title): array {
		return array_filter(
			[
				'title' => $title,
				'text' => self::text(value: ($besluit['description'] ?? '')),
				'decisionDate' => $this->moment(value: ($besluit['decisionDate'] ?? '')),
				'record' => $this->recordOf(besluit: $besluit),
			],
			static fn (mixed $value): bool => $value !== ''
		);
	}//end payloadOf()

	/**
	 * The record block: the besluit's fields under decidiq's names.
	 *
	 * @param array<string, mixed> $besluit The besluit
	 *
	 * @return array<string, string> The record
	 */
	private function recordOf(array $besluit): array {
		$record = [];
		foreach (self::RECORD_FIELDS as $from => $to) {
			$value = self::text(value: ($besluit[$from] ?? ''));
			if ($value !== '') {
				$record[$to] = $value;
			}
		}

		return $record;
	}//end recordOf()

	/**
	 * Read the raised decision back as a besluit.
	 *
	 * @param string $decisionId The decidiq decision id
	 *
	 * @return array<string, mixed> The besluit
	 *
	 * @throws RuntimeException When the decision cannot be read back
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	public function readBack(string $decisionId): array {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available to read the besluit back.');
		}

		$options = new ObjectFindOptions(register: self::REGISTER, schema: $this->settings->decidiqDecisionSchemaId());
		$found = $objectService->find($decisionId, $options);
		if ($found === null) {
			throw new RuntimeException('decidiq answered with a decision that cannot be read back.');
		}

		if (is_array($found) === false) {
			$found = $found->jsonSerialize();
		}

		return $this->asBesluit(decision: $found);
	}//end readBack()

	/**
	 * A decidiq decision as the besluit the BRC mapping reads.
	 *
	 * @param array<string, mixed> $decision The decision
	 *
	 * @return array<string, mixed> The besluit, keeping the decision's identity
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	public function asBesluit(array $decision): array {
		$besluit = array_intersect_key($decision, array_flip(['id', 'uuid', '@self']));
		foreach (array_merge(self::READ_BACK, array_flip(self::RECORD_FIELDS)) as $from => $to) {
			if (isset($decision[$from]) === true && $decision[$from] !== '') {
				$besluit[$to] = $decision[$from];
			}
		}

		return $besluit;
	}//end asBesluit()

	/**
	 * A bare date widened to the moment decidiq's `decisionDate` declares.
	 *
	 * @param mixed $value The besluit date
	 *
	 * @return string The moment, or '' when there is none
	 */
	private function moment(mixed $value): string {
		$value = self::text(value: $value);
		if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
			return $value;
		}

		return $this->dates->toMoment(value: $value, field: 'besluitdatum');
	}//end moment()

	/**
	 * A scalar as trimmed text, anything else as ''.
	 *
	 * @param mixed $value The value
	 *
	 * @return string The text
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()

	/**
	 * A fresh random UUID.
	 *
	 * @return string The UUID
	 */
	private static function newId(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newId()
}//end class
