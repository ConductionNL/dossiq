<?php

/**
 * The processing log records the special categories a case processes.
 *
 * A case's `gdprClassification` names the special categories of personal data
 * (GDPR articles 9 and 10) it processes. When a case is created with them, or
 * a save changes them, one processing-log row says which categories, on which
 * case, by whom. A save that leaves them as they were writes nothing, so a
 * rematerialisation or a status move does not repeat the row.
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuditTrailServiceInterface;
use OCA\Dossiq\Listener\Support\NamesTheActor;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\Dossiq\Service\Intake\SpecialCategoryClassification;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Writes the processing-log row for a case's special categories.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
class SpecialCategoryProcessingLogListener implements IEventListener {
	use NamesTheActor;

	use SavedObjectPayload;

	/**
	 * The schema slug of a case.
	 */
	public const CASE_SCHEMA = 'case';

	/**
	 * The processing-log action of the row.
	 */
	public const ACTION = 'case_special_categories_recorded';

	/**
	 * Constructor.
	 *
	 * @param TenantAuditTrailServiceInterface  $auditTrail   The processing log.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells a case from other objects.
	 * @param IUserSession                      $userSession  Who made the save.
	 * @param LoggerInterface                   $logger       For a row that could not be written.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TenantAuditTrailServiceInterface $auditTrail,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the row when a case gains or changes its special categories.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$after = $this->savedCase(event: $event);
		if ($after === null) {
			return;
		}

		$categories = self::categories(value: ($after[SpecialCategoryClassification::FIELD] ?? null));
		$previous = $this->previousCategories(event: $event);
		if ($categories === $previous) {
			return;
		}

		$this->logChange(caseId: trim((string) ($after['id'] ?? '')), bio: ['categories' => $categories, 'previous' => $previous]);
	}//end handle()

	/**
	 * The saved case of a create or update, or null for any other event or object.
	 *
	 * @param Event $event The object event.
	 *
	 * @return array<string, mixed>|null The case as saved.
	 */
	private function savedCase(Event $event): array|null {
		if (($event instanceof ObjectCreatedEvent || $event instanceof ObjectUpdatedEvent) === false) {
			return null;
		}

		$after = $this->savedObject(event: $event);
		if ($after === null || $this->slugResolver->resolveFromPayload(payload: $after) !== self::CASE_SCHEMA) {
			return null;
		}

		return $after;
	}//end savedCase()

	/**
	 * The categories the case had before an update; none before a create.
	 *
	 * @param Event $event The object event.
	 *
	 * @return array<int, string> The previous categories.
	 */
	private function previousCategories(Event $event): array {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return [];
		}

		$before = $this->previousObject(event: $event);
		return self::categories(value: (($before ?? [])[SpecialCategoryClassification::FIELD] ?? null));
	}//end previousCategories()

	/**
	 * Write the change of a case's special categories to the processing log; a failure is logged, not thrown.
	 *
	 * @param string                                                         $caseId The case.
	 * @param array{categories: array<int, string>, previous: array<int, string>} $bio    The categories now and before.
	 *
	 * @return void
	 */
	private function logChange(string $caseId, array $bio): void {
		try {
			$this->auditTrail->emit(
				[
					'action' => self::ACTION,
					'actor' => $this->actor(),
					'resource' => 'case:'.$caseId,
					'bio' => ['caseId' => $caseId, 'categories' => $bio['categories'], 'previous' => $bio['previous']],
				]
			);
		} catch (Throwable $e) {
			$message = 'Dossiq: the special categories of a case could not be written to the processing log';
			$this->logger->warning($message, ['caseId' => $caseId, 'exception' => $e->getMessage()]);
		}
	}//end logChange()

	/**
	 * The categories of a value, trimmed and sorted, so a reordering is no change.
	 *
	 * @param mixed $value A list of categories, one category, or nothing.
	 *
	 * @return list<string>
	 */
	private static function categories(mixed $value): array {
		if (is_string($value) === true) {
			$value = [$value];
		}

		if (is_array($value) === false) {
			return [];
		}

		$categories = [];
		foreach ($value as $category) {
			if (is_string($category) === true && trim($category) !== '') {
				$categories[] = trim($category);
			}
		}

		$categories = array_values(array_unique($categories));
		sort($categories);

		return $categories;
	}//end categories()
}//end class
