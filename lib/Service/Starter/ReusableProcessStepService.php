<?php

/**
 * One process step, designed once, used by several case types.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Starter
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
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use Psr\Log\LoggerInterface;
use Override;

/**
 * A step several case types point at, rather than each keeping a copy.
 *
 * 🔑 A REFERENCE, AND THAT IS THE WHOLE DIFFERENCE FROM A COPY. Copying a step
 * into four case types means changing its lead time in four places, and the
 * fourth is the one nobody finds. Pointing at it means changing it once.
 *
 * 🔑 BOTH DIRECTIONS ARE READABLE, WHICH IS WHAT MAKES THE DELETE SAFE. A step
 * that only knows its own name cannot tell an administrator who would lose it,
 * so deleting one would be a decision made blind. `usedBy()` answers from the
 * case types, and `delete()` refuses while the answer is not empty and names
 * the case type that stopped it.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */
class ReusableProcessStepService implements ReusableProcessStepServiceInterface {

	/**
	 * The app config key naming the reusable step schema.
	 */
	public const STEPS = 'reusable_step_schema';

	/**
	 * The app config key naming the case type schema.
	 */
	public const CASE_TYPES = 'case_type_schema';

	/**
	 * The case type property holding the references.
	 */
	public const PROPERTY = 'reusableSteps';

	/**
	 * Constructor.
	 *
	 * @param StarterStore    $store  The OpenRegister seam.
	 * @param LoggerInterface $logger Logger.
	 * @param LanguageMapText $text A translatable title or name as one string.
	 */
	public function __construct(
		private readonly StarterStore $store,
		private readonly LoggerInterface $logger,
		private readonly LanguageMapText $text = new LanguageMapText(),
	) {
	}//end __construct()

	/**
	 * The reusable steps one case type uses.
	 *
	 * @param string $caseTypeId The case type's id.
	 *
	 * @return array<int, array<string, mixed>>|null The steps, or null when unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[Override]
	public function stepsOf(string $caseTypeId): ?array {
		$caseType = $this->store->row(configKey: self::CASE_TYPES, id: $caseTypeId);
		if ($caseType === null) {
			return null;
		}

		$ids = ($caseType[self::PROPERTY] ?? []);
		if (is_array($ids) === false) {
			return [];
		}

		$steps = [];
		foreach ($ids as $id) {
			$step = $this->store->row(configKey: self::STEPS, id: (string)$id);
			if ($step !== null) {
				$steps[] = $step;
			}
		}

		return $steps;
	}//end stepsOf()

	/**
	 * The case types that use one reusable step.
	 *
	 * @param string $stepId The step's id.
	 *
	 * @return array<int, array{id: string, title: string}>|null The case types,
	 *                                                           or null when unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[Override]
	public function usedBy(string $stepId): ?array {
		$caseTypes = $this->store->rows(configKey: self::CASE_TYPES);
		if ($caseTypes === null) {
			return null;
		}

		$users = [];
		foreach ($caseTypes as $caseType) {
			$ids = ($caseType[self::PROPERTY] ?? []);
			if (is_array($ids) === false) {
				continue;
			}

			foreach ($ids as $id) {
				if ((string)$id !== $stepId) {
					continue;
				}

				$users[] = [
					'id' => $this->store->idOf(row: $caseType),
					'title' => $this->text->textOf(value: ($caseType['title'] ?? null)),
				];
				break;
			}
		}

		return $users;
	}//end usedBy()

	/**
	 * The case types using each of several reusable steps, read in one pass.
	 *
	 * The case type page lists every step its type uses with who else uses it;
	 * asking `usedBy()` once per step would read every case type once per step.
	 *
	 * @param array<int, string> $stepIds The steps' ids.
	 *
	 * @return array<string, array<int, string>>|null The titles of the case
	 *         types using each step, by step id, or null when unreachable.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function usersOfSteps(array $stepIds): ?array {
		$users = array_fill_keys(array_map('strval', $stepIds), []);
		if ($users === []) {
			return [];
		}

		$caseTypes = $this->store->rows(configKey: self::CASE_TYPES);
		if ($caseTypes === null) {
			return null;
		}

		foreach ($caseTypes as $caseType) {
			$users = $this->withCaseTypeTitle(users: $users, caseType: $caseType);
		}

		return $users;
	}//end usersOfSteps()

	/**
	 * The step users with one case type's title added under every listed step
	 * it uses, once per step.
	 *
	 * @param array<string, array<int, string>> $users    The titles so far, by step id.
	 * @param array<string, mixed>              $caseType A case type row.
	 *
	 * @return array<string, array<int, string>> The titles, by step id.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function withCaseTypeTitle(array $users, array $caseType): array {
		$ids = ($caseType[self::PROPERTY] ?? []);
		if (is_array($ids) === false) {
			return $users;
		}

		$title = $this->text->textOf(value: ($caseType['title'] ?? null));
		foreach (array_unique(array_map('strval', $ids)) as $id) {
			if (array_key_exists($id, $users) === true) {
				$users[$id][] = $title;
			}
		}

		return $users;
	}//end withCaseTypeTitle()

	/**
	 * Point a case type at a reusable step.
	 *
	 * @param string $caseTypeId The case type's id.
	 * @param string $stepId     The step's id.
	 *
	 * @return boolean True when the reference is there afterwards.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	public function attach(string $caseTypeId, string $stepId): bool {
		$caseType = $this->store->row(configKey: self::CASE_TYPES, id: $caseTypeId);
		if ($caseType === null || $this->store->row(configKey: self::STEPS, id: $stepId) === null) {
			return false;
		}

		$ids = ($caseType[self::PROPERTY] ?? []);
		if (is_array($ids) === false) {
			$ids = [];
		}

		$ids = array_values(array_unique(array_map(static fn (mixed $id): string => (string)$id, $ids)));
		if (in_array($stepId, $ids, true) === true) {
			return true;
		}

		$ids[] = $stepId;
		$caseType[self::PROPERTY] = $ids;

		return ($this->store->save(configKey: self::CASE_TYPES, payload: $caseType, id: $caseTypeId) !== null);
	}//end attach()

	/**
	 * Save one step of a case type as a reusable step, and point the case type at it.
	 *
	 * The step is written once and referenced, not copied: the case type it
	 * came from lists it in `reusableSteps` from then on, and so can any other.
	 *
	 * @param string               $caseTypeId The case type the step comes from.
	 * @param array<string, mixed> $step       The step: name, description, leadTimeDays, assigneeRole.
	 *
	 * @return array{ok: bool, reason: string, id: string} What happened, and the new step's id.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[Override]
	public function saveAsReusable(string $caseTypeId, array $step): array {
		$name = trim((string) ($step['name'] ?? ''));
		if ($name === '') {
			return ['ok' => false, 'reason' => 'invalid', 'id' => ''];
		}

		if ($this->store->row(configKey: self::CASE_TYPES, id: $caseTypeId) === null) {
			return ['ok' => false, 'reason' => 'not_found', 'id' => ''];
		}

		$payload = $this->stepPayload(name: $name, step: $step);

		$saved = $this->store->save(configKey: self::STEPS, payload: $payload);
		$stepId = '';
		if ($saved !== null) {
			$stepId = $this->store->idOf(row: $saved);
		}

		if ($stepId === '' || $this->attach(caseTypeId: $caseTypeId, stepId: $stepId) === false) {
			return ['ok' => false, 'reason' => 'unavailable', 'id' => $stepId];
		}

		$this->logger->info('Dossiq starter: a step was saved as reusable', ['caseType' => $caseTypeId, 'step' => $stepId]);

		return ['ok' => true, 'reason' => '', 'id' => $stepId];
	}//end saveAsReusable()

	/**
	 * The stored fields of a step: its name, and the optional fields it was given.
	 *
	 * @param string               $name The step's trimmed name.
	 * @param array<string, mixed> $step The step as it was sent.
	 *
	 * @return array<string, mixed> The payload to store.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	private function stepPayload(string $name, array $step): array {
		$payload = ['name' => $name];
		$description = trim((string) ($step['description'] ?? ''));
		if ($description !== '') {
			$payload['description'] = $description;
		}

		$leadTime = ($step['leadTimeDays'] ?? null);
		if (is_numeric($leadTime) === true && (int) $leadTime > 0) {
			$payload['leadTimeDays'] = (int) $leadTime;
		}

		$role = trim((string) ($step['assigneeRole'] ?? ''));
		if ($role !== '') {
			$payload['assigneeRole'] = $role;
		}

		return $payload;
	}//end stepPayload()

	/**
	 * Remove a reusable step, unless a case type still uses it.
	 *
	 * @param string $stepId The step's id.
	 *
	 * @return array{ok: bool, reason: string, usedBy: string} What happened, and
	 *         which case type stopped it when it did not.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	#[Override]
	public function delete(string $stepId): array {
		$users = $this->usedBy(stepId: $stepId);
		if ($users === null) {
			return ['ok' => false, 'reason' => 'unavailable', 'usedBy' => ''];
		}

		if ($users !== []) {
			return ['ok' => false, 'reason' => 'in_use', 'usedBy' => $users[0]['title']];
		}

		if ($this->store->delete(configKey: self::STEPS, id: $stepId) === false) {
			return ['ok' => false, 'reason' => 'not_found', 'usedBy' => ''];
		}

		$this->logger->info('Dossiq starter: a reusable step was deleted', ['step' => $stepId]);

		return ['ok' => true, 'reason' => '', 'usedBy' => ''];
	}//end delete()
}//end class
