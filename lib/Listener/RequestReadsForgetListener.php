<?php

/**
 * Drops the configuration rows read earlier in the request when an object changes.
 *
 * {@see \OCA\Dossiq\Service\CaseTypeStore} and
 * {@see \OCA\Dossiq\Service\Transitions\StatusTypeLookup} keep what they read
 * for the rest of the request. A create, update or delete of any OpenRegister
 * object in the same request drops it, so a service that saves a case type, a
 * status type or a template and reads it back sees what it saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeStoreInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Forgets the request's configuration reads on any object change.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class RequestReadsForgetListener implements IEventListener {
	/**
	 * The object events, by name: OpenRegister may be absent.
	 */
	public const EVENTS = [
		'OCA\\OpenRegister\\Event\\ObjectCreatedEvent',
		'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent',
		'OCA\\OpenRegister\\Event\\ObjectDeletedEvent',
	];

	/**
	 * Constructor.
	 *
	 * @param CaseTypeStoreInterface     $store       The case type store.
	 * @param StatusTypeLookupInterface $statusTypes The status type reads.
	 * @param TermDefinitions|null     $definitions  The term definitions read in this request.
	 * @param TermDeclarationReader|null $declarations The case type declarations read in this request.
	 */
	public function __construct(
		private readonly CaseTypeStoreInterface $store,
		private readonly StatusTypeLookupInterface $statusTypes,
		private readonly ?TermDefinitions $definitions = null,
		private readonly ?TermDeclarationReader $declarations = null,
	) {
	}//end __construct()

	/**
	 * Forget the kept reads when the event is an object change.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		foreach (self::EVENTS as $name) {
			if (is_a($event, $name) === true) {
				$this->forgetWritten(event: $event);
				return;
			}
		}
	}//end handle()

	/**
	 * Forget the store's reads of the schema(s) the event wrote to, and the status type names.
	 *
	 * A new case does not change its case type, so the case type read just
	 * before the save stays kept for the listeners after it. When the schema
	 * cannot be told, everything is forgotten, as before.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 */
	private function forgetWritten(Event $event): void {
		$schemas = $this->writtenSchemas(event: $event);
		if ($schemas === []) {
			$this->store->forget();
			$this->statusTypes->forget();
			$this->definitions?->forgetSchema(schemaId: '');
			$this->declarations?->forgetSchema(schemaId: '');
			return;
		}

		foreach ($schemas as $schemaId) {
			$this->store->forgetSchema(schemaId: $schemaId);
			$this->statusTypes->forgetSchema(schemaId: $schemaId);
			$this->definitions?->forgetSchema(schemaId: $schemaId);
			$this->declarations?->forgetSchema(schemaId: $schemaId);
		}
	}//end forgetWritten()

	/**
	 * The schema ids of the objects the event carries, or none when one cannot be told.
	 *
	 * @param Event $event The object event.
	 *
	 * @return array<int, string>
	 */
	private function writtenSchemas(Event $event): array {
		$schemas = [];
		foreach (['getObject', 'getNewObject', 'getOldObject'] as $getter) {
			if (method_exists($event, $getter) === false) {
				continue;
			}

			$object = $event->$getter();
			if ($object === null) {
				continue;
			}

			$schema = '';
			if (is_object($object) === true && method_exists($object, 'getSchema') === true) {
				$schema = trim((string) $object->getSchema());
			}

			if ($schema === '') {
				return [];
			}

			$schemas[$schema] = $schema;
		}

		return array_values($schemas);
	}//end writtenSchemas()
}//end class
