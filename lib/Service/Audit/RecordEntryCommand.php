<?php

/**
 * Dossiq RecordEntryCommand.
 *
 * One statutory entry an act on a record writes: the record it is
 * about (register, schema, uuid), the event, its payload and its tag.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * The entry RecordEntryTrail writes for one act.
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */
final class RecordEntryCommand {

	/**
	 * Constructor.
	 *
	 * @param string               $register   The register the record lives in.
	 * @param string               $schema     The record's schema.
	 * @param string               $objectUuid The record's uuid.
	 * @param string               $event      Event slug; the action is StatutoryEntryTags::ACTION_PREFIX followed by it.
	 * @param array<string, mixed> $payload    Structured payload.
	 * @param string               $tag        Statutory tag, or '' for an untagged entry.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $objectUuid,
		public readonly string $event,
		public readonly array $payload,
		public readonly string $tag,
	) {
	}//end __construct()

	/**
	 * The entry that records this entry's change did not happen.
	 *
	 * @param string $error Why the change failed.
	 *
	 * @return self
	 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
	 */
	public function notApplied(string $error): self {
		return new self(
			register: $this->register,
			schema: $this->schema,
			objectUuid: $this->objectUuid,
			event: $this->event.'-not-applied',
			payload: $this->payload + ['error' => $error],
			tag: $this->tag,
		);
	}//end notApplied()

	/**
	 * The deletion of the record this entry describes, in its register and schema.
	 *
	 * @return ObjectDeletion
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function recordDeletion(): ObjectDeletion {
		return new ObjectDeletion(
			uuid: $this->objectUuid,
			target: new ObjectFindTarget(register: $this->register, schema: $this->schema)
		);
	}//end recordDeletion()
}//end class
