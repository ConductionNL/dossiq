<?php

/**
 * Dossiq delete guard for the parts of a case type that cases use.
 *
 * A status type, result type or role type is not deleted while cases point
 * at it: a case at the status, a case with the result, or a role on a case
 * of the role type. Otherwise those cases would keep an id that no longer
 * exists. The guard subscribes to OpenRegister's pre-persist, stoppable
 * `ObjectDeletingEvent` (and the move away), so it holds for the row menu
 * and the generic object API alike. It returns for every other schema.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Refuses the delete of a status type, result type or role type in use.
 *
 * Ruben's decision of 8 Dec 2026 on dossiq#6410: refuse deleting a
 * status/result/role type that cases use (REQ-CT-04 CT-04e, REQ-CT-07 CT-07d).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypePartDeleteGuard implements IEventListener {

	use SearchesObjects;

	/**
	 * How many using objects are counted at most; the refusal says "at least" beyond it.
	 *
	 * @var int
	 */
	public const COUNT_CAP = 500;

	/**
	 * Per guarded part: its schema slug, the config key of its schema, the
	 * config key of the schema that points at it, and the field that does.
	 *
	 * 🔴 A RESULT TYPE IS USED THROUGH A RESULT, NOT THROUGH THE CASE. Closing
	 * a case writes a `result` object (CaseResultWriter) whose `resultType`
	 * names the type, and `case.result` holds that object's id. Counting cases
	 * whose `result` equals the result type's id found none for any case
	 * closed through dossiq, so a type five closed cases carried was deleted
	 * (found by the CT-07d browser test, 10 Dec 2026). Every result belongs to
	 * one case, so counting results counts the cases.
	 *
	 * @var array<string, array{slug: string, own: string, user: string, field: string}>
	 */
	private const PARTS = [
		'status' => ['slug' => 'statusType', 'own' => 'status_type_schema', 'user' => 'case_schema', 'field' => 'status'],
		'result' => ['slug' => 'resultType', 'own' => 'result_type_schema', 'user' => 'result_schema', 'field' => 'resultType'],
		'role'   => ['slug' => 'roleType', 'own' => 'role_type_schema', 'user' => 'role_schema', 'field' => 'roleType'],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Config values and OpenRegister's ObjectService.
	 * @param LoggerInterface          $logger          Notes each refusal.
	 * @param IL10N                    $l10n            Words the refusal.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Refuse the delete (or move) of a part of a case type that is in use.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$part = $this->guardedPart(event: $event);
		if ($part === null || $event instanceof ObjectDeletingEvent === false) {
			return;
		}

		$entity = $event->getObject();
		$payload = (array)($entity->getObject() ?? []);
		$uuid = (string)$entity->getUuid();
		// A status name is translatable: stored as a language map, it read as
		// 'Array' in the refusal. The reader's language first, then any text.
		$name = (new LanguageMapText())->textOf(
			value: ($payload['name'] ?? ($payload['omschrijving'] ?? null)),
			language: $this->l10n->getLanguageCode()
		);
		if ($name === '') {
			$name = $uuid;
		}
		$refusal = $this->refusal(part: $part, uuid: $uuid, name: $name);
		if ($refusal === null) {
			return;
		}

		$event->setErrors($refusal);
		$event->stopPropagation();
		$this->logger->info('Dossiq: refused the delete of a case type part in use', ['part' => $part, 'id' => $uuid, 'error' => $refusal['error']]);
	}//end handle()

	/**
	 * Why this part may not be deleted, or null when it may.
	 *
	 * @param string $part The part key (status, result or role).
	 * @param string $uuid The part's id.
	 * @param string $name The part's name, for the message.
	 *
	 * @return array{error: string, message: string, count?: int}|null The refusal.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function refusal(string $part, string $uuid, string $name): ?array {
		$count = $this->countUsers(part: $part, uuid: $uuid);
		if ($count === 0) {
			return null;
		}

		if ($count < 0) {
			return [
				'error'   => $part.'-type-unchecked',
				'message' => $this->l10n->t('This cannot be deleted now, because the cases that use it could not be checked. Try again later.'),
			];
		}

		return [
			'error'   => $part.'-type-in-use',
			'message' => $this->inUseMessage(part: $part, name: $name, count: $count),
			'count'   => $count,
		];
	}//end refusal()

	/**
	 * The spec's refusal text for a part in use.
	 *
	 * @param string $part  The part key.
	 * @param string $name  The part's name.
	 * @param int    $count How many cases (or roles) use it.
	 *
	 * @return string The message.
	 */
	private function inUseMessage(string $part, string $name, int $count): string {
		if ($part === 'status') {
			return $this->l10n->n(
				'Cannot delete status type \'%1$s\': %2$s case is currently at this status',
				'Cannot delete status type \'%1$s\': %2$s cases are currently at this status',
				$count,
				[$name, $this->countText(count: $count)]
			);
		}

		if ($part === 'result') {
			return $this->l10n->n(
				'Cannot delete result type \'%1$s\': referenced by %2$s case',
				'Cannot delete result type \'%1$s\': referenced by %2$s cases',
				$count,
				[$name, $this->countText(count: $count)]
			);
		}

		return $this->l10n->n(
			'Cannot delete role type \'%1$s\': it is assigned to %2$s person on cases',
			'Cannot delete role type \'%1$s\': it is assigned to %2$s people on cases',
			$count,
			[$name, $this->countText(count: $count)]
		);
	}//end inUseMessage()

	/**
	 * The count as shown, with a plus once the cap is reached.
	 *
	 * @param int $count The counted users.
	 *
	 * @return string The count text.
	 */
	private function countText(int $count): string {
		if ($count >= self::COUNT_CAP) {
			return self::COUNT_CAP.'+';
		}

		return (string)$count;
	}//end countText()

	/**
	 * How many objects point at the part, capped, or -1 when it could not be read.
	 *
	 * @param string $part The part key.
	 * @param string $uuid The part's id.
	 *
	 * @return int The count, or -1.
	 */
	private function countUsers(string $part, string $uuid): int {
		$rows = $this->userRows(part: $part, uuid: $uuid);
		if ($rows === null) {
			return -1;
		}

		$field = self::PARTS[$part]['field'];
		$using = array_filter($rows, static fn (array $row): bool => self::pointsAt(value: (string)($row[$field] ?? ''), uuid: $uuid));
		return min(self::COUNT_CAP, count($using));
	}//end countUsers()

	/**
	 * The objects whose field names the part, capped, or null when they could not be read.
	 *
	 * @param string $part The part key.
	 * @param string $uuid The part's id.
	 *
	 * @return array<int, array<string, mixed>>|null The rows.
	 */
	private function userRows(string $part, string $uuid): array|null {
		$target = $this->userTarget(part: $part);
		if ($uuid === '' || $target === null) {
			return null;
		}

		[$objectService, $register, $userSchema] = $target;
		$filters = [self::PARTS[$part]['field'] => $uuid, '_limit' => self::COUNT_CAP];
		try {
			return $this->searchObjectsAsArraysUnscoped(objectService: $objectService, register: $register, schema: $userSchema, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: could not read what uses a case type part', ['part' => $part, 'id' => $uuid, 'error' => $e->getMessage()]);
			return null;
		}
	}//end userRows()

	/**
	 * OpenRegister's object service, the register and the schema of the objects that use the part, or null.
	 *
	 * @param string $part The part key.
	 *
	 * @return array{0: object, 1: string, 2: string}|null Where the users live.
	 */
	private function userTarget(string $part): array|null {
		$userSchema = $this->settingsService->getConfigValue(self::PARTS[$part]['user']);
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($userSchema === '' || $register === '' || $objectService === null) {
			return null;
		}

		return [$objectService, $register, $userSchema];
	}//end userTarget()

	/**
	 * Whether a reference names the part: its bare id or a URL ending in it.
	 *
	 * @param string $value The reference.
	 * @param string $uuid  The part's id.
	 *
	 * @return bool
	 */
	private static function pointsAt(string $value, string $uuid): bool {
		return $value === $uuid || str_ends_with($value, '/'.$uuid) === true;
	}//end pointsAt()

	/**
	 * Which part a delete or move is of, or null for any other event or schema.
	 *
	 * @param Event $event The event.
	 *
	 * @return string|null The part key.
	 */
	private function guardedPart(Event $event): ?string {
		if ($event instanceof ObjectDeletingEvent === true) {
			return $this->partOf(schema: (string)$event->getObject()->getSchema());
		}

		return null;
	}//end guardedPart()

	/**
	 * Which part a schema reference names, or null for any other schema.
	 *
	 * @param string $schema The entity's schema id or slug.
	 *
	 * @return string|null The part key.
	 */
	private function partOf(string $schema): ?string {
		if ($schema === '') {
			return null;
		}

		foreach (self::PARTS as $part => $spec) {
			if ($this->namesPart(schema: $schema, spec: $spec) === true) {
				return $part;
			}
		}

		return null;
	}//end partOf()

	/**
	 * Whether a schema reference is this part's slug or the one configured for it, alone or after a slash.
	 *
	 * @param string               $schema The entity's schema id or slug.
	 * @param array<string, string> $spec   The part's entry of PARTS; its slug and own-schema setting are read.
	 *
	 * @return bool
	 */
	private function namesPart(string $schema, array $spec): bool {
		foreach ([$spec['slug'], $this->settingsService->getConfigValue($spec['own'])] as $name) {
			if ($name !== '' && ($schema === $name || str_ends_with($schema, '/'.$name) === true)) {
				return true;
			}
		}

		return false;
	}//end namesPart()
}//end class
