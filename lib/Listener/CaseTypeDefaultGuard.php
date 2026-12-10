<?php

/**
 * Refuses a draft case type as the default (CT-13b).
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
 * @spec openspec/specs/case-types/spec.md#scenario-ct-13b-only-published-case-types-can-be-default
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;

/**
 * A case type marked `isDefault` must be published: New case pre-selects the
 * default, and a draft is not offered there. The save that would make a draft
 * the default, or a default a draft, is refused naming the rule.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-types/spec.md#scenario-ct-13b-only-published-case-types-can-be-default
 */
class CaseTypeDefaultGuard implements IEventListener {

	/**
	 * The refusal code.
	 */
	public const NOT_PUBLISHED = 'caseType.defaultNotPublished';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Settings (the case type schema).
	 * @param IL10N                    $l10n            Translations.
	 * @param LoggerInterface          $logger          Logger.
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Inspect a case type create or update.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->inspect(...));
	}//end handle()

	/**
	 * Refuse the save when it leaves a draft case type marked as the default.
	 *
	 * @param Event        $event  The pre-persist event.
	 * @param ObjectEntity $entity The case type being saved.
	 *
	 * @return void
	 */
	private function inspect(Event $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'default case type');
		if ($payload === null || self::truthy(value: ($payload['isDefault'] ?? false)) === false) {
			return;
		}

		$schema = (string)$this->settingsService->getConfigValue('case_type_schema');
		if ((new SchemaMembership())->belongsTo(object: $payload, expected: $schema) === false) {
			return;
		}

		$refusal = $this->refusal(caseType: $payload);
		if ($refusal !== null && method_exists($event, 'setErrors') === true) {
			$event->setErrors($refusal);
			$event->stopPropagation();
		}
	}//end inspect()

	/**
	 * The refusal for a case type marked as the default, or null when it may be.
	 *
	 * `isDraft` defaults to true in the schema, so a case type that does not
	 * say counts as a draft.
	 *
	 * @param array<string, mixed> $caseType The case type payload.
	 *
	 * @return array{message: string, codes: string[]}|null
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	public function refusal(array $caseType): ?array {
		if (self::truthy(value: ($caseType['isDefault'] ?? false)) === false) {
			return null;
		}

		if (self::truthy(value: ($caseType['isDraft'] ?? true)) === false) {
			return null;
		}

		return [
			'message' => $this->l10n->t('Only published case types can be set as default'),
			'codes'   => [self::NOT_PUBLISHED],
		];
	}//end refusal()

	/**
	 * Whether a stored flag reads as true.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-types/spec.md#req-ct-13-default-case-type-selection
	 */
	public static function truthy(mixed $value): bool {
		return in_array($value, [true, 1, '1', 'true'], true);
	}//end truthy()
}//end class
