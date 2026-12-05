<?php

/**
 * OpenRegister ObjectTaskRecord (test stub, mirrors openregister main lib/Contract/ObjectTaskRecord.php)
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

use DateTimeImmutable;

/**
 * One task on an object, as a consuming app reads it.
 */
class ObjectTaskRecord {

	/**
	 * Constructor.
	 *
	 * @param string                 $uuid           The task uuid.
	 * @param string                 $title          The task title.
	 * @param string|null            $workflowStepId The step of the app's chain this task stands for.
	 * @param string                 $state          The lifecycle state.
	 * @param boolean                $isTerminal     Whether the task is finished.
	 * @param string|null            $outcome        The completion outcome, once finished.
	 * @param string|null            $assignee       Who holds the task now.
	 * @param string|null            $decidedBy      Who finished it.
	 * @param string|null            $onBehalfOf     The original performer of a delegated task.
	 * @param string|null            $mandate        The authority a delegation relied on.
	 * @param DateTimeImmutable|null $decidedAt      When it was finished.
	 * @param DateTimeImmutable|null $createdAt      When it was created.
	 * @param string|null            $kind           The kind of work.
	 * @param DateTimeImmutable|null $dueAt          When it is due.
	 * @param array<string,mixed>    $metadata       What the creator stored on the task (openregister#12459).
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $title,
		public readonly ?string $workflowStepId,
		public readonly string $state,
		public readonly bool $isTerminal,
		public readonly ?string $outcome=null,
		public readonly ?string $assignee=null,
		public readonly ?string $decidedBy=null,
		public readonly ?string $onBehalfOf=null,
		public readonly ?string $mandate=null,
		public readonly ?DateTimeImmutable $decidedAt=null,
		public readonly ?DateTimeImmutable $createdAt=null,
		public readonly ?string $kind=null,
		public readonly ?DateTimeImmutable $dueAt=null,
		public readonly array $metadata=[],
	) {
	}//end __construct()
}//end class
