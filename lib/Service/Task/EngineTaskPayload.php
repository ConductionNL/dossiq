<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The engine create payload for a dossiq task.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Task
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Task;

/**
 * Translates a dossiq task into the create payload of OpenRegister's task engine.
 *
 * Pure: it calls nothing, so the invariant of {@see EngineTaskGateway} holds,
 * which is the only class that talks to the engine's task API.
 *
 * @spec openspec/changes/dossiq-duplication-to-abstractions/tasks.md
 */
class EngineTaskPayload {

    /**
     * The external key an engine task carries for a dossiq register task.
     *
     * Namespaced, because `task_key` is a shared external-reference column
     * and a bare uuid would collide with whatever another app stamps there.
     *
     * 🔴 IT OUTLIVES THE BACKFILL DELIBERATELY, AND THE STRING IS FROZEN. The
     * backfill that wrote these keys is gone with remove-casetask 4.3, but the
     * rows it wrote are still in `oc_openregister_tasks` and still carry
     * `dossiq:caseTask:<register uuid>`. This is the only place that format is
     * written down, and it is what a reconciliation against the surviving
     * register rows would have to match on. Changing the literal orphans every
     * task the migration already moved.
     *
     * @param string $registerTaskId The register task's uuid.
     *
     * @return string The key.
     *
     * @spec openspec/changes/dossiq-duplication-to-abstractions/tasks.md
     */
    public static function sourceKey(string $registerTaskId): string {
        return 'dossiq:caseTask:' . $registerTaskId;
    }//end sourceKey()

    /**
     * Translate a `caseTask` into the engine's create payload.
     *
     * The map is 1:1 for almost everything, which is the finding that made
     * this migration cheap: `state` takes the SAME CMMN vocabulary dossiq uses
     * (available / active / completed / terminated / disabled) and `priority`
     * takes the same four words. Only three properties change shape:
     *
     *   - `case` becomes the object triple. The case IS the object: the engine
     *     stores `object_uuid` and never a typed case reference, because
     *     OpenRegister has no case entity by design.
     *   - `assigneeGroup` is one value; `candidate_groups` is a list.
     *   - `blocksCase` has no column at all. It becomes a typed relation row,
     *     which this method cannot write, so it is deliberately dropped here
     *     and handled by the caller when that step lands.
     *
     * `checklist` widens rather than narrows: dossiq stores a JSON-encoded
     * STRING, the engine stores real JSON, so it is decoded on the way in. A
     * string that does not decode is dropped rather than passed through, since
     * the engine validates the checklist as a typed array and would refuse the
     * whole create over it.
     *
     * @param array<string, mixed> $task   The dossiq task.
     * @param string               $caseId The case this task is on.
     *
     * @return array<string, mixed> The engine payload.
     *
     * @spec openspec/changes/dossiq-duplication-to-abstractions/tasks.md
     */
    public function toEnginePayload(array $task, string $caseId): array {
        $payload = [
            'title'   => (string)($task['title'] ?? ''),
            'appId'   => 'dossiq',
            'state'   => (string)($task['status'] ?? 'available'),
        ];

        // The engine's external-reference field, stamped with the register
        // row this task came from. It is what makes the backfill idempotent
        // and what lets the two stores be reconciled while both exist.
        $sourceId = trim((string)($task['id'] ?? $task['uuid'] ?? ''));
        if ($sourceId !== '') {
            $payload['key'] = self::sourceKey(registerTaskId: $sourceId);
        }

        // The case IS the object. No typed case reference exists engine-side.
        if ($caseId !== '') {
            $payload['objectUuid'] = $caseId;
        }

        foreach (
            [
                'description'    => 'description',
                'assignee'       => 'assignee',
                'dueDate'        => 'dueAt',
                // NOTE: `completedDate` is deliberately absent. TaskBuilder
                // reads no `completedAt`, because the engine sets it through
                // the complete verb rather than accepting it as an assertion.
                // Mapping it would be a silent no-op, which is worse than a
                // stated gap: a backfilled completed task keeps its state but
                // loses the date it was completed on, and reconciliation has
                // to read that from the register row while both stores exist.
                'priority'       => 'priority',
                'workflowStepId' => 'workflowStepId',
                'flowRun'        => 'runUuid',
                'flowNode'       => 'nodeId',
            ] as $from => $to
        ) {
            $value = trim((string)($task[$from] ?? ''));
            if ($value !== '') {
                $payload[$to] = $value;
            }
        }

        // One value into a list.
        $group = trim((string)($task['assigneeGroup'] ?? ''));
        if ($group !== '') {
            $payload['candidateGroups'] = [$group];
        }

        $payload = $this->withDeclaration(payload: $payload, task: $task);

        $checklist = $this->decodeChecklist(value: ($task['checklist'] ?? null));
        if ($checklist !== null) {
            $payload['checklist'] = $checklist;
        }

        return $payload;
    }//end toEnginePayload()

    /**
     * Carry the case type's per-task declaration into the engine payload.
     *
     * The DECLARED candidates are a different thing from the case's team: the
     * team is where work falls back to, the candidates are who the task is
     * offered to before anybody has it. A declared list wins, because an
     * administrator who named a team for this task meant that team and not
     * the case's.
     *
     * `metadata.form` is the engine's own room for a run-less task's form
     * declaration, read by its TaskFormResolver. `metadata.dossiq` is
     * dossiq's, read back when the task completes. Both are passed through
     * whole: translating them here would be a second description of the same
     * declaration, and the two would drift.
     *
     * @param array<string, mixed> $payload The payload so far.
     * @param array<string, mixed> $task    The dossiq task.
     *
     * @return array<string, mixed> The payload, with whatever was declared.
     *
     * @spec openspec/changes/task-as-a-first-class-record/specs/process-step-configuration/spec.md
     */
    private function withDeclaration(array $payload, array $task): array {
        foreach (['candidateGroups', 'candidateUsers'] as $key) {
            $declared = ($task[$key] ?? null);
            if (is_array($declared) === true && $declared !== []) {
                $payload[$key] = array_values($declared);
            }
        }

        $metadata = ($task['metadata'] ?? null);
        if (is_array($metadata) === true && $metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        return $payload;
    }//end withDeclaration()

    /**
     * Decode dossiq's JSON-string checklist into the typed array the engine
     * validates, or null when there is nothing usable.
     *
     * Null rather than an empty array: the engine treats an explicitly empty
     * checklist as a real value, and a task that never had one should not
     * arrive carrying one.
     *
     * @param mixed $value The stored checklist.
     *
     * @return array<int, mixed>|null The decoded checklist, or null.
     *
     * @spec openspec/changes/dossiq-duplication-to-abstractions/tasks.md
     */
    private function decodeChecklist(mixed $value): ?array {
        if (is_array($value) === true) {
            if ($value === []) {
                return null;
            }

            return $value;
        }

        $raw = trim((string)($value ?? ''));
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded) === false || $decoded === []) {
            return null;
        }

        return $decoded;
    }//end decodeChecklist()
}//end class
