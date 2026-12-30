<?php

/**
 * The sign-off route a case travels, as decidiq holds it, one row per step.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Support\FleetAppId;
use InvalidArgumentException;
use OCP\IUserManager;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Board DqNota Parafen: who signs the note, in what order, who has and with
 * what remark. dossiq READS, decidiq DECIDES: the stages come from decidiq's
 * own route engine (`ApprovalRouteService::stagesFor`, the one reader of
 * stage rows), the remarks from its append-only approval actions. Nothing is
 * copied onto the case, so the card cannot disagree with decidiq's page.
 * Without decidiq, or for a case nobody routed, the answer is `routed: false`;
 * a decidiq or register that fails to answer throws, so the card says the
 * route could not be read instead of claiming there is none.
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */
class CaseApprovalRoute implements CaseApprovalRouteInterface {

	use SearchesObjects;

	/**
	 * The answer for a case with no route.
	 *
	 * @var array{routed: bool, yourTurn: bool, steps: array<int, array<string, mixed>>}
	 */
	public const NOT_ROUTED = ['routed' => false, 'yourTurn' => false, 'steps' => []];

	/**
	 * The acts a signer can take on their step.
	 *
	 * @var array<string, true>
	 */
	public const ACTS = ['sign' => true, 'return' => true];

	/**
	 * The verb that completes a stage, per stage type (decidiq's own pairing); any other type approves.
	 *
	 * @var array<string, string>
	 */
	private const SIGN_VERBS = ['endorsement' => 'endorsed', 'advisory' => 'advised', 'decisive' => 'approved'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container       For the duck-typed decidiq lookup.
	 * @param SettingsService    $settingsService The object service.
	 * @param IUserManager       $users           Display names of the signers.
	 * @param IUserSession       $session         The reader, whose own step reads "your turn".
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly IUserManager $users,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * The sign-off route a case travels, one row per step.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{routed: bool, yourTurn: bool, steps: array<int, array<string, mixed>>}
	 *
	 * @throws Throwable When decidiq or the register cannot be read; the endpoint answers that, not "no route".
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	#[Override]
	public function forCase(string $caseId): array {
		$caseId = trim($caseId);
		$engine = FleetAppId::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\ApprovalRouteService');
		if ($caseId === '' || $engine === null || method_exists($engine, 'stagesFor') === false) {
			return self::NOT_ROUTED;
		}

		$stages = (array)$engine->stagesFor(subject: $caseId);
		if ($stages === []) {
			return self::NOT_ROUTED;
		}

		$steps = $this->steps(stages: $this->withPersons(stages: $stages), actions: $this->actions(caseId: $caseId));
		$yours = array_filter($steps, static fn (array $row): bool => $row['state'] === 'yours');

		return ['routed' => true, 'yourTurn' => $yours !== [], 'steps' => $steps];
	}//end forCase()

	/**
	 * Record the reader's act on their own open step of the case's route, in decidiq.
	 *
	 * `sign` completes the step with the verb its stage type takes (endorsement: endorsed, advisory:
	 * advised, otherwise approved), with the remark when one is given; `return` sends the route back
	 * with the remark as its reason. Only the person the step names acts: a stage that names nobody
	 * would let decidiq accept anyone, so the person its route's step names counts here.
	 *
	 * @param string $caseId  The case uuid.
	 * @param string $act     `sign` or `return`.
	 * @param string $comment The remark, required for `return`.
	 *
	 * @return array<string, mixed> The action decidiq recorded.
	 *
	 * @throws InvalidArgumentException When the act cannot be recorded: unknown act, no reason, not the reader's turn.
	 * @throws Throwable                When decidiq refuses or cannot be reached.
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-signer-on-turn-acts-from-the-notes-header
	 */
	#[Override]
	public function record(string $caseId, string $act, string $comment): array {
		$caseId = trim($caseId);
		$comment = trim($comment);
		$this->assertActable(act: $act, comment: $comment);
		$engine = $this->routeEngine(caseId: $caseId);
		$reader = $this->readerUid();
		$stage = $this->readersOpenStage(stages: $this->withPersons(stages: (array)$engine->stagesFor(subject: $caseId)), reader: $reader);
		if ($stage === null) {
			throw new InvalidArgumentException('It is not your turn on this route.');
		}

		$given    = ['caseId' => $caseId, 'reader' => $reader, 'act' => $act, 'comment' => $comment];
		$recorded = (array)$engine->record(action: $this->action(stage: $stage, given: $given));
		$this->announce(caseId: $caseId);

		return $recorded;
	}//end record()

	/**
	 * decidiq's route engine, for a case that can be routed.
	 *
	 * @param string $caseId The trimmed case uuid.
	 *
	 * @return object
	 *
	 * @throws InvalidArgumentException Without a case id or without decidiq.
	 */
	private function routeEngine(string $caseId): object {
		$engine = FleetAppId::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\ApprovalRouteService');
		if ($caseId === '' || $engine === null || method_exists($engine, 'record') === false) {
			throw new InvalidArgumentException('This case has no sign-off route.');
		}

		return $engine;
	}//end routeEngine()

	/**
	 * Let decidiq announce a route the act concluded, as its own endpoint does after an act.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return void
	 */
	private function announce(string $caseId): void {
		$announcer = FleetAppId::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\ApprovalRouteConclusionAnnouncer');
		if ($announcer !== null && method_exists($announcer, 'announceIfConcluded') === true) {
			$announcer->announceIfConcluded(subject: $caseId);
		}
	}//end announce()

	/**
	 * The signed-in reader's uid, '' when nobody is signed in.
	 *
	 * @return string
	 */
	private function readerUid(): string {
		return (string)($this->session->getUser()?->getUID() ?? '');
	}//end readerUid()

	/**
	 * Refuse an unknown act, or a return without its reason.
	 *
	 * @param string $act     The act.
	 * @param string $comment The trimmed remark.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the act cannot be taken as asked.
	 */
	private function assertActable(string $act, string $comment): void {
		if (isset(self::ACTS[$act]) === false) {
			throw new InvalidArgumentException('Unknown act: ' . $act);
		}

		if ($act === 'return' && $comment === '') {
			throw new InvalidArgumentException('Say what the writer should change.');
		}
	}//end assertActable()

	/**
	 * The decidiq action for the reader's act on their stage.
	 *
	 * @param array<string, mixed> $stage The reader's open stage.
	 * @param array<string, mixed> $given The caseId, reader uid, act (`sign` or `return`) and trimmed comment.
	 *
	 * @return array<string, mixed>
	 */
	private function action(array $stage, array $given): array {
		$comment = (string)$given['comment'];
		$verb    = self::verbOf(stage: $stage, act: (string)$given['act']);

		return [
			'subject' => (string)$given['caseId'],
			'subjectSchema' => 'case',
			'step' => (int)($stage['sequence'] ?? 0),
			'actor' => (string)$given['reader'],
			'actorType' => 'user',
			'action' => $verb,
			'comment' => $comment,
			'advice' => self::adviceOf(verb: $verb, comment: $comment),
		];
	}//end action()

	/**
	 * The verb decidiq records for an act on a stage: the stage type's sign verb, or `returned`.
	 *
	 * @param array<string, mixed> $stage The reader's open stage.
	 * @param string               $act   `sign` or `return`.
	 *
	 * @return string The verb.
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	private static function verbOf(array $stage, string $act): string {
		if ($act !== 'sign') {
			return 'returned';
		}

		return (self::SIGN_VERBS[(string)($stage['stageType'] ?? '')] ?? 'approved');
	}//end verbOf()

	/**
	 * The advice an act records: the comment when the stage advises, else nothing.
	 *
	 * @param string $verb    The verb decidiq records.
	 * @param string $comment The reader's comment.
	 *
	 * @return string The advice.
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	private static function adviceOf(string $verb, string $comment): string {
		if ($verb === 'advised') {
			return $comment;
		}

		return '';
	}//end adviceOf()

	/**
	 * The active stage the reader is named on, or null.
	 *
	 * @param array<int, array<string, mixed>> $stages The stages, each naming its person.
	 * @param string                           $reader The reader's uid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readersOpenStage(array $stages, string $reader): ?array {
		if ($reader === '') {
			return null;
		}

		foreach ($stages as $stage) {
			if ((string)($stage['status'] ?? '') === 'active' && trim((string)($stage['assignedPerson'] ?? '')) === $reader) {
				return $stage;
			}
		}

		return null;
	}//end readersOpenStage()

	/**
	 * One row per stage, in sequence order.
	 *
	 * @param array<int, mixed>                     $stages  The stages.
	 * @param array<int, array<int, array<string, mixed>>> $actions The actions per step, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function steps(array $stages, array $actions): array {
		$rows = [];
		usort($stages, static fn ($one, $two): int => ((int)(((array)$one)['sequence'] ?? 0) <=> (int)(((array)$two)['sequence'] ?? 0)));
		$previousAt = '';
		$reader = $this->readerUid();
		$shaper = new CaseSignOffStep();
		foreach ($stages as $stage) {
			$stage = (array)$stage;
			$sequence = (int)($stage['sequence'] ?? 0);
			$atStep = ($actions[$sequence] ?? []);
			$last = [];
			if ($atStep !== []) {
				$last = $atStep[count($atStep) - 1];
			}

			$uid = $shaper->personOf(stage: $stage, last: $last);
			$row = $shaper->row(stage: $stage, last: $last, names: ['person' => $this->displayName(uid: $uid), 'reader' => $reader], previousAt: $previousAt);
			$rows[] = $row;
			if ($row['at'] !== '') {
				$previousAt = $row['at'];
			}
		}

		return $rows;
	}//end steps()


	/**
	 * The stages, each naming its person: its own assignedPerson, else the person its route's step names.
	 *
	 * A stage instantiated from a route copies the step's person only when the step names one by uuid; a
	 * route whose step names a user (`actorType: person`, `actor: <uid>`) leaves the stage without one, so
	 * the open step would read as nobody's. The route template is decidiq's own row, read, never written.
	 *
	 * @param array<int, mixed> $stages The stages.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withPersons(array $stages): array {
		$stages = array_map(static fn ($stage): array => (array)$stage, $stages);
		$routeIds = array_map(static fn (array $stage): string => trim((string)($stage['route'] ?? '')), $stages);
		$routeIds = array_values(array_unique(array_filter($routeIds)));
		if ($routeIds === []) {
			return $stages;
		}

		$people = $this->routePeople(routeIds: $routeIds);
		foreach ($stages as $index => $stage) {
			if (trim((string)($stage['assignedPerson'] ?? '')) === '') {
				$stages[$index]['assignedPerson'] = ($people[(string)($stage['route'] ?? '')][(int)($stage['sequence'] ?? 0)] ?? '');
			}
		}

		return $stages;
	}//end withPersons()

	/**
	 * Per route, the user each person step names, keyed by the step's order.
	 *
	 * @param array<int, string> $routeIds The routes.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function routePeople(array $routeIds): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$routes = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: 'decidiq',
			schema: 'approval-route',
			filters: ['_ids' => $routeIds, '_limit' => count($routeIds)]
		);

		$people = [];
		foreach ($routes as $route) {
			$id = (string)($route['id'] ?? ($route['@self']['id'] ?? ''));
			foreach ((array)($route['steps'] ?? []) as $step) {
				$step = (array)$step;
				if ((string)($step['actorType'] ?? 'role') === 'person' && trim((string)($step['actor'] ?? '')) !== '') {
					$people[$id][(int)($step['order'] ?? 0)] = trim((string)$step['actor']);
				}
			}
		}

		return $people;
	}//end routePeople()

	/**
	 * The case's approval actions per step, oldest first.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private function actions(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: 'decidiq',
			schema: 'approval-action',
			filters: ['subject' => $caseId, '_limit' => 200]
		);

		usort($rows, static fn (array $one, array $two): int => ((string)($one['recordedAt'] ?? '') <=> (string)($two['recordedAt'] ?? '')));
		$perStep = [];
		foreach ($rows as $row) {
			$perStep[(int)($row['step'] ?? 0)][] = $row;
		}

		return $perStep;
	}//end actions()

	/**
	 * A user's display name, '' for an empty or unknown uid.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string
	 */
	private function displayName(string $uid): string {
		if ($uid === '') {
			return '';
		}

		return (string)($this->users->getDisplayName($uid) ?? '');
	}//end displayName()
}//end class
