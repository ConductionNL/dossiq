<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Flow
 * @package   OCA\Dossiq\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCP\IL10N;
use UnexpectedValueException;

/**
 * What an askPerson step must declare before it may run.
 *
 * Moved out of `DossiqAskPersonNode` unchanged (method-decomposition 8gg): the
 * node answers to the flow catalogue and hands the ask to
 * {@see AskPersonExchange}; the refusals an author reads when a step cannot be
 * answered live here. The field-level refusals stay OpenRegister's, through
 * its own `TaskFormReader`.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */
final class AskPersonConfigCheck {

    /**
     * The flat keys `TaskFormReader::fromConfig()` reads off a step.
     *
     * Kept as one list because "does this step declare a form at all" has to
     * be answered the same way twice: once here, to leave a step with no form
     * exactly as it was, and once by the reader, which refuses an orphaned
     * `formFields` that names no `formKind`.
     *
     * @var array<int, string>
     */
    private const FORM_KEYS = [
        'formKind',
        'formSchema',
        'formAction',
        'formFields',
        'formId',
        'formRequireChecklist',
    ];


    /**
     * Constructor.
     *
     * @param IL10N               $l10n  The localisation service.
     * @param TaskFormReader|null $forms The engine's own form reader; null when
     *                                   OpenRegister's task engine is absent.
     *
     * @return void
     *
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function __construct(
        private readonly IL10N $l10n,
        private readonly ?TaskFormReader $forms = null,
    ) {

    }//end __construct()


    /**
     * Refuse a step that asks nothing of nobody, or asks for a field nobody can fill.
     *
     * 🔑 THE FORM KEYS ARE FLAT, AND THAT IS NOT A STYLE CHOICE. A task raised
     * by a STATUS TRANSITION carries a nested `task.form` block, which
     * {@see \OCA\Dossiq\Service\Task\TaskDeclaration} writes verbatim to the
     * engine task's `metadata.form`, and the engine reads through
     * `TaskFormReader::fromRecord()`. A task raised by a FLOW NODE carries no
     * such block: the engine resolves its form from the flow definition
     * instead, through `TaskFormResolver::declarationOf()`, which matches the
     * task's node id in the run's PINNED graph and reads `node['config']`
     * through `TaskFormReader::fromConfig()` — and that method reads six FLAT
     * keys:
     *
     * ```json
     * {
     *   "question": "Hoor de belanghebbende",
     *   "assignee": "…",
     *   "formKind": "fields",
     *   "formSchema": "case",
     *   "formFields": [{"field": "verslag", "required": true}]
     * }
     * ```
     *
     * A nested `form` block written here would be read by nothing:
     * `fromConfig()` would find no `formKind`, return a declaration whose
     * `hasForm()` is false, and the assignee would open a task with no fields
     * and no error anywhere. Measured against openregister `parity/round2`
     * before this was written, because the shape was the one thing that could
     * not be guessed from the transition path.
     *
     * 🔑 NOTHING IS WRITTEN ONTO THE TASK. {@see buildTask} is unchanged. The
     * task already carries `flowRun` and `flowNode`, which
     * {@see \OCA\Dossiq\Service\Task\EngineTaskGateway} maps to `runUuid` and
     * `nodeId`, so the engine resolves the form from the version the run is
     * pinned to. Editing or publishing the flow afterwards therefore changes
     * the form of no open task, and a copy on the task would be exactly the
     * second truth that makes that impossible.
     *
     * The field-level refusals are NOT re-implemented here. `TaskFormReader`
     * owns them and already names the schema, the field and the reason; a
     * dossiq copy would be a second opinion about the same schema, and the two
     * would disagree the first time openregister learned a new reason.
     *
     * @param array $config The step configuration.
     *
     * @return void
     *
     * @throws UnexpectedValueException When the question or the assignee is
     *                                  missing, or the form declaration cannot
     *                                  be rendered by the person it is for.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function check(array $config): void {
        if (trim((string) ($config['question'] ?? '')) === '') {
            throw new UnexpectedValueException(
                $this->l10n->t('Say what is being asked, or nobody can answer it.')
            );
        }

        // An unassigned question is not a question. OpenRegister's resume guard
        // deliberately lets ANYONE answer a step that names no assignee, so an
        // empty assignee here would not merely be untidy — it would open the
        // case's progress to any authenticated user.
        if (trim((string) ($config['assignee'] ?? '')) === '') {
            throw new UnexpectedValueException(
                $this->l10n->t('Say who is being asked. A task nobody is assigned can be completed by anyone.')
            );
        }

        $this->validateForm(config: $config);

    }//end check()


    /**
     * Refuse a form declaration the performer could not fill.
     *
     * A step declaring NO form key is left alone: it behaves exactly as it did
     * before this change, a task with a question, a description, an assignee
     * and a due date, and nothing to fill in.
     *
     * A step that DOES declare one and finds no reader is REFUSED. The
     * alternative is to accept it unchecked, which lands the broken
     * declaration on the performer, who can neither fill the field nor skip
     * it, and who is not the person who can fix it.
     *
     * @param array $config The step configuration.
     *
     * @return void
     *
     * @throws UnexpectedValueException When the declaration cannot be rendered.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function validateForm(array $config): void {
        $declared = false;
        foreach (self::FORM_KEYS as $key) {
            $value = ($config[$key] ?? null);
            if ($value !== null && $value !== '' && $value !== []) {
                $declared = true;
                break;
            }
        }

        if ($declared === false) {
            return;
        }

        if ($this->forms === null) {
            throw new UnexpectedValueException(
                $this->l10n->t(
                    'This step declares a form, and the task engine that has to render it is not available here, '
                    . 'so the declaration cannot be checked. Remove the form keys or install OpenRegister.'
                )
            );
        }

        // Both calls throw naming what is wrong. `fromConfig` refuses the
        // SHAPE — a kind that is neither fields nor external, an external
        // naming no form, a field list beside a lifecycle action, a field key
        // orphaned from any kind — and `validate` refuses the FIELDS, naming
        // the schema, the field and why nobody can write it. Neither message
        // is rewritten here: a refusal the author reads in two different
        // wordings depending on which app refused is a refusal they cannot
        // search for.
        $form = $this->forms->fromConfig(config: $config);
        $this->forms->validate(form: $form);

    }//end validateForm()

}//end class
