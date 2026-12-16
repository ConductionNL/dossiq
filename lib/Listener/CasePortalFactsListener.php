<?php

/**
 * A case carries the properties its case type shows the resident.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Portal\CasePortalFacts;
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
 * Writes `portalFacts` on a case from its properties whose definition says
 * `portalVisible`, so the portal draws them without knowing the case type
 * (board rijkshuisstijl/PtCase 'Uw verzoek'). A case without properties, or
 * whose facts did not change, is left as it is.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
 */
class CasePortalFactsListener implements IEventListener {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The app settings.
	 * @param LoggerInterface          $logger          The logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a case's create or update.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Stamp the facts.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntity                            $entity The case.
	 *
	 * @return void
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: 'portal facts stamp');
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return;
		}

		$this->stampCase(event: $event, payload: $payload);
	}//end stamp()

	/**
	 * Stamp the facts on a case's save.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event   The event.
	 * @param array<string, mixed>                    $payload The case as stored.
	 *
	 * @return void
	 */
	private function stampCase(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $payload): void {
		$modified   = $event->getModifiedData();
		$case       = array_merge($payload, $modified);
		$properties = self::listOf(case: $case, key: 'properties');
		$had        = self::listOf(case: $case, key: CasePortalFacts::FIELD);
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ($caseTypeId === '' || ($properties === [] && $had === [])) {
			return;
		}

		$facts = $this->factsFor(caseTypeId: $caseTypeId, properties: $properties);
		if ($facts === null || $facts === $had) {
			return;
		}

		$event->setModifiedData(array_merge($modified, [CasePortalFacts::FIELD => $facts]));
	}//end stampCase()

	/**
	 * The facts of a case of this type, or null when its definitions cannot be read.
	 *
	 * @param string            $caseTypeId The case type.
	 * @param array<int, mixed> $properties The case's properties.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function factsFor(string $caseTypeId, array $properties): ?array {
		try {
			$definitions = $this->definitionsOf(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			// The save goes on with the facts it carried; the next save puts them right.
			$this->logger->warning(
				'Dossiq: the property definitions of a case type could not be read, so the facts the resident reads were left as they were',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if ($definitions === null) {
			return null;
		}

		return (new CasePortalFacts())->factsOf(properties: $properties, definitions: $definitions);
	}//end factsFor()

	/**
	 * A list field of the case, or an empty array when it holds no list.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $key  The field.
	 *
	 * @return array<mixed>
	 */
	private static function listOf(array $case, string $key): array {
		if (isset($case[$key]) === true && is_array($case[$key]) === true) {
			return $case[$key];
		}

		return [];
	}//end listOf()

	/**
	 * The case type's property definitions.
	 *
	 * @param string $caseTypeId The case type.
	 *
	 * @return array<int, array>|null Null when the store cannot be read here.
	 */
	private function definitionsOf(string $caseTypeId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register      = (string)$this->settingsService->getConfigValue('register');
		$schema        = (string)$this->settingsService->getConfigValue('property_definition_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return $this->searchObjectsAsArraysUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['caseType' => $caseTypeId],
		);
	}//end definitionsOf()
}//end class
