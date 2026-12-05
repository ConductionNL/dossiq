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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Board DqNota Parafen: who signs the note, in what order, who has and with
 * what remark. dossiq READS, decidiq DECIDES: the stages come from decidiq's
 * own route engine (`ApprovalRouteService::stagesFor`, the one reader of
 * stage rows), the remarks from its append-only approval actions. Nothing is
 * copied onto the case, so the card cannot disagree with decidiq's page.
 * Without decidiq, or for a case nobody routed, the answer is `routed: false`.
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
	 * @param LoggerInterface    $logger          A failing decidiq costs its card, nothing else.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly IUserManager $users,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The sign-off route a case travels, one row per step.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{routed: bool, steps: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	public function forCase(string $caseId): array {
		$caseId = trim($caseId);
		$engine = FleetAppId::getService(container: $this->container, canonical: 'decidiq', relative: 'Service\\ApprovalRouteService');
		if ($caseId === '' || $engine === null || method_exists($engine, 'stagesFor') === false) {
			return self::NOT_ROUTED;
		}

		try {
			$stages = (array)$engine->stagesFor(subject: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq could not read the sign-off route of case ' . $caseId . ': ' . $e->getMessage());

			return self::NOT_ROUTED;
		}

		if ($stages === []) {
			return self::NOT_ROUTED;
		}

		return ['routed' => true, 'steps' => $this->steps(stages: $stages, actions: $this->actions(caseId: $caseId))];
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
		foreach ($stages as $stage) {
			$stage = (array)$stage;
			$sequence = (int)($stage['sequence'] ?? 0);
			$atStep = ($actions[$sequence] ?? []);
			$last = [];
			if ($atStep !== []) {
				$last = $atStep[count($atStep) - 1];
			}

			$row = $this->row(stage: $stage, last: $last, previousAt: $previousAt);
			$rows[] = $row;
			if ($row['at'] !== '') {
				$previousAt = $row['at'];
			}
		}

		return $rows;
	}//end steps()

	/**
	 * One step as the card reads it.
	 *
	 * @param array<string, mixed> $stage      The stage.
	 * @param array<string, mixed> $last       The latest action at this step, or [].
	 * @param string               $previousAt When the step before was completed, '' when none.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $stage, array $last, string $previousAt): array {
		$label = trim((string)($stage['label'] ?? ''));
		$status = (string)($stage['status'] ?? 'pending');
		$uid = trim((string)($last['actor'] ?? ''));
		if ($uid === '' || $status !== 'decided') {
			$uid = trim((string)($stage['assignedPerson'] ?? ''));
		}

		$name = $this->displayName(uid: $uid);
		$state = $this->state(stage: $stage, last: $last, uid: $uid);
		$done = ($status === 'decided' && $state !== 'returned');
		$at = '';
		if ($status === 'decided') {
			$at = (string)($last['recordedAt'] ?? ($stage['decidedAt'] ?? ''));
		}

		$waitingSince = '';
		if ($status === 'active') {
			$waitingSince = $previousAt;
		}

		return [
			'sequence' => (int)($stage['sequence'] ?? 0),
			'name' => ($name !== '' ? $name : $label),
			'role' => ($name !== '' ? $label : ''),
			'state' => $state,
			'signed' => ($done === true ? 'yes' : 'no'),
			'at' => $at,
			'waitingSince' => $waitingSince,
			'comment' => trim((string)($last['comment'] ?? ($last['advice'] ?? ''))),
		];
	}//end row()

	/**
	 * The step's state word: submitted, approved, approvedWithRemark, returned,
	 * skipped, yours (the reader's own open step), active or pending.
	 *
	 * @param array<string, mixed> $stage The stage.
	 * @param array<string, mixed> $last  The latest action at this step, or [].
	 * @param string               $uid   The person at this step, '' for a role.
	 *
	 * @return string
	 */
	private function state(array $stage, array $last, string $uid): string {
		$status = (string)($stage['status'] ?? 'pending');
		if ($status === 'skipped') {
			return 'skipped';
		}

		if ($status === 'active') {
			$reader = $this->session->getUser()?->getUID();
			return ($uid !== '' && $uid === $reader) ? 'yours' : 'active';
		}

		if ($status !== 'decided') {
			return 'pending';
		}

		if ((string)($last['action'] ?? '') === 'returned' || (string)($stage['outcome'] ?? '') === 'returned') {
			return 'returned';
		}

		if ((string)($stage['stageType'] ?? '') === 'preparatory') {
			return 'submitted';
		}

		return trim((string)($last['comment'] ?? '')) !== '' ? 'approvedWithRemark' : 'approved';
	}//end state()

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

		try {
			$rows = $this->searchObjectsAsArrays(objectService: $objectService, register: 'decidiq', schema: 'approval-action', filters: ['subject' => $caseId, '_limit' => 200]);
		} catch (Throwable $e) {
			$this->logger->info('Dossiq read no approval actions of case ' . $caseId . ': ' . $e->getMessage());

			return [];
		}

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
