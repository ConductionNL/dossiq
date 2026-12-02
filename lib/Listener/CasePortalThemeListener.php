<?php

/**
 * Dossiq case portal theme listener.
 *
 * Puts the case type's portal theme on every save of a case, so the portal's
 * theme page can read the case by one field on the case row. The theme is the
 * case type's `portalTheme`, else the theme of the permit the type issues.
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
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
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
 * Stamps a case with its case type's portal theme.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
 */
class CasePortalThemeListener implements IEventListener {

	/**
	 * The field stamped on the case, and read from the case type.
	 */
	public const FIELD = 'portalTheme';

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
	 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Write the case type's theme into the save when it differs from what the case carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'portal theme stamp');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return;
		}

		$modified = $event->getModifiedData();
		$case = array_merge($payload, $modified);
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeId === '') {
			return;
		}

		try {
			$theme = self::themeOf(caseType: $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId));
		} catch (Throwable $e) {
			// The save goes on with the theme it carried; the next save puts it right.
			$this->logger->warning(
				'Dossiq: the case type of a case could not be read, so its portal theme was left as it was',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return;
		}

		if ((string)($case[self::FIELD] ?? '') === (string)($theme ?? '')) {
			return;
		}

		$event->setModifiedData(array_merge($modified, [self::FIELD => $theme]));
	}//end stamp()

	/**
	 * A case type's portal theme: its `portalTheme`, else the theme of the permit it issues, or null.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
	 */
	public static function themeOf(array $caseType): ?string {
		$permit = ($caseType['issuesPermit'] ?? null);
		$candidates = [($caseType[self::FIELD] ?? null)];
		if (is_array($permit) === true) {
			$candidates[] = ($permit['theme'] ?? null);
		}

		foreach ($candidates as $theme) {
			if (is_string($theme) === true && trim($theme) !== '') {
				return trim($theme);
			}
		}

		return null;
	}//end themeOf()
}//end class
