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
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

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
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'extension stamp');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return;
		}

		$modified   = $event->getModifiedData();
		$case       = array_merge($payload, $modified);
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeId === '') {
			return;
		}

		try {
			$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			// The save goes on with the rule it carried; the next save puts it right.
			$this->logger->warning(
				'Dossiq: the case type of a case could not be read, so its extension rule was left as it was',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return;
		}

		$stamp = [
			self::ALLOWED => (($caseType[self::ALLOWED] ?? false) === true),
			self::PERIOD  => null,
		];
		$period = trim((string)($caseType[self::PERIOD] ?? ''));
		if ($stamp[self::ALLOWED] === true && $period !== '') {
			$stamp[self::PERIOD] = $period;
		}

		if (($case[self::ALLOWED] ?? null) === $stamp[self::ALLOWED] && ($case[self::PERIOD] ?? null) === $stamp[self::PERIOD]) {
			return;
		}

		$event->setModifiedData(array_merge($modified, $stamp));
	}//end stamp()
}//end class
