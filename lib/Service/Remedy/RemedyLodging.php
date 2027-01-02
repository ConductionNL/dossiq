<?php

/**
 * Dossiq remedy lodging
 *
 * Registers a remedy (a bezwaar, a beroep, whatever the case type declares)
 * against the decision of a decided case, in one request: it opens a case of
 * the case type the remedy declaration names, linked to the decided case,
 * and records the objection on it through the role its case type declares
 * to contest a decision (`relations[]`, linked-case-with-a-role): the link
 * relates the two cases and writes the role's record. When the record fails
 * the new case is deleted again, so no remedy case exists without its objection.
 *
 * Generic (decision 182): what may be lodged, within how many days and which
 * case type it opens is the case type's `remedy` declaration. The Woo request
 * case type is the first to configure it (bezwaar, 42 days, the Bezwaar case
 * type).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Remedy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Remedy;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\RemedyLodgingInterface;
use OCA\Dossiq\Kernel\Contracts\RoleLinkServiceInterface;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\Dossiq\Service\TermTimerService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Opens the remedy case against a decided case and records its objection.
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
 */
class RemedyLodging implements RemedyLodgingInterface {
	use SearchesObjects;
	use RequiresObjectService;

	/**
	 * The channels the objection schema accepts for `receivedChannel`.
	 */
	public const CHANNELS = ['brief', 'email', 'form', 'balie'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService          $settingsService Register, schemas and OpenRegister.
	 * @param CaseRemedy               $caseRemedy      What the decided case's case type declares.
	 * @param RoleLinkServiceInterface $links           Links the remedy case to the decision by its declared role.
	 * @param LoggerInterface          $logger          Logger.
	 * @param CaseDateNormaliser       $dates           The one place a stored date is read.
	 * @param TermTimerService|null $timerService The engine calendar bridge; without it the term ends on the counted day.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseRemedy $caseRemedy,
		private readonly RoleLinkServiceInterface $links,
		private readonly LoggerInterface $logger,
		private readonly CaseDateNormaliser $dates,
		private readonly ?TermTimerService $timerService = null,
	) {
	}//end __construct()

	/**
	 * Lodge a remedy against the decision of a decided case.
	 *
	 * @param string               $caseId    The decided case.
	 * @param array<string, mixed> $objection The objection fields (receivedDate, receivedChannel, grounds, ...).
	 *
	 * @return array{caseId: string, objectionId: string, deadline: string, isTimely: bool}
	 *
	 * @throws RefusedException When the case has no decision or declares no remedy case type.
	 * @throws RuntimeException When OpenRegister is unavailable or the objection cannot be recorded.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-lodged-remedy-is-judged-timely-against-the-declared-term-req-rml-002
	 */
	public function lodge(string $caseId, array $objection): array {
		$objectService = $this->requireObjectService();
		[$register, $caseSchema] = $this->registerAndCaseSchema();
		$store = ['objectService' => $objectService, 'register' => $register, 'caseSchema' => $caseSchema];
		$decision = $this->requireDecision(store: $store, caseId: $caseId);

		$this->assertComplete(objection: $objection);

		$remedy = $this->requireRemedyCaseType(caseId: $caseId);

		$received = ($this->dates->tryParse(value: ($objection['receivedDate'] ?? null)) ?? $this->dates->today());
		$isTimely = $this->isTimely(decision: $decision, termDays: $remedy['termDays'], received: $received);
		$opened = $this->openRemedyCase(store: $store, opening: ['caseId' => $caseId, 'remedy' => $remedy, 'received' => $received]);
		$openedId = self::openedIdOf(opened: $opened);

		$record = $this->recordObjection(
			store: $store,
			filing: [
				'openedId' => $openedId,
				'decision' => $decision,
				'objection' => ['receivedDate' => $received->format('Y-m-d'), 'isTimely' => $isTimely] + $objection,
			]
		);

		if ($isTimely === true) {
			// A remedy term completed in time breaches no more, so its declared expiry acts never run.
			$this->caseRemedy->completeTerm(caseId: $caseId, decisionId: (string)($decision['id'] ?? ($decision['uuid'] ?? '')));
		}

		return self::lodged(record: $record, opened: $opened, isTimely: $isTimely);
	}//end lodge()

	/**
	 * The configured register and case schema.
	 *
	 * @return array{0: string, 1: string} The register and the case schema.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private function registerAndCaseSchema(): array {
		$register = (string)$this->settingsService->getConfigValue(key: 'register');
		$caseSchema = (string)$this->settingsService->getConfigValue(key: 'case_schema');

		return [$register, $caseSchema];
	}//end registerAndCaseSchema()

	/**
	 * The id of the opened remedy case, or an exception when it has none.
	 *
	 * @param array<string, mixed> $opened The opened remedy case.
	 *
	 * @return string The id.
	 *
	 * @throws RuntimeException When the remedy case could not be opened.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private static function openedIdOf(array $opened): string {
		$openedId = (string)($opened['id'] ?? ($opened['uuid'] ?? ''));
		if ($openedId === '') {
			throw new RuntimeException('The remedy case could not be opened');
		}

		return $openedId;
	}//end openedIdOf()

	/**
	 * What lodging a remedy answers.
	 *
	 * @param array<string, mixed> $record   The recorded objection.
	 * @param array<string, mixed> $opened   The opened remedy case, for its id and deadline.
	 * @param bool                 $isTimely Whether the remedy was lodged in time.
	 *
	 * @return array{caseId: string, objectionId: string, deadline: string, isTimely: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private static function lodged(array $record, array $opened, bool $isTimely): array {
		return [
			'caseId' => self::openedIdOf(opened: $opened),
			'objectionId' => (string)($record['id'] ?? ($record['uuid'] ?? '')),
			'deadline' => (string)($opened['plannedEndDate'] ?? ($opened['deadline'] ?? '')),
			'isTimely' => $isTimely,
		];
	}//end lodged()

	/**
	 * The latest decision of the case, refusing when there is none or it was not made known.
	 *
	 * @param array{objectService: object, register: string, caseSchema: string} $store  Where the cases and decisions live.
	 * @param string                                                            $caseId The decided case.
	 *
	 * @return array<string, mixed> The decision.
	 *
	 * @throws RefusedException When the case has no decision, or its decision was not sent (no decisionSentOn).
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private function requireDecision(array $store, string $caseId): array {
		$decision = $this->latestDecision(store: $store, caseId: $caseId);
		if ($decision === null) {
			throw new RefusedException(
				rule: 'remedy-no-decision',
				sentence: 'This case has no decision yet, so nothing can be lodged against it.',
				status: RefusedException::STATUS_REFUSED,
			);
		}

		$this->assertDecisionSent(store: $store, caseId: $caseId);

		return $decision;
	}//end requireDecision()

	/**
	 * Refuse a case whose decision was not made known yet.
	 *
	 * @param array<string, mixed> $store  The object service, register and schemas.
	 * @param string               $caseId The decided case.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case has no decisionSentOn.
	 */
	private function assertDecisionSent(array $store, string $caseId): void {
		// One rule with the menu and the Next step answer (dossiq #5387): a remedy
		// runs against a decision made known, which is the day CaseRemedy::recordSent
		// stamped on the case. A recorded but unsent decision is not yet contestable.
		$case = $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['caseSchema'],
			id: $caseId
		) ?? [];
		if (trim((string)($case[CaseRemedy::SENT_FIELD] ?? '')) === '') {
			throw new RefusedException(
				rule: 'remedy-no-decision',
				sentence: 'The decision of this case has not been made known yet, so nothing can be lodged against it.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertDecisionSent()

	/**
	 * The remedy declaration of the case's type, refusing when it names no case type.
	 *
	 * @param string $caseId The decided case.
	 *
	 * @return array{kind: string, termDays: int, body: string, enabled: bool, caseType: string, id: string, label: string,
	 *               description: string, onExpiry: array<int, string>}
	 *         The remedy declaration.
	 *
	 * @throws RefusedException When the case type declares no remedy case type.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private function requireRemedyCaseType(string $caseId): array {
		$remedy = $this->caseRemedy->declarationOf(caseId: $caseId);
		if ($remedy['enabled'] === false || $remedy['caseType'] === '') {
			throw new RefusedException(
				rule: 'remedy-no-case-type',
				sentence: 'The case type of this case names no case type for a remedy against its decisions.',
				status: RefusedException::STATUS_REFUSED,
			);
		}

		return $remedy;
	}//end requireRemedyCaseType()

	/**
	 * Open the remedy case, titled after the decided case.
	 *
	 * @param array{objectService: object, register: string, caseSchema: string}              $store   Where the cases live.
	 * @param array{caseId: string, remedy: array<string, mixed>, received: DateTimeImmutable} $opening The decided case, the remedy
	 *                                                                                         declaration (its kind, for the title, and its
	 *                                                                                         case type) and when the remedy came in.
	 *
	 * @return array<string, mixed> The opened case, or an empty array.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 */
	private function openRemedyCase(array $store, array $opening): array {
		['caseId' => $caseId, 'remedy' => $remedy, 'received' => $received] = $opening;
		$decided = $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['caseSchema'],
			id: $caseId
		) ?? [];

		return $this->saveObjectAsArray(
			objectService: $store['objectService'],
			write: new ObjectWrite(
				register: $store['register'],
				schema: $store['caseSchema'],
				object: [
				'title' => trim(ucfirst((string)$remedy['kind']) . ': ' . (string)($decided['title'] ?? $caseId)),
				'caseType' => (string)$remedy['caseType'],
				'startDate' => $received->format('Y-m-d'),
			]
			)
		) ?? [];
	}//end openRemedyCase()

	/**
	 * Record the objection on the opened case, withdrawing the case when that fails.
	 *
	 * @param array{objectService: object, register: string, caseSchema: string}                     $store  Where the cases live.
	 * @param array{openedId: string, decision: array<string, mixed>, objection: array<string, mixed>} $filing The opened remedy case,
	 *                                                                                                the contested decision and the objection payload.
	 *
	 * @return array<string, mixed> The recorded objection.
	 *
	 * @throws RuntimeException When the objection cannot be recorded, or the remedy case type
	 *                          declares no role that contests a decision.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-remedy-is-lodged-against-a-decided-case-req-rml-001
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/tasks.md#2.2
	 */
	private function recordObjection(array $store, array $filing): array {
		try {
			$role = $this->links->roleTo(caseId: $filing['openedId'], targetSchema: 'decision_schema');
			if ($role === null) {
				throw new RuntimeException('The remedy case type declares no role that contests a decision.');
			}

			$record = $this->links->link(
				caseId: $filing['openedId'],
				role: $role,
				targetId: (string)($filing['decision']['id'] ?? ''),
				payload: $filing['objection'],
			)['record'];
			if ($record === null) {
				throw new RuntimeException('The role that contests a decision opens no objection record.');
			}
		} catch (Throwable $e) {
			$this->withdrawOpened(store: $store, caseId: $filing['openedId']);
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return $record;
	}//end recordObjection()

	/**
	 * Whether the remedy came in within the declared term.
	 *
	 * The term starts the day after the decision was made known (Awb 6:8) and
	 * runs `termDays` days, so its last day is the made-known date plus
	 * `termDays`. Made known is the publication date, else the delivery date,
	 * else the decision date. A late remedy is still registered (Awb 6:11).
	 *
	 * @param array<string, mixed> $decision The contested decision.
	 * @param int                  $termDays The declared term in days; 0 means no term to miss.
	 * @param DateTimeImmutable    $received When the remedy came in.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/remedy-lodging/spec.md#requirement-a-lodged-remedy-is-judged-timely-against-the-declared-term-req-rml-002
	 */
	public function isTimely(array $decision, int $termDays, DateTimeImmutable $received): bool {
		$madeKnown = null;
		foreach (['publicationDate', 'deliveryDate', 'decisionDate'] as $field) {
			$madeKnown = $this->dates->tryParse(value: ($decision[$field] ?? null));
			if ($madeKnown !== null) {
				break;
			}
		}

		if ($madeKnown === null || $termDays <= 0) {
			return true;
		}

		// Algemene termijnenwet art. 1: a term that ends on a Saturday, a
		// Sunday or a public holiday runs to the next working day.
		$end = $madeKnown->modify('+' . $termDays . ' days');
		$end = ($this->timerService?->rollTermEndFor(date: $end) ?? $end);

		// Compared as calendar days: a term ends at the end of its last day,
		// whatever hour either moment carries.
		return $this->dates->formatCalendarDate(moment: $received) <= $this->dates->formatCalendarDate(moment: $end);
	}//end isTimely()

	/**
	 * Refuse, before anything is opened, an objection the objection schema would refuse.
	 *
	 * @param array<string, mixed> $objection The objection fields.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the grounds are missing or the channel is not one the schema knows.
	 */
	private function assertComplete(array $objection): void {
		if (trim((string)($objection['grounds'] ?? '')) === '') {
			throw new RefusedException(
				rule: 'remedy-grounds-missing',
				sentence: 'Say on what grounds the objection is made.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		if (in_array((string)($objection['receivedChannel'] ?? ''), self::CHANNELS, true) === false) {
			throw new RefusedException(
				rule: 'remedy-channel-unknown',
				sentence: 'Say how the objection came in: by letter, e-mail, form or at the desk.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}
	}//end assertComplete()

	/**
	 * The case's most recent decision, or null.
	 *
	 * @param array{objectService: object, register: string, caseSchema: string} $store  Where the decisions live.
	 * @param string                                                            $caseId The decided case.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latestDecision(array $store, string $caseId): ?array {
		$schema = (string)$this->settingsService->getConfigValue(key: 'decision_schema');
		if ($schema === '' || $store['register'] === '') {
			return null;
		}

		$decisions = $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $schema,
			filters: ['case' => $caseId, '_limit' => 50],
		);
		usort(
			$decisions,
			static fn (array $left, array $right): int => strcmp((string)($right['decisionDate'] ?? ''), (string)($left['decisionDate'] ?? ''))
		);

		return ($decisions[0] ?? null);
	}//end latestDecision()

	/**
	 * Delete the remedy case again after its objection failed.
	 *
	 * @param array{objectService: object, register: string, caseSchema: string} $store  Where the cases live.
	 * @param string                                                            $caseId The case just opened.
	 *
	 * @return void
	 */
	private function withdrawOpened(array $store, string $caseId): void {
		try {
			$store['objectService']->deleteObject(
				new ObjectDeletion(uuid: $caseId, target: new ObjectFindTarget(register: $store['register'], schema: $store['caseSchema']))
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'A remedy case whose objection failed could not be deleted again',
				['app' => AppIdentity::APP_ID, 'caseId' => $caseId, 'error' => $e->getMessage()],
			);
		}
	}//end withdrawOpened()

}//end class
