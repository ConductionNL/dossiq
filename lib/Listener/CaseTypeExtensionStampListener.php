<?php

/**
 * Dossiq case extension stamp listener.
 *
 * Puts its case type's extension rule (`extensionAllowed`, `extensionPeriod`)
 * on every save of a case. The deadline card on the case page reads the case
 * record only, so this stamp is how it knows whether to offer Extend and how
 * many days an extension adds (case-management CM-06e/06f; coordinator
 * decision 10 Dec 2026).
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\CaseOnSave;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Stamps a case with its case type's extension rule.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseTypeExtensionStampListener implements IEventListener {

	/**
	 * The flag stamped on the case, and read from the case type.
	 */
	public const ALLOWED = 'extensionAllowed';

	/**
	 * The period stamped on the case, and read from the case type.
	 */
	public const PERIOD = 'extensionPeriod';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService The case schema.
	 * @param CaseTypeResolverInterface $resolver        The effective case type.
	 * @param LoggerInterface           $logger          Says why a case type could not be read.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the case a create or an update is about to save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Write the case type's extension rule into the save when it differs from what the case carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$case = $this->caseOnSave()->caseOf(event: $event, entity: $entity);
		if ($case === null) {
			return;
		}

		$stamp = $this->stampFor(case: $case);
		if ($stamp === null || self::carries(case: $case, stamp: $stamp) === true) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), $stamp));
	}//end stamp()

	/**
	 * The extension rule of the case's type, or null when the case names no type or it cannot be read.
	 *
	 * @param array<string, mixed> $case The case as it will be saved.
	 *
	 * @return array<string, mixed>|null The rule, as the case's fields.
	 */
	private function stampFor(array $case): array|null {
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeId === '') {
			return null;
		}

		$caseType = $this->caseOnSave()->caseTypeOf(caseTypeId: $caseTypeId, field: 'extension rule');
		if ($caseType === null) {
			return null;
		}

		return self::ruleOf(caseType: $caseType);
	}//end stampFor()

	/**
	 * Reads the case of the save and its case type.
	 *
	 * @return CaseOnSave
	 */
	private function caseOnSave(): CaseOnSave {
		return new CaseOnSave(
			settingsService: $this->settingsService,
			resolver: $this->resolver,
			logger: $this->logger,
			check: 'extension stamp'
		);
	}//end caseOnSave()

	/**
	 * A case type's extension rule, as the case's fields: the period only when extension is allowed.
	 *
	 * @param array<string, mixed> $caseType The effective case type.
	 *
	 * @return array<string, mixed> The rule.
	 */
	private static function ruleOf(array $caseType): array {
		$allowed = (($caseType[self::ALLOWED] ?? false) === true);
		$period  = trim((string)($caseType[self::PERIOD] ?? ''));
		if ($allowed === false || $period === '') {
			$period = null;
		}

		return [self::ALLOWED => $allowed, self::PERIOD => $period];
	}//end ruleOf()

	/**
	 * Whether the case already carries the rule.
	 *
	 * @param array<string, mixed> $case  The case as it will be saved.
	 * @param array<string, mixed> $stamp The rule.
	 *
	 * @return bool True when nothing needs to be written.
	 */
	private static function carries(array $case, array $stamp): bool {
		return ($case[self::ALLOWED] ?? null) === $stamp[self::ALLOWED] && ($case[self::PERIOD] ?? null) === $stamp[self::PERIOD];
	}//end carries()
}//end class
