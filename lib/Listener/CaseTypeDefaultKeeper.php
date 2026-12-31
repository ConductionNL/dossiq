<?php

/**
 * Keeps one default case type and records it for New case (CT-13a/13c).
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
 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * After a case type is saved: marked `isDefault`, it becomes the one default.
 * Its id goes to the app config key `default_case_type`, which the New case
 * forms pre-select through the manifest's `@resolve:default_case_type`
 * sentinel, and every other case type still marked is unmarked (CT-13c).
 * Unmarked while it was the recorded default, the key is cleared.
 *
 * Unmarking another case type saves it again; that save arrives here unmarked
 * and not recorded, so it ends without a write.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
 */
class CaseTypeDefaultKeeper implements IEventListener {

	use SavedObjectPayload;

	/**
	 * The app config key holding the default case type's id.
	 */
	public const CONFIG_KEY = 'default_case_type';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Settings, config and OpenRegister's object service.
	 * @param LoggerInterface          $logger          Logger.
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a saved object.
	 *
	 * @param Event $event An ObjectCreatedEvent or ObjectUpdatedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	#[Override]
	public function handle(Event $event): void {
		$schema = (string)$this->settingsService->getConfigValue('case_type_schema');
		if ($this->savedOutsideSchema(event: $event, configured: $schema) === true) {
			return;
		}

		$after = $this->savedObject(event: $event);
		if ($after === null || $this->inSchema(object: $after, configured: $schema) === false) {
			return;
		}

		$id = self::idOf(object: $after);
		if ($id === '') {
			return;
		}

		if ($this->marked(value: ($after['isDefault'] ?? false)) === false) {
			$this->forget(id: $id);
			return;
		}

		$this->settingsService->setConfigValue(self::CONFIG_KEY, $id);
		$this->unmarkOthers(keep: $id, schema: $schema);
	}//end handle()

	/**
	 * Clear the recorded default when it is this case type.
	 *
	 * @param string $id The case type that is no longer marked.
	 *
	 * @return void
	 */
	private function forget(string $id): void {
		if ($this->settingsService->getConfigValue(self::CONFIG_KEY) === $id) {
			$this->settingsService->setConfigValue(self::CONFIG_KEY, '');
		}
	}//end forget()

	/**
	 * Unmark every other case type still marked as the default.
	 *
	 * @param string $keep   The new default.
	 * @param string $schema The case type schema.
	 *
	 * @return void
	 */
	private function unmarkOthers(string $keep, string $schema): void {
		$objectService = $this->settingsService->getObjectService();
		$register      = (string)$this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '' || $schema === '') {
			return;
		}

		$found = $this->lookUpDefaults(objectService: $objectService, scope: ['register' => $register, 'schema' => $schema]);
		foreach ($this->othersMarked(found: $found, keep: $keep) as $other) {
			$this->unmark(objectService: $objectService, caseType: $other, register: $register, schema: $schema);
		}
	}//end unmarkOthers()

	/**
	 * The case types the register holds that carry the default mark, or none when it cannot be asked.
	 *
	 * @param object                $objectService The object service.
	 * @param array<string, string> $scope         The register and the case type schema.
	 *
	 * @return array<int, mixed> The rows found.
	 */
	private function lookUpDefaults(object $objectService, array $scope): array {
		try {
			$found = $objectService->searchObjects(self::defaultsQuery(scope: $scope), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the previous default case type could not be looked up',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end lookUpDefaults()

	/**
	 * The search for the case types that carry the default mark.
	 *
	 * @param array<string, string> $scope The register and the case type schema.
	 *
	 * @return array<string, mixed> The search.
	 */
	private static function defaultsQuery(array $scope): array {
		return [
			'@self'     => ['register' => $scope['register'], 'schema' => $scope['schema']],
			'isDefault' => true,
			'_limit'    => 50,
		];
	}//end defaultsQuery()

	/**
	 * The found case types, other than the one kept, that still carry the default mark.
	 *
	 * @param array<int, mixed> $found The rows found.
	 * @param string            $keep  The new default.
	 *
	 * @return array<int, array<string, mixed>> The case types to unmark.
	 */
	private function othersMarked(array $found, string $keep): array {
		$others = [];
		foreach ($found as $row) {
			$other = $this->objectArray(entity: $row);
			if ($other === null || self::idOf(object: $other) === $keep
				|| $this->marked(value: ($other['isDefault'] ?? false)) === false
			) {
				continue;
			}

			$others[] = $other;
		}

		return $others;
	}//end othersMarked()

	/**
	 * Save one case type with `isDefault` off.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $caseType      The case type.
	 * @param string               $register      The register.
	 * @param string               $schema        The case type schema.
	 *
	 * @return void
	 */
	private function unmark(object $objectService, array $caseType, string $register, string $schema): void {
		$id = self::idOf(object: $caseType);
		unset($caseType['@self'], $caseType['id']);
		$caseType['isDefault'] = false;

		try {
			$objectService->saveObject(
				object: $caseType,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $id
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the previous default case type kept its mark',
				['caseType' => $id, 'exception' => $e->getMessage()]
			);
		}
	}//end unmark()

	/**
	 * Whether a stored `isDefault` reads as true (as CaseTypeDefaultGuard reads it).
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 */
	private function marked(mixed $value): bool {
		return in_array($value, [true, 1, '1', 'true'], true);
	}//end marked()

	/**
	 * An object's id, from the top level or its `@self`.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string
	 */
	private static function idOf(array $object): string {
		$id = ($object['id'] ?? ($object['@self']['id'] ?? ''));
		if (is_string($id) === false) {
			return '';
		}

		return trim($id);
	}//end idOf()
}//end class
