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
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Support\FleetAppId;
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
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */
class CaseApprovalRoute implements CaseApprovalRouteInterface {

	use SearchesObjects;

	/**
	 * The answer for a case with no route.
	 *
	 * @var array{routed: bool, steps: array<int, array<string, mixed>>}
	 */
	public const NOT_ROUTED = ['routed' => false, 'steps' => []];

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
	 * @return array{routed: bool, steps: array<int, array<string, mixed>>}
	 *
	 * @throws Throwable When decidiq or the register cannot be read; the endpoint answers that, not "no route".
	 *
	 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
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

		return ['routed' => true, 'steps' => $this->steps(stages: $this->withPersons(stages: $stages), actions: $this->actions(caseId: $caseId))];
	}//end forCase()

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
		$reader = (string)($this->session->getUser()?->getUID() ?? '');
		$shaper = new CaseApprovalStep();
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
