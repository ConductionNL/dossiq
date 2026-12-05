<?php

/**
 * Contract of StateMachineService
 *
 * The public surface of StateMachineService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

use RuntimeException;

/**
 * Contract of StateMachineService.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface StateMachineServiceInterface {

	/**
	 * Fields that may NOT be edited once a beschikking is frozen.
	 *
	 * OpenRegister enforces them: the beschikking schema declares them
	 * `readOnly` in every frozen state. This list is the pin that
	 * DecisionLifecycleDeclarationTest holds the declaration to.
	 *
	 * @var array<int, string>
	 */
	public const CONTENT_FIELDS = [
		'rationale',
		'decision',
		'addressee',
		'decisionType',
		'legalRemediesClause',
		'feeAmount',
		'templateId',
		// The number and the backward pointer are what a bezwaar cites: a
		// signed beschikking that could be renumbered, or re-pointed at a
		// different predecessor, is not the one that was served (REQ-BES-012).
		'reference',
		'supersedes',
	];

	/**
	 * Fields written once, after signing, and never again.
	 *
	 * `supersededBy` is the forward pointer a correction writes on the
	 * beschikking it replaces: the ONLY field the freeze lets a successor
	 * write (REQ-BES-012). Empty to a value is allowed at every status; a
	 * value to anything else is refused, so a replaced beschikking can never
	 * be replaced a second time and the chain stays linear.
	 *
	 * @var array<int, string>
	 */
	public const WRITE_ONCE_FIELDS = [
		'supersededBy',
	];

	/**
	 * What a handler is told when a frozen beschikking refuses a write.
	 *
	 * REQ-BES-008 requires the refusal to name the way forward, so a handler
	 * who is told no is also told what to do instead.
	 *
	 * @var string
	 */
	public const IMMUTABLE_MESSAGE = 'This beschikking has been signed and cannot be edited. '
		. 'Issue a wijzigingsbeschikking or an intrekkingsbeschikking instead.';

	/**
	 * Refuse a delete on a beschikking that has been signed.
	 *
	 * A signed beschikking is evidence. Correcting it is a successor
	 * (REQ-BES-012); removing it is never an answer.
	 *
	 * @param array<string, mixed> $stored The beschikking as it is in the store.
	 *
	 * @return void
	 *
	 * @throws RuntimeException 'immutable' when the stored status is frozen.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function assertDeletable(array $stored): void;

	/**
	 * Whether the given status locks the beschikking content.
	 *
	 * @param string $status The current status.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T16
	 */
	public function isImmutable(string $status): bool;
}//end interface
