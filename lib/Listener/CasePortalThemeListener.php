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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\CaseOnSave;
use OCA\Dossiq\Listener\Support\CaseTypeReadingListener;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Portal\CaseTypeTheme;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use Override;

/**
 * Stamps a case with its case type's portal theme.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class CasePortalThemeListener extends CaseTypeReadingListener {

	/**
	 * The field stamped on the case, and read from the case type.
	 */
	public const FIELD = 'portalTheme';

	/**
	 * Stamp the case a create or an update is about to save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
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
		$case = $this->caseOnSave()->caseOf(event: $event, entity: $entity);
		if ($case === null || trim((string)($case['caseType'] ?? '')) === '') {
			return;
		}

		$this->stampTheme(event: $event, case: $case);
	}//end stamp()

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
			check: 'portal theme stamp'
		);
	}//end caseOnSave()

	/**
	 * Write the case type's theme into the save when it differs from what the case carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-persist event.
	 * @param array<string, mixed>                    $case  The case as it will be saved; its caseType is set.
	 *
	 * @return void
	 */
	private function stampTheme(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $case): void {
		$caseType = $this->caseOnSave()->caseTypeOf(caseTypeId: trim((string)$case['caseType']), field: 'portal theme');
		if ($caseType === null) {
			return;
		}

		$theme = (new CaseTypeTheme())->themeOf(caseType: $caseType);
		if ((string)($case[self::FIELD] ?? '') === (string)($theme ?? '')) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::FIELD => $theme]));
	}//end stampTheme()
}//end class
