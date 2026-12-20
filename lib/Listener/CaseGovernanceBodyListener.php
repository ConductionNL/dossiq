<?php

/**
 * Dossiq case governance body listener.
 *
 * Puts the case type's governance body on every save of a case. A decision a
 * flow raises about the case in decidiq (`decidiq.request-decision`) is
 * decided under the body the step names, else under the body the case
 * carries; with neither it stays in decidiq's fail-closed restricted domain
 * and nobody can decide it. The shipped flows are generic, so they name no
 * body: the case type does (decision 30 Nov 2026, option a), and this stamp
 * is how decidiq reads it off the case.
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
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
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
 * Stamps a case with its case type's governance body.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
 */
class CaseGovernanceBodyListener implements IEventListener {

	/**
	 * The field stamped on the case, and read from the case type.
	 */
	public const FIELD = 'governanceBody';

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
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Write the case type's body into the save when it differs from what the case carries.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$case = $this->caseOf(event: $event, entity: $entity);
		if ($case === null) {
			return;
		}

		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		$body       = $this->bodyOf(caseTypeId: $caseTypeId);
		if ($body === null || (string)($case[self::FIELD] ?? '') === $body) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::FIELD => $this->storedBody(body: $body)]));
	}//end stamp()

	/**
	 * The case as it will be saved, or null when the object is no case.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return array<string, mixed>|null The stored fields with the modified ones on top, or null.
	 */
	private function caseOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): ?array {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'governance body stamp');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return null;
		}

		return array_merge($payload, $event->getModifiedData());
	}//end caseOf()

	/**
	 * The governance body the case type declares, trimmed; null without a case type or when it cannot be read.
	 *
	 * @param string $caseTypeId The case type id, or ''.
	 *
	 * @return string|null The body ('' for none), or null when there is nothing to stamp.
	 */
	private function bodyOf(string $caseTypeId): ?string {
		if ($caseTypeId === '') {
			return null;
		}

		try {
			$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			// The save goes on with the body it carried; the next save puts it right.
			$this->logger->warning(
				'Dossiq: the case type of a case could not be read, so its governance body was left as it was',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		return trim((string)($caseType[self::FIELD] ?? ''));
	}//end bodyOf()

	/**
	 * The stored value of a body: an empty body is stored as null, never as '', so the field reads "none".
	 *
	 * @param string $body The body.
	 *
	 * @return string|null
	 */
	private function storedBody(string $body): ?string {
		if ($body === '') {
			return null;
		}

		return $body;
	}//end storedBody()
}//end class
