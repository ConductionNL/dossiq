<?php

/**
 * Dossiq Template Library Service
 *
 * Service for loading and activating zaaktype templates.
 * Templates are JSON files shipped with the app that define complete
 * case type configurations (statuses, properties, document types, etc.).
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/template-library/spec.md
 * @spec openspec/specs/template-library/spec.md
 * @spec openspec/specs/template-library/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\TemplateLibraryServiceInterface;
use OCA\Dossiq\Service\CaseDefinition\WritesPackageRows;
use OCA\Dossiq\Service\TemplateLibrary\TemplateActivation;
use OCA\Dossiq\Service\TemplateLibrary\TemplateMetadata;
use OCA\Dossiq\Service\TemplateLibrary\TemplateRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Service\Transitions\TransitionLabel;
use Override;

/**
 * Service for loading and activating zaaktype templates.
 *
 * @spec openspec/specs/template-library/spec.md
 */
class TemplateLibraryService implements TemplateLibraryServiceInterface {
	use WritesPackageRows;


	/**
	 * Path to the templates directory.
	 */
	private const TEMPLATES_DIR = __DIR__ . '/../Settings/templates';

	/**
	 * The uuids the running activation saved, in order, so a failure can undo them.
	 *
	 * @var array<int, string>
	 */
	private array $saved = [];

	/**
	 * The collections a template declares beside its case type, in the order
	 * they are saved: the answer's key, the template's key and the setting
	 * naming the schema.
	 */
	private const LINKED_COLLECTIONS = [
		'statuses' => ['statusTypes', 'status_type_schema'],
		'properties' => ['propertyDefinitions', 'property_definition_schema'],
		'documents' => ['documentTypes', 'document_type_schema'],
		'decisions' => ['decisionTypes', 'decision_type_schema'],
		'roles' => ['roleTypes', 'role_type_schema'],
	];

	/**
	 * Reads the metadata the library lists for one template.
	 *
	 * @var TemplateMetadata
	 */
	private readonly TemplateMetadata $metadata;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service for register/schema references
	 * @param LoggerInterface $logger          Logger
	 * @param string          $templatesDir    Directory holding the template JSON files
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly string $templatesDir=self::TEMPLATES_DIR,
	) {
		$this->metadata = new TemplateMetadata();
	}//end __construct()

	/**
	 * List all available zaaktype templates.
	 *
	 * Scans the templates directory for JSON files and returns their metadata.
	 *
	 * @return array<int, array<string, mixed>> List of template metadata
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function listTemplates(): array {
		$templates = [];

		foreach ($this->templateFiles() as $file) {
			$template = $this->templateMetadata(file: $file);
			if ($template === null) {
				continue;
			}

			$templates[] = $template;
		}//end foreach

		return $templates;
	}//end listTemplates()

	/**
	 * One template file's metadata, or null when it cannot be read or is not valid JSON.
	 *
	 * @param string $file The template file path.
	 *
	 * @return array<string, mixed>|null The template metadata.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function templateMetadata(string $file): ?array {
		if (is_file($file) === false || is_readable($file) === false) {
			return null;
		}

		$content = file_get_contents($file);
		if ($content === false) {
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($data) === false) {
			$this->logger->warning(
				'Invalid template file: ' . basename($file),
				['app' => AppIdentity::APP_ID]
			);
			return null;
		}

		return $this->metadata->entry(data: $data, file: $file);
	}//end templateMetadata()

	/**
	 * The template JSON files in the templates directory.
	 *
	 * @return array<int, string> File paths, or an empty list when the directory is missing or unreadable.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function templateFiles(): array {
		if (is_dir($this->templatesDir) === false) {
			return [];
		}

		$files = glob($this->templatesDir . '/*.json');
		if ($files === false) {
			return [];
		}

		return $files;
	}//end templateFiles()

	/**
	 * Load a template by its ID.
	 *
	 * @param string $templateId The template identifier
	 *
	 * @return array<string, mixed>|null The full template data or null if not found
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function loadTemplate(string $templateId): ?array {
		foreach ($this->templateFiles() as $file) {
			$data = $this->readTemplateFile(file: $file);
			if ($data !== null && ($data['id'] ?? pathinfo($file, PATHINFO_FILENAME)) === $templateId) {
				return $data;
			}
		}

		return null;
	}//end loadTemplate()

	/**
	 * Read one template file as an array.
	 *
	 * @param string $file The template file path
	 *
	 * @return array<string, mixed>|null The decoded template, or null when the file is unreadable or not a JSON object
	 */
	private function readTemplateFile(string $file): ?array {
		$content = file_get_contents($file);
		if ($content === false) {
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end readTemplateFile()

	/**
	 * Activate a template by creating OpenRegister objects for the case type and related entities.
	 *
	 * This creates:
	 * - A caseType object
	 * - statusType objects linked to the caseType
	 * - propertyDefinition objects linked to the caseType
	 * - documentType objects linked to the caseType
	 * - decisionType objects linked to the caseType
	 * - roleType objects linked to the caseType
	 * - a workflowTemplate, when the template declares one, with its transitions
	 *   resolved from status names to the ids just created
	 *
	 * @param string $templateId The template identifier
	 *
	 * @return array<string, mixed> Result with created object IDs
	 *
	 * @throws \RuntimeException If template not found or OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function activateTemplate(string $templateId): array {
		$template  = $this->caseTypeTemplate(templateId: $templateId);
		$activated = $this->activate(template: $template, store: $this->activationStore());

		$this->logger->info(
			'Template activated: ' . $templateId . ' -> caseType ' . $activated['caseTypeId'],
			['app' => AppIdentity::APP_ID]
		);

		return array_merge(['templateId' => $templateId, 'caseType' => $activated['caseTypeId']], $activated['created']);
	}//end activateTemplate()

	/**
	 * The object service and register an activation saves into.
	 *
	 * @return array{0: object, 1: mixed} The object service and the register.
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable or the register is not configured
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function activationStore(): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$register = $this->settingsService->getConfigValue('register');
		if (empty($register) === true) {
			throw new RuntimeException('Dossiq register not configured');
		}

		return [$objectService, $register];
	}//end activationStore()

	/**
	 * Save the case type and the template's entities; a save that throws takes back what was saved.
	 *
	 * @param array<string, mixed>       $template The template.
	 * @param array{0: object, 1: mixed} $store    The object service and the register.
	 *
	 * @return array{caseTypeId: string, created: array<string, mixed>} The case type and what was created.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function activate(array $template, array $store): array {
		[$objectService, $register] = $store;

		// A save that throws takes back what this activation saved; the throw goes on to the caller.
		$this->saved = [];
		$activated   = false;
		try {
			$caseTypeId = $this->createCaseType(template: $template, store: $store);
			$activation = new TemplateActivation(objectService: $objectService, register: $register, caseTypeId: $caseTypeId);
			$created    = $this->createTemplateEntities(activation: $activation, template: $template);
			$activated  = true;
		} finally {
			$this->settle(activated: $activated, store: $store);
		}

		return ['caseTypeId' => $caseTypeId, 'created' => $created];
	}//end activate()

	/**
	 * End an activation: roll back what it saved unless it completed, and forget the saved ids.
	 *
	 * @param bool                       $activated Whether the activation completed.
	 * @param array{0: object, 1: mixed} $store     The object service and the register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function settle(bool $activated, array $store): void {
		if ($activated === false) {
			$this->rollBack(objectService: $store[0], register: $store[1], ids: array_reverse($this->saved));
		}

		$this->saved = [];
	}//end settle()

	/**
	 * Create the template's case type and answer its id.
	 *
	 * @param array<string, mixed>        $template The template, with a case type.
	 * @param array{0: object, 1: string} $store    OpenRegister's ObjectService and the register.
	 *
	 * @return string The new case type's id.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function createCaseType(array $template, array $store): string {
		[$objectService, $register] = $store;
		// Create the case type.
		$caseTypeSchema = $this->settingsService->getConfigValue('case_type_schema');
		// No `?? []`: the refusal above already proved this is an array, so
		// the coalesce was dead and phpstan said so.
		$caseTypeData = $template['caseType'];
		$caseType = $objectService->saveObject(
			object: $caseTypeData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $caseTypeSchema))
		);
		$this->saved[] = $caseType->getUuid();

		return $caseType->getUuid();
	}//end createCaseType()

	/**
	 * The template to activate, refused when it is missing or describes no case type.
	 *
	 * The library holds two kinds: zaaktype bundles, which describe a case
	 * type, and DOCUMENT templates, which carry a `body` a letter is
	 * rendered from and no case type at all. Activating the latter would
	 * save an EMPTY caseType object and report a uuid for it, so the
	 * refusal is here rather than in whatever calls this.
	 *
	 * @param string $templateId The template id.
	 *
	 * @return array<string, mixed> The template, with an array `caseType`.
	 *
	 * @throws RuntimeException When the template is missing or not a case type.
	 */
	private function caseTypeTemplate(string $templateId): array {
		$template = $this->loadTemplate(templateId: $templateId);
		if ($template === null) {
			throw new RuntimeException('Template not found: ' . $templateId);
		}

		if (is_array(($template['caseType'] ?? null)) === false) {
			throw new RuntimeException(
				'Template is not a case type and cannot be activated: ' . $templateId
			);
		}

		return $template;
	}//end caseTypeTemplate()

	/**
	 * Create every entity a template declares alongside its case type, each linked to the
	 * freshly-created caseType id.
	 *
	 * The name of each status is kept against the uuid it was given, because a
	 * transition is written by an author in status NAMES and read by the engine
	 * as status IDS, and nothing in between was translating.
	 *
	 * @param TemplateActivation   $activation Where to save, and the case type.
	 * @param array<string, mixed> $template   The loaded template definition.
	 *
	 * @return array<string, mixed> The created object ids, keyed by collection, plus the workflow uuid.
	 */
	private function createTemplateEntities(TemplateActivation $activation, array $template): array {
		$created = [];
		foreach (self::LINKED_COLLECTIONS as $collection => [$templateKey, $schemaKey]) {
			$created[$collection] = $this->saveLinked(
				activation: $activation,
				rows: new TemplateRows(schemaKey: $schemaKey, rows: ($template[$templateKey] ?? []))
			);
		}

		$statusIds = $this->statusIdsByName(rows: ($template['statusTypes'] ?? []), uuids: $created['statuses']);
		$created['workflow'] = $this->createWorkflowTemplate(activation: $activation->withStatusIds(statusIds: $statusIds), template: $template);

		return $created;
	}//end createTemplateEntities()

	/**
	 * Save the rows of one collection, each linked to the activation's case type.
	 *
	 * @param TemplateActivation $activation Where to save, and the case type.
	 * @param TemplateRows       $rows       The rows and their schema setting.
	 *
	 * @return array<int, string> The saved uuids, in order.
	 */
	private function saveLinked(TemplateActivation $activation, TemplateRows $rows): array {
		$schema = $this->settingsService->getConfigValue($rows->schemaKey);
		$uuids = [];
		foreach ($rows->rows as $row) {
			$row['caseType'] = $activation->caseTypeId;
			$uuid = $activation->objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $activation->register, schema: $schema))
			)->getUuid();
			$uuids[] = $uuid;
			$this->saved[] = $uuid;
		}

		return $uuids;
	}//end saveLinked()

	/**
	 * Each status name against the uuid its row was saved under; a later row with the same name wins.
	 *
	 * @param mixed              $rows  The status rows as the template declares them.
	 * @param array<int, string> $uuids The uuids they were saved under, in order.
	 *
	 * @return array<string, string> Status name to uuid.
	 */
	private function statusIdsByName(mixed $rows, array $uuids): array {
		$statusIds = [];
		$index = 0;
		foreach ($rows as $row) {
			$statusIds[trim((string)($row['name'] ?? ''))] = $uuids[$index];
			$index++;
		}

		return $statusIds;
	}//end statusIdsByName()

	/**
	 * Create the workflow a template declares, with its transitions resolved.
	 *
	 * 🔑 A DECLARATION NOTHING READS IS WORSE THAN NO DECLARATION. Every
	 * template in this library shipped its statuses and no transitions at all,
	 * so a case type activated here had an ordered list of statuses and no
	 * moves between them, and the three things a transition may declare since
	 * `what-a-transition-declares` (what must be settled, what it explains,
	 * who may not take it) had no way to reach an activated case type. A four
	 * eyes rule written in a template and never saved is not a weaker rule, it
	 * is no rule, and nothing on screen says so.
	 *
	 * The translation is the point: an author writes `fromStatusName`, the
	 * engine reads `fromStatus` as a uuid, and the map comes from the statuses
	 * this same activation just created. A transition naming a status the
	 * template does not declare is DROPPED rather than saved half-resolved,
	 * because a transition with an empty `fromStatus` is offered from every
	 * status in the case type.
	 *
	 * @param TemplateActivation   $activation Where to save, the case type and the statuses it created.
	 * @param array<string, mixed> $template   The loaded template definition.
	 *
	 * @return string The workflow uuid, or the empty string when the template declares none.
	 *
	 * @spec openspec/specs/avg-processing-surface/spec.md
	 */
	private function createWorkflowTemplate(TemplateActivation $activation, array $template): string {
		$workflow = ($template['workflowTemplate'] ?? null);
		if (is_array($workflow) === false) {
			return '';
		}

		$transitions = $this->resolvedTransitions(activation: $activation, workflow: $workflow);
		if ($transitions === []) {
			return '';
		}

		$workflow['caseType'] = $activation->caseTypeId;
		$workflow['transitions'] = $transitions;

		$uuid = $activation->objectService->saveObject(
			object: $workflow,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: $activation->register,
					schema: $this->settingsService->getConfigValue('workflow_template_schema')
				))
		)->getUuid();
		$this->saved[] = $uuid;

		return $uuid;
	}//end createWorkflowTemplate()

	/**
	 * The workflow's transitions with their status names resolved to uuids; the rest dropped.
	 *
	 * @param TemplateActivation   $activation The statuses this activation created.
	 * @param array<string, mixed> $workflow   The workflow the template declares.
	 *
	 * @return array<int, array<string, mixed>> The resolved transitions.
	 */
	private function resolvedTransitions(TemplateActivation $activation, array $workflow): array {
		$transitions = [];
		foreach ((array)($workflow['transitions'] ?? []) as $transition) {
			if (is_array($transition) === false) {
				continue;
			}

			$resolved = $this->resolvedTransition(activation: $activation, transition: $transition);
			if ($resolved !== null) {
				$transitions[] = $resolved;
			}
		}

		return $transitions;
	}//end resolvedTransitions()

	/**
	 * One transition with `fromStatus` and `toStatus` as uuids, or null when it names an undeclared status.
	 *
	 * @param TemplateActivation   $activation The statuses this activation created.
	 * @param array<string, mixed> $transition The transition as the template writes it.
	 *
	 * @return array<string, mixed>|null The resolved transition.
	 */
	private function resolvedTransition(TemplateActivation $activation, array $transition): ?array {
		$from = $activation->statusId(name: ($transition['fromStatusName'] ?? ''));
		$to = $activation->statusId(name: ($transition['toStatusName'] ?? ''));
		if ($from === '' || $to === '') {
			$this->logger->warning(
				'Template transition names a status the template does not declare, dropped: '
				. (new TransitionLabel())->source(transition: $transition),
				['app' => AppIdentity::APP_ID]
			);
			return null;
		}

		unset($transition['fromStatusName'], $transition['toStatusName']);
		$transition['fromStatus'] = $from;
		$transition['toStatus'] = $to;

		return $transition;
	}//end resolvedTransition()
}//end class
