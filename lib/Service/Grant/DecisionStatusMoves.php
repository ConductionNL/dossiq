<?php

/**
 * A grant decision on the decision-document lifecycle.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Grant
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Grant;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus;
use OCP\AppFramework\OCS\OCSBadRequestException;
use RuntimeException;

/**
 * Which status a grant decision may move to, asked of the decision-document core, and the status it is in.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */
class DecisionStatusMoves {

	/**
	 * The kind's name on the core.
	 */
	public const KIND = 'subsidieBeschikking';

	/**
	 * Where the `subsidie` package declares the grant decision as a kind.
	 *
	 * @var string
	 */
	public const PACKAGE_CASE_TYPE = __DIR__ . '/../../Settings/packages/subsidie/case-type.json';

	/**
	 * The statuses the older `status` field holds; any other current status shows there as `draft`.
	 *
	 * @var array<int, string>
	 */
	public const LEGACY_STATUSES = ['draft', 'granted', 'withdrawn'];

	/**
	 * The kind, read from the package on first use.
	 *
	 * @var DecisionDocumentDefinition|null
	 */
	private ?DecisionDocumentDefinition $definition = null;

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document core.
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
	) {
	}//end __construct()

	/**
	 * The grant decision as a kind on the decision-document core, as the `subsidie` package declares it.
	 *
	 * No approval under mandate (the grant board draws none, so the signer's
	 * signing approves it), no remedy clause on the record, and the signature
	 * is the signer recorded from the session (`signedBy`), not a filinq
	 * signature. Sending is granting: the core's `sent` is stored as `granted`.
	 * A withdrawn grant reads as archived, so it moves nowhere.
	 *
	 * @return DecisionDocumentDefinition The kind.
	 *
	 * @throws RuntimeException When the package does not declare the kind.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function definition(): DecisionDocumentDefinition {
		if ($this->definition === null) {
			$package = json_decode((string)file_get_contents(self::PACKAGE_CASE_TYPE), true);
			$definition = DecisionDocumentDefinition::fromCaseType(caseType: (array)($package['caseType'] ?? []), kind: self::KIND);
			if ($definition === null) {
				throw new RuntimeException('The subsidie package declares no ' . self::KIND . ' decision kind.');
			}

			$this->definition = $definition;
		}

		return $this->definition;
	}//end definition()

	/**
	 * The fields the core writes to move a grant to a status, or a 400 with the core's sentence.
	 *
	 * @param array<string, mixed> $document The grant with its current status.
	 * @param string               $to       The generic status.
	 * @param string               $actor    The acting user.
	 * @param DateTimeImmutable    $now      The moment.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @throws OCSBadRequestException When the core refuses the move.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function move(array $document, string $to, string $actor, DateTimeImmutable $now): array {
		try {
			return $this->lifecycle->transition(
				definition: $this->definition(),
				document: $document,
				to: $to,
				actor: $actor,
				moment: $now,
			);
		} catch (RefusedException $e) {
			throw new OCSBadRequestException($e->getSentence());
		}
	}//end move()

	/**
	 * The status a stored grant is in.
	 *
	 * A grant stored before it carried `currentStatus` (the repair step moves them) has its
	 * `status`; a draft that was already signed then is signed.
	 *
	 * @param array<string, mixed> $decision The stored beschikking.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function storedStatusOf(array $decision): string {
		return (new StoredDecisionStatus())->statusOf(decision: $decision);
	}//end storedStatusOf()

	/**
	 * The patch with the older `status` field kept in step: the current status where that field knows it, else draft.
	 *
	 * The subsidy register and its feed still filter on `status` = granted.
	 *
	 * @param array<string, mixed> $patch The patch, with its `currentStatus`.
	 *
	 * @return array<string, mixed> The patch with `status`.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function withLegacyStatus(array $patch): array {
		return (new StoredDecisionStatus())->withOlderField(patch: $patch, olderStatuses: self::LEGACY_STATUSES);
	}//end withLegacyStatus()
}//end class
