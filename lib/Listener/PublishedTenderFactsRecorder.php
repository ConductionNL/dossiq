<?php

/**
 * A confirmed contract notice keeps the tender's facts as they were published
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Publication\MaterialChangeRules;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * When a contract notice or a corrigendum becomes confirmed (published), it
 * keeps the tender's values of the fields the materialChangeRule register
 * names, under `publishedValues` as `{field: {label, value}}`.
 *
 * It decides nothing: the notice's own materialised calculations compare
 * those values with the tender's live ones (REQ-PPP-004), so a later edit of
 * a watched field surfaces as `isMaterialChange`. Values a notice already
 * carries are kept, and a notice the tender cannot be read for is left as it
 * is: the platform's confirmation is never refused over it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */
class PublishedTenderFactsRecorder implements IEventListener {

	/**
	 * The field the published values are written to.
	 */
	public const PUBLISHED_VALUES = 'publishedValues';

	/**
	 * The notice state that means published.
	 */
	public const CONFIRMED = 'confirmed';

	/**
	 * The notices that publish the tender's facts: later changes are measured against them.
	 *
	 * @var list<string>
	 */
	public const PUBLISHING_TYPES = ['aankondiging', 'rectificatie'];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService Schema id bridge.
	 * @param CaseObjectReaderInterface $cases           Reads the tender case.
	 * @param MaterialChangeRules       $rules           The fields that count.
	 * @param LoggerInterface           $logger          Structured logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseObjectReaderInterface $cases,
		private readonly MaterialChangeRules $rules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the published values on a notice that has just become confirmed.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = $this->noticeOf(event: $event);
		if ($entity === null) {
			return;
		}

		try {
			$notice = $entity->jsonSerialize();
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: published tender facts could not read the notice: ' . $e->getMessage());
			return;
		}

		if ($this->publishesNow(notice: $notice, previousState: $this->previousStateOf(event: $event)) === false) {
			return;
		}

		$tenderId = (new ReferenceId())->idOf(value: ($notice['tender'] ?? null));
		$tender   = null;
		if ($tenderId !== '') {
			$tender = $this->cases->fetchCaseById(caseUuid: $tenderId);
		}

		if ($tender === null) {
			$this->logger->warning('Dossiq: a confirmed notice names no readable tender; its published values are not recorded.', ['tender' => $tenderId]);
			return;
		}

		$published = self::snapshot(tender: $tender, fields: $this->rules->activeFields());
		$entity->setObject(array_merge($entity->getObject(), [self::PUBLISHED_VALUES => $published]));
	}//end handle()

	/**
	 * The tender's values of the watched fields, each with the label its rule names it by.
	 *
	 * A field the tender does not answer is kept with a null value, so filling
	 * it in later is a change too.
	 *
	 * @param array<string, mixed>  $tender The tender case.
	 * @param array<string, string> $fields Field name => label.
	 *
	 * @return array<string, array{label: string, value: mixed}>
	 *
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
	 */
	public static function snapshot(array $tender, array $fields): array {
		$values = [];
		foreach ($fields as $field => $label) {
			$values[$field] = ['label' => $label, 'value' => self::valueOf(case: $tender, field: $field)];
		}

		return $values;
	}//end snapshot()

	/**
	 * The notice being saved, or null when the event is no save of a publication notice.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return ObjectEntity|null
	 */
	private function noticeOf(Event $event): ?ObjectEntity {
		$entity = null;
		if ($event instanceof ObjectCreatingEvent) {
			$entity = $event->getObject();
		} else if ($event instanceof ObjectUpdatingEvent) {
			$entity = $event->getNewObject();
		}

		if ($entity === null) {
			return null;
		}

		$expected = $this->settingsService->getConfigValue('publication_notice_schema');
		$self     = ['@self' => ['schema' => (string)$entity->getSchema()]];
		if ((new SchemaMembership())->belongsTo(object: $self, expected: $expected) === false) {
			return null;
		}

		return $entity;
	}//end noticeOf()

	/**
	 * The state the notice had before this save, or null on a create.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return string|null
	 */
	private function previousStateOf(Event $event): ?string {
		if ($event instanceof ObjectUpdatingEvent === false) {
			return null;
		}

		$old = $event->getOldObject();
		if ($old === null) {
			return null;
		}

		return (string)($old->getObject()['state'] ?? '');
	}//end previousStateOf()

	/**
	 * Whether this save confirms a publishing notice that carries no published values yet.
	 *
	 * @param array<string, mixed> $notice        The notice as it is saved.
	 * @param string|null          $previousState Its state before the save, null on a create.
	 *
	 * @return bool
	 */
	private function publishesNow(array $notice, ?string $previousState): bool {
		if ((string)($notice['state'] ?? '') !== self::CONFIRMED || $previousState === self::CONFIRMED) {
			return false;
		}

		if (in_array((string)($notice['noticeType'] ?? ''), self::PUBLISHING_TYPES, true) === false) {
			return false;
		}

		$existing = ($notice[self::PUBLISHED_VALUES] ?? null);
		return is_array($existing) === false || $existing === [];
	}//end publishesNow()

	/**
	 * The field's value on the case, or in its answered properties.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param string               $field The field name.
	 *
	 * @return mixed The value, or null.
	 */
	private static function valueOf(array $case, string $field): mixed {
		$entries = ($case['properties'] ?? null);
		if (is_array($entries) === true) {
			foreach ($entries as $entry) {
				if (is_array($entry) === true && (string)($entry['name'] ?? '') === $field) {
					return ($entry['value'] ?? null);
				}
			}
		}

		return ($case[$field] ?? null);
	}//end valueOf()
}//end class
