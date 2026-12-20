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

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Portal\CaseTypeTheme;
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
 * @spec openspec/specs/portal-contribution/spec.md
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
		$payload = $this->casePayload(entity: $entity);
		if ($payload === null) {
			return;
		}

		$case = array_merge($payload, $event->getModifiedData());
		if (trim((string)($case['caseType'] ?? '')) === '') {
			return;
		}

		$this->stampTheme(event: $event, case: $case);
	}//end stamp()

	/**
	 * The payload of a case save, or null for any other save.
	 *
	 * @param ObjectEntity $entity The object being written.
	 *
	 * @return array<string, mixed>|null The case payload.
	 */
	private function casePayload(ObjectEntity $entity): array|null {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'portal theme stamp');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return null;
		}

		return $payload;
	}//end casePayload()

	/**
	 * Write the case type's theme into the save when it differs from what the case carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-persist event.
	 * @param array<string, mixed>                    $case  The case as it will be saved; its caseType is set.
	 *
	 * @return void
	 */
	private function stampTheme(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $case): void {
		$caseTypeId = trim((string)$case['caseType']);
		try {
			$theme = (new CaseTypeTheme())->themeOf(caseType: $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId));
		} catch (Throwable $e) {
			// The save goes on with the theme it carried; the next save puts it right.
			$message = 'Dossiq: the case type of a case could not be read, so its portal theme was left as it was';
			$this->logger->warning($message, ['caseType' => $caseTypeId, 'exception' => $e->getMessage()]);
			return;
		}

		if ((string)($case[self::FIELD] ?? '') === (string)($theme ?? '')) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::FIELD => $theme]));
	}//end stampTheme()
}//end class
