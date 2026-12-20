<?php

/**
 * Moves a document's file into its case's folder when a join is stored.
 *
 * The ZRC endpoint homes a document when it stores a `zaakinformatieobject`,
 * but a join written straight into OpenRegister (an import, an example set,
 * a migration) passed no such step: the file stayed in the record's own
 * folder, the case's Files tab, which lists the case folder, stayed empty, and
 * the linked rows skipped a record without a `fileId`. This listener homes the
 * file for a join however it was written. A join saved again homes a file that
 * is still in its own folder and does nothing once it is home.
 *
 * IT NEVER THROWS. {@see DocumentJoinHoming::home()} logs a failed move; the
 * join is stored either way.
 *
 * A document whose file arrives after its join (an example set writes the
 * record, its join, and only then the change that names the file) is homed
 * when the record is saved with a new `fileId`: the listener finds the
 * record's earliest join and homes the file into that case. A record whose
 * file is already home, or that has no join, moves nothing.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Homes the file of every stored document join.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/document-projection/spec.md
 */
class DocumentJoinHomingListener implements IEventListener {

	/**
	 * The join schema this listener answers to.
	 *
	 * @var string
	 */
	public const SCHEMA = 'zaakinformatieobject';

	/**
	 * The document schema whose new file this listener also homes.
	 *
	 * @var string
	 */
	public const RECORD_SCHEMA = 'informatieobject';

	/**
	 * Constructor.
	 *
	 * @param DocumentJoinHomingInterface       $homing       Moves the file into the case's folder.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Resolves a schema id to its slug.
	 * @param DocumentRecordStoreInterface      $store        Finds a record's joins.
	 */
	public function __construct(
		private readonly DocumentJoinHomingInterface $homing,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly DocumentRecordStoreInterface $store,
	) {
	}//end __construct()

	/**
	 * Home the file of the join a create or an update stored.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (self::isWritten(event: $event) === false) {
			return;
		}

		$payload = $this->payload(event: $event);
		if ($payload === null) {
			return;
		}

		$this->route(event: $event, payload: $payload);
	}//end handle()

	/**
	 * Whether an event announces an object that was created or updated.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool True for a created or an updated object.
	 */
	private static function isWritten(Event $event): bool {
		return ($event instanceof ObjectCreatedEvent) === true || ($event instanceof ObjectUpdatedEvent) === true;
	}//end isWritten()

	/**
	 * Send a written object to the homing it needs: a new file of a record, or a document join.
	 *
	 * @param Event                $event   The created or updated event.
	 * @param array<string, mixed> $payload The object as written.
	 *
	 * @return void
	 */
	private function route(Event $event, array $payload): void {
		$schema = $this->slugResolver->resolveFromPayload(payload: $payload);
		if ($schema === self::RECORD_SCHEMA && $event instanceof ObjectUpdatedEvent) {
			$this->homeRecordWithNewFile(event: $event, payload: $payload);
			return;
		}

		if ($schema !== self::SCHEMA) {
			return;
		}

		$this->homeJoin(payload: $payload);
	}//end route()

	/**
	 * Home the case and the record a document join names, when it names both.
	 *
	 * @param array<string, mixed> $payload The join as written.
	 *
	 * @return void
	 */
	private function homeJoin(array $payload): void {
		$caseId = trim((string)($payload['case'] ?? ''));
		$recordId = trim((string)($payload['informatieobject'] ?? ''));
		if ($caseId === '' || $recordId === '') {
			return;
		}

		$this->homing->home(caseUrl: $caseId, informatieobjectUrl: $recordId);
	}//end homeJoin()

	/**
	 * Home a record's file when an update gave it a new `fileId`, into the case of its earliest join.
	 *
	 * @param ObjectUpdatedEvent   $event   The update.
	 * @param array<string, mixed> $payload The record as stored now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-document-is-homed-when-it-gains-its-file/specs/document-projection/spec.md
	 */
	private function homeRecordWithNewFile(ObjectUpdatedEvent $event, array $payload): void {
		$fileId = (int)($payload['fileId'] ?? 0);
		$old = (new EventObjectPayload())->fromValue(object: $event->getOldObject());
		if ($fileId <= 0 || ($old !== null && (int)($old['fileId'] ?? 0) === $fileId)) {
			return;
		}

		$recordId = trim((string)($payload['id'] ?? (((array)($payload['@self'] ?? []))['id'] ?? '')));
		if ($recordId === '') {
			return;
		}

		$caseId = $this->earliestCase(joins: $this->store->joinsFor(recordId: $recordId));
		if ($caseId !== '') {
			$this->homing->home(caseUrl: $caseId, informatieobjectUrl: $recordId);
		}
	}//end homeRecordWithNewFile()

	/**
	 * The case of the earliest join, by registration date, or '' when there is none.
	 *
	 * @param array<int, array<string, mixed>> $joins The record's joins.
	 *
	 * @return string The case id or URL.
	 */
	private function earliestCase(array $joins): string {
		usort(
			$joins,
			static fn (array $a, array $b): int => strcmp((string)($a['registrationDate'] ?? ''), (string)($b['registrationDate'] ?? ''))
		);
		foreach ($joins as $join) {
			$caseId = trim((string)($join['case'] ?? ''));
			if ($caseId !== '') {
				return $caseId;
			}
		}

		return '';
	}//end earliestCase()

	/**
	 * The stored object as a plain array.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string, mixed>|null The payload, or null when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function payload(Event $event): ?array {
		$object = null;
		if ($event instanceof ObjectUpdatedEvent) {
			$object = $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent) {
			$object = $event->getObject();
		}

		return (new EventObjectPayload())->fromValue(object: $object);
	}//end payload()
}//end class
