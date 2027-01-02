<?php

/**
 * Dossiq intake fan-out.
 *
 * One melding about a broken streetlight in a park is a handhaving case for one
 * department and an onderhoud case for another. Today it opens one case and the
 * second department never hears. GLPI declares the destinations on the form,
 * about thirty settable fields each, and the lane's own distinction from the
 * case hierarchy is exact: a hierarchy is a relation drawn after the fact, this
 * is the fan-out at intake.
 *
 * WHAT IS BORROWED AND WHAT IS MISSING. The form that carries the declaration
 * belongs in buildiq, under `forms-per-case-type`, which does not exist yet. So
 * the destinations are declared on the intake case type here, and move to the
 * form when buildiq has one. The relation between the created cases wants
 * openregister's `relation-types-with-inverses`, which does not exist either, so
 * the fan-out uses the existing related-cases link. That link carries no inverse
 * name: both sides read the same word, and neither says "this one was fanned out
 * from that one". The limitation is recorded here rather than hidden, because a
 * relation that looks richer than it is costs more than one that says what it
 * is.
 *
 * A DESTINATION THAT FAILS STOPS NOTHING SILENTLY. A retired case type on one
 * destination must not cost the other departments their case. Each destination
 * is created on its own and each failure is reported with its reason, so a
 * handler can see that one of three is missing rather than discover it months
 * later.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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
 * @spec openspec/specs/kcc-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Routing\RoutingNote;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * One submission, several cases, each in its own department.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/kcc-routing/spec.md
 */
class IntakeFanOut implements IntakeFanOutInterface {

	use SearchesObjects;

	/**
	 * The case-type property declaring the destinations.
	 */
	public const PROPERTY = 'intakeDestinations';

	/**
	 * The relation the created cases are tied together with.
	 *
	 * Cases opened by one submission belong together without one leading the
	 * other, so they are tied with `samenhang`, which the case schema declares
	 * symmetric: both ends read "hangt samen met" because openregister resolves
	 * the label from the schema and refuses an inverse on a symmetric type.
	 *
	 * This used to be `subject`, chosen because it was the nearest thing dossiq
	 * had while openregister's `relation-types-with-inverses` was unbuilt. It
	 * is built (openregister#3764), so the answer no longer has to warn that
	 * the link reads the same word for two different things.
	 *
	 * @see \OCA\Dossiq\Service\CaseRelationService::RELATION_SAMENHANG
	 */
	public const RELATION = CaseRelationService::RELATION_SAMENHANG;

	/**
	 * The rule a fan-out with no usable destination names.
	 */
	public const RULE_NO_DESTINATIONS = 'intake-form-declares-no-destination';

	/**
	 * The rule a fan-out with no register names.
	 */
	public const RULE_NOT_CONFIGURED = 'intake-fan-out-register-not-configured';

	/**
	 * Constructor.
	 *
	 * @param SettingsService     $settingsService  Register and schema resolution.
	 * @param CaseTypeResolver    $caseTypeResolver The effective case type.
	 * @param CaseRelationService $relations        The peer relation between cases.
	 * @param LoggerInterface     $logger           Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeResolver $caseTypeResolver,
		private readonly CaseRelationService $relations,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The destinations this intake form declares, enabled ones only.
	 *
	 * @param array<string, mixed> $caseType The effective intake case type row.
	 *
	 * @return array<int, array{title: string, caseType: string, department: string}>
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 */
	public function destinationsFor(array $caseType): array {
		$declared = ($caseType[self::PROPERTY] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		$destinations = [];
		foreach ($declared as $entry) {
			$destination = $this->destinationOf(entry: $entry);
			if ($destination !== null) {
				$destinations[] = $destination;
			}
		}

		return $destinations;
	}//end destinationsFor()

	/**
	 * One declared destination, or null when it is disabled or names no case type.
	 *
	 * @param mixed $entry One declared entry.
	 *
	 * @return array{title: string, caseType: string, department: string}|null The destination.
	 */
	private function destinationOf(mixed $entry): ?array {
		if (is_array($entry) === false || ($entry['enabled'] ?? true) === false) {
			return null;
		}

		$target = $this->referenceOf(value: ($entry['caseType'] ?? ''));
		if ($target === '') {
			return null;
		}

		return [
			'title' => trim((string)($entry['title'] ?? '')),
			'caseType' => $target,
			'department' => trim((string)($entry['department'] ?? '')),
		];
	}//end destinationOf()

	/**
	 * Open one case per declared destination, and tie them together.
	 *
	 * @param string               $formCaseTypeId The intake case type the form maps to.
	 * @param array<string, mixed> $submission     The submitted values every case starts from.
	 * @param string               $submissionId   The submission's own identifier.
	 *
	 * @return array{created: array<int, array<string, mixed>>, failed: array<int, array<string, string>>}
	 *
	 * @throws RefusedException When nothing is declared or the register is absent.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 */
	#[Override]
	public function submit(string $formCaseTypeId, array $submission, string $submissionId): array {
		$destinations = $this->declaredDestinations(formCaseTypeId: $formCaseTypeId);

		return $this->fanOut(run: new FanOutRun(submission: $submission, submissionId: $submissionId), destinations: $destinations);
	}//end submit()

	/**
	 * The destinations the form's case type declares; there must be at least one.
	 *
	 * @param string $formCaseTypeId The intake case type the form maps to.
	 *
	 * @return array<int, array{title: string, caseType: string, department: string}> The destinations.
	 *
	 * @throws RefusedException When nothing is declared.
	 */
	private function declaredDestinations(string $formCaseTypeId): array {
		$caseType = $this->caseTypeResolver->effectiveCaseType(caseTypeId: $formCaseTypeId);
		$destinations = $this->destinationsFor(caseType: $caseType);
		if ($destinations === []) {
			throw new RefusedException(
				rule: self::RULE_NO_DESTINATIONS,
				sentence: 'This intake form declares no destination, so submitting it would '
					. 'open no case at all.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		return $destinations;
	}//end declaredDestinations()

	/**
	 * Open one case per destination, tie them together and note the routing.
	 *
	 * @param FanOutRun                                                              $run          The submission and what it opened so far.
	 * @param array<int, array{title: string, caseType: string, department: string}> $destinations The declared destinations.
	 *
	 * @return array{created: array<int, array<string, mixed>>, failed: array<int, array<string, string>>}
	 *
	 * @throws RefusedException When the register is absent.
	 */
	private function fanOut(FanOutRun $run, array $destinations): array {
		foreach ($destinations as $destination) {
			$this->openFor(run: $run, destination: $destination);
		}

		$this->tieTogether(created: $run->created);
		$this->noteRouting(run: $run);

		return [
			'created' => $run->created,
			'failed' => $run->failed,
		];
	}//end fanOut()

	/**
	 * Open the case of one destination, or report the destination as failed.
	 *
	 * @param FanOutRun                                                 $run         The fan-out.
	 * @param array{title: string, caseType: string, department: string} $destination The destination.
	 *
	 * @return void
	 */
	private function openFor(FanOutRun $run, array $destination): void {
		try {
			$run->created[] = $this->open(destination: $destination, run: $run);
		} catch (Throwable $e) {
			$reason = $this->readableReason(error: $e);
			$this->logger->warning(
				'Dossiq fan-out: destination {destination} opened no case',
				['destination' => $destination['title'], 'reason' => $reason],
			);
			$run->failed[] = [
				'destination' => $destination['title'],
				'caseType' => $destination['caseType'],
				'reason' => $reason,
			];
		}//end try
	}//end openFor()

	/**
	 * Tie every created case to every other one from the same submission.
	 *
	 * @param array<int, array<string, mixed>> $created The cases that were opened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 */
	private function tieTogether(array $created): void {
		$ids = $this->idsOf(cases: $created);

		$count = count($ids);
		for ($i = 0; $i < $count; $i++) {
			for ($j = ($i + 1); $j < $count; $j++) {
				$this->relations->addRelation(
					caseId: $ids[$i],
					targetId: $ids[$j],
					natureRelationship: self::RELATION,
					notes: 'Opened from the same submission.',
				);
			}
		}
	}//end tieTogether()

	/**
	 * The non-empty identifiers of the opened cases.
	 *
	 * @param array<int, array<string, mixed>> $cases The cases that were opened.
	 *
	 * @return array<int, string> The identifiers.
	 */
	private function idsOf(array $cases): array {
		$ids = [];
		foreach ($cases as $case) {
			$id = trim((string)($case['id'] ?? ''));
			if ($id !== '') {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * Open one case for one destination.
	 *
	 * @param array{title: string, caseType: string, department: string} $destination The destination.
	 * @param FanOutRun                                                 $run         The fan-out, with the submission.
	 *
	 * @return array<string, mixed> `{id, caseType, department, title}`.
	 *
	 * @throws RefusedException When the register is absent or the write failed.
	 */
	private function open(array $destination, FanOutRun $run): array {
		[$objectService, $register, $schema] = $this->caseStore();
		$stored = $this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(register: $register, schema: $schema, object: self::payloadFor(destination: $destination, run: $run))
		);
		if ($stored === null) {
			throw $this->notWritten(title: $destination['title']);
		}

		return $this->openedCase(destination: $destination, stored: $stored);
	}//end open()

	/**
	 * The refusal for a case the register did not write.
	 *
	 * @param string $title The destination's title.
	 *
	 * @return RefusedException The refusal.
	 */
	private function notWritten(string $title): RefusedException {
		return new RefusedException(
			rule: self::RULE_NOT_CONFIGURED,
			sentence: 'The case for ' . $title . ' was not written.',
			status: RefusedException::STATUS_UNPROCESSABLE,
		);
	}//end notWritten()

	/**
	 * What the fan-out reports for a written case.
	 *
	 * @param array{title: string, caseType: string, department: string} $destination The destination.
	 * @param array<string, mixed>                                      $stored      The stored object.
	 *
	 * @return array<string, mixed> `{id, caseType, department, title}`.
	 */
	private function openedCase(array $destination, array $stored): array {
		return [
			'id' => (string)($stored['@self']['id'] ?? ($stored['id'] ?? '')),
			'caseType' => $destination['caseType'],
			'department' => $destination['department'],
			'title' => $destination['title'],
		];
	}//end openedCase()

	/**
	 * The ObjectService, register and schema cases are written to.
	 *
	 * @return array{0: object, 1: string, 2: string} ObjectService, register, schema.
	 *
	 * @throws RefusedException When the register is not configured.
	 */
	private function caseStore(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			throw new RefusedException(
				rule: self::RULE_NOT_CONFIGURED,
				sentence: 'The register is not configured, so the submission opened no case.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		return [$objectService, $register, $schema];
	}//end caseStore()

	/**
	 * The case one destination opens: the submitted values, its case type and department, and the submission.
	 *
	 * @param array{title: string, caseType: string, department: string} $destination The destination.
	 * @param FanOutRun                                                 $run         The fan-out.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private static function payloadFor(array $destination, FanOutRun $run): array {
		// Each destination's case opens in its own case type's initial status,
		// which OpenRegister fills in; a status the submission names is not it.
		$submission = array_diff_key($run->submission, CallerIdentity::KEYS + ['status' => true]);

		return array_merge(
			$submission,
			[
				'caseType' => $destination['caseType'],
				'assignedGroup' => $destination['department'],
				'intakeSubmission' => $run->submissionId,
			]
		);
	}//end payloadFor()

	/**
	 * Leave a routing note on every opened case of a split or partial fan-out.
	 *
	 * A note that cannot be written costs no case: the fan-out stands.
	 *
	 * @param FanOutRun $run The submission, the cases it opened and the destinations that opened none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-routing/spec.md#requirement-a-case-keeps-a-note-of-its-last-routing-event
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function noteRouting(FanOutRun $run): void {
		$created = $run->created;
		$failed = $run->failed;
		if (count($created) < 2 && $failed === []) {
			return;
		}

		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_schema');
		foreach ($created as $case) {
			try {
				$this->patchObjectAsArray(
					objectService: $objectService,
					register: $register,
					schema: $schema,
					id: (string)$case['id'],
					changes: ['routingNote' => self::splitNote(run: $run, title: (string)$case['title'])]
				);
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq fan-out: the routing note of case {case} was not written',
					['case' => $case['id'], 'reason' => $e->getMessage()],
				);
			}
		}
	}//end noteRouting()

	/**
	 * The routing note of one case of a split submission: the other cases it became and what failed.
	 *
	 * @param FanOutRun $run   The fan-out run.
	 * @param string    $title The case's title.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private static function splitNote(FanOutRun $run, string $title): array {
		$siblings = array_values(array_diff(array_column($run->created, 'title'), [$title]));

		return (new RoutingNote())->intakeSplit(submission: $run->submissionId, siblings: $siblings, failed: $run->failed);
	}//end splitNote()

	/**
	 * Why one destination failed, in a sentence a handler can read.
	 *
	 * A {@see RefusedException} carries the engine code in `getMessage()` and
	 * the prose in `getSentence()`, so reporting the message would put
	 * `intake_fan_out_register_not_configured` on screen beside a department
	 * name.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return string One sentence.
	 */
	private function readableReason(Throwable $error): string {
		if ($error instanceof RefusedException === true) {
			return $error->getSentence();
		}

		return $error->getMessage();
	}//end readableReason()

	/**
	 * One reference, whether it arrived as a string or as an expanded object.
	 *
	 * @param mixed $value The declared reference.
	 *
	 * @return string The UUID, or ''.
	 */
	private function referenceOf(mixed $value): string {
		if (is_array($value) === true) {
			return trim((string)($value['id'] ?? ($value['@self']['id'] ?? '')));
		}

		return trim((string)$value);
	}//end referenceOf()
}//end class
