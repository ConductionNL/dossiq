<?php

/**
 * Dossiq bulk action: suspend, resume or extend the term of many cases.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BulkAction
 * @package  OCA\Dossiq\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\BulkAction;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseLifecycleServiceInterface;
use OCA\OpenRegister\BulkAction\StepBulkActionInterface;
use OCA\OpenRegister\BulkAction\BulkActionResult;
use OCA\OpenRegister\BulkAction\BulkStep;
use OCP\IL10N;
use Throwable;

/**
 * One statutory lifecycle gesture, over every case the job selected.
 *
 * Suspending, resuming and extending are acts under the Awb (4:5 and 4:14)
 * that somebody has to account for later, and doing four hundred at once is
 * exactly when the reason goes unwritten. So the action requires a
 * justification, which OpenRegister stores on the job.
 *
 * ⚠️ The same text also travels in `parameters.reason`, because `apply()` is
 * handed the parameters and not the job: the per-case write needs the reason
 * and has no other way to reach it. The job's justification is the record; the
 * parameter is what the write reads.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class LifecycleCasesAction implements StepBulkActionInterface {

	use ReadsCaseObject;

	/**
	 * The action id every caller names.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public const ID = 'dossiq:lifecycle-cases';

	/**
	 * The gestures this action offers, and the `state()` flag that says whether
	 * a given case allows each one.
	 *
	 * A transition is deliberately absent: it goes through the status engine,
	 * which is the only write path for `case.status`.
	 *
	 * @var array<string, string>
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private const GESTURES = [
		'suspend' => 'canSuspend',
		'resume' => 'canResume',
		'extend' => 'canExtend',
	];

	/**
	 * Constructor.
	 *
	 * @param CaseLifecycleServiceInterface $lifecycle The suspend/resume/extend gestures.
	 * @param IL10N                $l10n      Localisation, for the label an operator reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function __construct(
		private readonly CaseLifecycleServiceInterface $lifecycle,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The action id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * The label.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function getLabel(): string {
		return $this->l10n->t('Suspend, resume or extend the term');
	}//end getLabel()

	/**
	 * What the action does.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function getDescription(): string {
		return $this->l10n->t('Applies one statutory lifecycle gesture to every selected case, with the reason recorded on each.');
	}//end getDescription()

	/**
	 * A statutory act somebody accounts for later needs a written reason.
	 *
	 * @return bool True.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requiresJustification(): bool {
		return true;
	}//end requiresJustification()

	/**
	 * A gesture is refused per case by that case's own state, so no guard runs
	 * over the selection as a whole.
	 *
	 * @return array<int, string> No guards.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function getGuards(): array {
		return [];
	}//end getGuards()

	/**
	 * A known gesture and a non-empty reason are required.
	 *
	 * @param array<string, mixed> $parameters The job parameters.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the gesture is unknown or the reason is empty.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function validateParameters(array $parameters): void {
		$gesture = trim((string)($parameters['gesture'] ?? ''));
		if (array_key_exists($gesture, self::GESTURES) === false) {
			throw new InvalidArgumentException('gesture must be one of suspend, resume, extend');
		}

		if (trim((string)($parameters['reason'] ?? '')) === '') {
			throw new InvalidArgumentException('reason is required');
		}
	}//end validateParameters()

	/**
	 * Apply the gesture to one case, or say whether it would apply.
	 *
	 * @param BulkStep $step The member object, the parameters, whether to commit and who started the job.
	 *
	 * @return BulkActionResult What happened, or what would.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function apply(BulkStep $step): BulkActionResult {
		$object = $step->object;
		$parameters = $step->parameters;
		$commit = $step->commit;
		$caseId = $this->caseId(object: $object);
		if ($caseId === '') {
			return $this->outcome()->skipped(reason: 'no_case_id');
		}

		$gesture = trim((string)($parameters['gesture'] ?? ''));

		try {
			$state = $this->lifecycle->state(caseId: $caseId);
		} catch (Throwable $e) {
			return $this->outcome()->failed(message: $e->getMessage());
		}

		if (($state[self::GESTURES[$gesture] ?? ''] ?? false) !== true) {
			return $this->outcome()->skipped(reason: $this->refusalCode(gesture: $gesture, state: $state));
		}

		if ($commit === false) {
			return $this->outcome()->applied();
		}

		return $this->write(caseId: $caseId, gesture: $gesture, parameters: $parameters);
	}//end apply()

	/**
	 * Perform the gesture the job asked for.
	 *
	 * @param string               $caseId     The case uuid.
	 * @param string               $gesture    One of suspend, resume, extend.
	 * @param array<string, mixed> $parameters The job parameters.
	 *
	 * @return BulkActionResult What happened.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function write(string $caseId, string $gesture, array $parameters): BulkActionResult {
		$reason = trim((string)($parameters['reason'] ?? ''));

		try {
			match ($gesture) {
				'suspend' => $this->lifecycle->suspend(
					caseId: $caseId,
					reason: $reason,
					days: (int)($parameters['days'] ?? 0),
				),
				'resume' => $this->lifecycle->resume(caseId: $caseId, reason: $reason),
				default => $this->lifecycle->extend(
					caseId: $caseId,
					reason: $reason,
					newEndDate: (string)($parameters['newEndDate'] ?? ''),
				),
			};

			return $this->outcome()->applied();
		} catch (Throwable $e) {
			return $this->outcome()->failed(message: $e->getMessage());
		}//end try
	}//end write()

	/**
	 * Say why a case will not take the gesture, in the same codes the single
	 * case page uses.
	 *
	 * @param string               $gesture The gesture asked for.
	 * @param array<string, mixed> $state   The case's lifecycle state.
	 *
	 * @return string The refusal code.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function refusalCode(string $gesture, array $state): string {
		if (self::isClosedFor(gesture: $gesture, state: $state) === true) {
			return 'case_closed';
		}

		if (self::isSuspendedFor(gesture: $gesture, state: $state) === true) {
			return 'already_suspended';
		}

		if (self::extensionsUsedUp(gesture: $gesture, state: $state) === true) {
			return 'extension_limit_reached';
		}

		return match ($gesture) {
			'suspend' => 'suspension_not_allowed',
			'resume' => 'not_suspended',
			default => 'extension_not_allowed',
		};
	}//end refusalCode()

	/**
	 * Whether the case is in a final status and the gesture is not a resume.
	 *
	 * @param string               $gesture The gesture asked for.
	 * @param array<string, mixed> $state   The case's lifecycle state.
	 *
	 * @return bool
	 */
	private static function isClosedFor(string $gesture, array $state): bool {
		return ($state['isFinalStatus'] ?? false) === true && $gesture !== 'resume';
	}//end isClosedFor()

	/**
	 * Whether the gesture is a suspend and the case is already suspended.
	 *
	 * @param string               $gesture The gesture asked for.
	 * @param array<string, mixed> $state   The case's lifecycle state.
	 *
	 * @return bool
	 */
	private static function isSuspendedFor(string $gesture, array $state): bool {
		return $gesture === 'suspend' && ($state['suspended'] ?? false) === true;
	}//end isSuspendedFor()

	/**
	 * Whether the case type allows an extension and this case used all of them.
	 *
	 * That is its own refusal, not "this case type allows none".
	 *
	 * @param string               $gesture The gesture asked for.
	 * @param array<string, mixed> $state   The case's lifecycle state.
	 *
	 * @return bool
	 */
	private static function extensionsUsedUp(string $gesture, array $state): bool {
		return $gesture === 'extend'
			&& is_int($state['maxExtensions'] ?? null) === true
			&& (int)($state['extensionCount'] ?? 0) >= $state['maxExtensions'];
	}//end extensionsUsedUp()
}//end class
