<?php

/**
 * Dossiq request case facts listener.
 *
 * A request for completion (`aanvullingsverzoek`) carries three facts of its
 * case on its own row, because the portal reads a row by its own fields and
 * cannot follow `case`: whose portal account may read it (`portalSubject`),
 * the case's title for the task line (`caseTitle`) and the theme page it shows
 * on (`portalTheme`). AanvullingsverzoekService copies them when the handler
 * sends a request; a request written another way (an example set, an import,
 * the API) did not get them, so it reached nobody's portal and no theme page.
 * This listener copies them on the create, from the case, where the writer
 * gave none.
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

use OCA\Dossiq\Kernel\Contracts\AanvullingsverzoekServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies the case's portal account, title and theme onto a new request.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class RequestCaseFactsListener implements IEventListener {
	use SearchesObjects;

	/**
	 * The request field => the case field it is copied from.
	 *
	 * @var array<string, string>
	 */
	public const FACTS = [
		'portalSubject' => 'portalSubject',
		'caseTitle' => 'title',
		'portalTheme' => 'portalTheme',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register and the case schema.
	 * @param ObjectSchemaSlugResolver $slugResolver    Tells a request from other objects.
	 * @param LoggerInterface          $logger          Says why a case could not be read.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ObjectSchemaSlugResolver $slugResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fill the facts of a request a create is about to save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->fill(...));
	}//end handle()

	/**
	 * Write the case's facts the request does not carry into the save.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 */
	private function fill(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$request = $this->requestOf(event: $event, entity: $entity);
		if ($request === null) {
			return;
		}

		$missing = $this->missingFacts(request: $request);
		$caseId  = trim((string)($request['case'] ?? ''));
		if ($missing === [] || $caseId === '') {
			return;
		}

		$facts = $this->factsOfCase(caseId: $caseId, missing: $missing);
		if ($facts !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $facts));
		}
	}//end fill()

	/**
	 * The request as it will be saved, or null when the object is no request.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return array<string, mixed>|null The stored fields with the modified ones on top, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function requestOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): ?array {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'request case facts');
		if ($payload === null
			|| $this->slugResolver->resolveFromPayload(payload: $payload) !== AanvullingsverzoekServiceInterface::SCHEMA
		) {
			return null;
		}

		return array_merge($payload, $event->getModifiedData());
	}//end requestOf()

	/**
	 * The facts the request does not carry yet, each with the case field it is read from.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, string> The missing facts.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function missingFacts(array $request): array {
		return array_filter(
			self::FACTS,
			static fn (string $field): bool => trim((string)($request[$field] ?? '')) === '',
			ARRAY_FILTER_USE_KEY
		);
	}//end missingFacts()

	/**
	 * The missing facts the case has a value for.
	 *
	 * @param string                $caseId  The case uuid.
	 * @param array<string, string> $missing The missing facts and their case fields.
	 *
	 * @return array<string, string> The facts to fill.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function factsOfCase(string $caseId, array $missing): array {
		$case  = $this->caseOf(caseId: $caseId);
		$facts = [];
		foreach ($missing as $field => $caseField) {
			$value = trim((string)($case[$caseField] ?? ''));
			if ($value !== '') {
				$facts[$field] = $value;
			}
		}

		return $facts;
	}//end factsOfCase()

	/**
	 * The request's case, or [] when it cannot be read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed>
	 */
	private function caseOf(string $caseId): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		try {
			return ($this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseId) ?? []);
		} catch (Throwable $e) {
			// The request is saved as written; it only stays off the portal.
			$this->logger->warning(
				'Dossiq: the case of a request could not be read, so the request keeps no portal account, title or theme',
				['case' => $caseId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end caseOf()
}//end class
