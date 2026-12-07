<?php

/**
 * Dossiq Verwerkingsactiviteiten Catalogue Seed Repair Step
 *
 * Seeds dossiq's zaakgericht-werken processing-activity catalogue
 * (lib/Settings/verwerkingsactiviteiten.json) into OpenRegister's
 * AVG verwerkingsregister as drafts (status `concept`) for FG review.
 *
 * Upsert-by-code semantics: a missing activity is inserted as a draft;
 * an existing activity has its descriptive fields refreshed but its
 * lifecycle `status` is NEVER touched, so an FG activation (published)
 * or archival in OpenRegister is preserved across dossiq upgrades.
 *
 * Each activity belongs to OpenRegister's default organisation, unless it
 * is already bound to one. OpenRegister shows a non-admin only the
 * activities of their active organisation and hides an unbound one
 * (fail-closed), so an unbound catalogue was invisible to the data
 * protection officer it is seeded for (admin-processing-register 3.1).
 *
 * Dossiq ships no processing-log, retention, export, or steward
 * machinery of its own — those are OpenRegister's (OR-PA-1..9); this
 * step only contributes the domain catalogue content. Note: OR has no
 * declarative activity import from register annotations yet, so this
 * repair step is the seed path until OR-PA-2's annotation-driven
 * seeding ships upstream.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Seeds the dossiq verwerkingsactiviteiten catalogue into OpenRegister (draft, upsert-by-code).
 *
 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
 */
class SeedVerwerkingsactiviteiten implements IRepairStep {
	/**
	 * Path of the catalogue JSON, relative to this file.
	 *
	 * @var string
	 */
	private const CATALOGUE_PATH = __DIR__ . '/../Settings/verwerkingsactiviteiten.json';

	/**
	 * The catalogue's descriptive fields: the type check a value must pass and
	 * the candidate entity properties, newest first. The string fields are
	 * copied before the list fields.
	 *
	 * @var array<string, array{0: callable-string, 1: array<int, string>}>
	 */
	private const DESCRIPTIVE_FIELDS = [
		'name' => ['is_string', ['name', 'naam']],
		'beschrijving' => ['is_string', ['description', 'beschrijving']],
		'doelbinding' => ['is_string', ['purpose', 'doelbinding']],
		'rechtsgrond' => ['is_string', ['legalBasis', 'rechtsgrond']],
		'bewaartermijn' => ['is_string', ['retentionPeriod', 'bewaartermijn']],
		'categorieenBetrokkenen' => ['is_array', ['dataSubjectCategories', 'categorieenBetrokkenen']],
		'categorieenPersoonsgegevens' => ['is_array', ['personalDataCategories', 'categorieenPersoonsgegevens']],
		'ontvangers' => ['is_array', ['recipients', 'ontvangers']],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService OpenRegister availability check.
	 * @param ContainerInterface $container DI container (lazy OR mapper resolution).
	 * @param LoggerInterface $logger Logger.
	 * @param IAppConfig $appConfig Reads OpenRegister's default organisation.
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Seed dossiq verwerkingsactiviteiten catalogue into OpenRegister (draft, upsert-by-code)';
	}//end getName()

	/**
	 * Seed the catalogue.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning('OpenRegister is not installed or enabled. Skipping verwerkingsactiviteiten seed.');
			$this->logger->warning('Dossiq: OpenRegister not available, skipping verwerkingsactiviteiten seed');
			return;
		}

		$activities = $this->loadCatalogue();
		if ($activities === []) {
			$output->warning('Dossiq verwerkingsactiviteiten catalogue is empty or unreadable; nothing seeded.');
			return;
		}

		$mapper = $this->catalogueMapper(output: $output);
		if ($mapper !== null) {
			$this->reportSeed(output: $output, tally: $this->seedAll(mapper: $mapper, activities: $activities));
		}
	}//end run()

	/**
	 * The OpenRegister mapper of the verwerkingsregister, or null (with a
	 * warning) when the deployed OpenRegister predates it.
	 *
	 * @param IOutput $output Progress reporting.
	 *
	 * @return object|null The mapper.
	 */
	private function catalogueMapper(IOutput $output): ?object {
		try {
			return $this->container->get(VerwerkingsactiviteitMapper::class);
		} catch (\Throwable $e) {
			// Deployed OR predates the verwerkingsregister (< 0.2.16): skip
			// gracefully — the seed re-runs on the next upgrade.
			$output->warning('OpenRegister verwerkingsregister not available (OR < 0.2.16?); skipping seed.');
			$this->logger->warning(
				'Dossiq: VerwerkingsactiviteitMapper unavailable, skipping catalogue seed',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end catalogueMapper()

	/**
	 * Seed every catalogue definition that carries a code.
	 *
	 * @param object                           $mapper     The verwerkingsregister mapper.
	 * @param array<int, array<string, mixed>> $activities The catalogue definitions.
	 *
	 * @return array{created: int, updated: int, refused: array<int, string>}
	 */
	private function seedAll(object $mapper, array $activities): array {
		$tally = ['created' => 0, 'updated' => 0, 'refused' => []];
		foreach ($activities as $definition) {
			$code = (string)($definition['code'] ?? '');
			if ($code === '') {
				continue;
			}

			try {
				$tally[$this->seedOne(mapper: $mapper, definition: $definition)]++;
			} catch (\Throwable $e) {
				$tally['refused'][] = $code;
				$this->logRefusal(code: $code, failure: $e);
			}
		}

		return $tally;
	}//end seedAll()

	/**
	 * Insert a new definition as a draft, or refresh an existing one.
	 *
	 * @param object               $mapper     The verwerkingsregister mapper.
	 * @param array<string, mixed> $definition A catalogue definition with a code.
	 *
	 * @return string `created` or `updated`.
	 *
	 * @psalm-return 'created'|'updated'
	 */
	private function seedOne(object $mapper, array $definition): string {
		$code = (string)($definition['code'] ?? '');
		$existing = $mapper->findByCode(code: $code);
		if ($existing === null) {
			$entity = new Verwerkingsactiviteit();
			$entity->setCode($code);
			$this->hydrate(entity: $entity, definition: $definition);
			$this->bindToDefaultOrganisation(entity: $entity);
			// Draft for FG review: OR defaults blank status to `concept`.
			$mapper->insert(entity: $entity);
			return 'created';
		}

		// Refresh descriptive fields; NEVER touch lifecycle status —
		// FG activation in OpenRegister survives dossiq upgrades.
		$this->hydrate(entity: $existing, definition: $definition);
		$this->bindToDefaultOrganisation(entity: $existing);
		$mapper->update(entity: $existing);
		return 'updated';
	}//end seedOne()

	/**
	 * Log one definition the register refused.
	 *
	 * @param string     $code    The definition's code.
	 * @param \Throwable $failure Why it was refused.
	 *
	 * @return void
	 */
	private function logRefusal(string $code, \Throwable $failure): void {
		$this->logger->error(
			'Dossiq: failed to seed verwerkingsactiviteit',
			['code' => $code, 'exception' => $failure->getMessage()]
		);
	}//end logRefusal()

	/**
	 * Report the seed's counts.
	 *
	 * A SEED THAT SEEDED NOTHING MUST NOT PRODUCE SUCCESS-SHAPED OUTPUT.
	 * Every row was refused on the Dutch legal-basis spellings and the step
	 * still printed "0 created (draft), 0 refreshed" — which reads as an
	 * idempotent re-run rather than an empty verwerkingsregister. The
	 * refusals are counted and named, so an operator sees that the AVG art.
	 * 30 catalogue is absent.
	 *
	 * @param IOutput                                                        $output Progress reporting.
	 * @param array{created: int, updated: int, refused: array<int, string>} $tally  The counts.
	 *
	 * @return void
	 */
	private function reportSeed(IOutput $output, array $tally): void {
		if ($tally['refused'] !== []) {
			$output->warning(
				sprintf(
					'Verwerkingsactiviteiten catalogue: %d created (draft), %d refreshed, %d REFUSED (%s). See the log for each refusal.',
					$tally['created'],
					$tally['updated'],
					count($tally['refused']),
					implode(', ', $tally['refused'])
				)
			);
			return;
		}

		$output->info(sprintf('Verwerkingsactiviteiten catalogue seeded: %d created (draft), %d refreshed.', $tally['created'], $tally['updated']));
	}//end reportSeed()

	/**
	 * Read and validate the catalogue JSON.
	 *
	 * @return array<int, array<string, mixed>> Activity definitions ([] on failure).
	 */
	private function loadCatalogue(): array {
		$content = file_get_contents(self::CATALOGUE_PATH);
		if ($content === false) {
			return [];
		}

		$decoded = json_decode($content, true);
		if (is_array($decoded) === false || is_array($decoded['activities'] ?? null) === false) {
			return [];
		}

		return array_values(array_filter($decoded['activities'], 'is_array'));
	}//end loadCatalogue()

	/**
	 * Bind an activity that belongs to no organisation to OpenRegister's default one.
	 *
	 * OpenRegister answers a non-admin only the activities of their active
	 * organisation and hides an unbound activity from every non-admin, the
	 * data protection officer included, so the processing register page read
	 * "no activities" for the DPO. An activity already bound to an
	 * organisation keeps it; an OpenRegister without a default organisation,
	 * or an entity without the column, leaves the activity as it is.
	 *
	 * @param object $entity OR Verwerkingsactiviteit entity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/admin-processing-register/specs/admin-data-access/spec.md#requirement-the-processing-register-shows-the-dpos-three-rows-req-fg-001
	 */
	private function bindToDefaultOrganisation(object $entity): void {
		if (property_exists($entity, 'organisationId') === false) {
			return;
		}

		if ((string)$entity->getOrganisationId() !== '') {
			return;
		}

		$organisation = $this->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if ($organisation !== '') {
			$entity->setOrganisationId($organisation);
		}
	}//end bindToDefaultOrganisation()

	/**
	 * Copy the catalogue definition's descriptive fields onto the entity.
	 *
	 * Lifecycle `status` and identity (`uuid`) are intentionally NOT set
	 * here — status is FG-owned in OpenRegister after the initial insert.
	 *
	 * @param object $entity OR Verwerkingsactiviteit entity.
	 * @param array<string, mixed> $definition Catalogue definition.
	 *
	 * @return void
	 */
	private function hydrate(object $entity, array $definition): void {
		// OpenRegister renamed the entity's Dutch columns to English (naam ->
		// name, beschrijving -> description, ...). QBMapper entities implement
		// setters via __call over their DECLARED properties, so calling the
		// old setter throws "naam is not a valid attribute" — which is exactly
		// how all 7 catalogue rows failed on every fresh install. Each field
		// therefore lists its candidate entity properties, newest first, and
		// the one the deployed entity actually declares wins.
		foreach (self::DESCRIPTIVE_FIELDS as $field => [$isOfType, $candidates]) {
			if (isset($definition[$field]) === true && $isOfType($definition[$field]) === true) {
				$property = self::firstDeclared(entity: $entity, candidates: $candidates);
				$entity->{'set' . ucfirst($property)}($definition[$field]);
			}
		}
	}//end hydrate()

	/**
	 * The first property the deployed entity actually declares, the one a value is set on.
	 *
	 * `method_exists()` cannot answer this (the setters are magic __call), so
	 * the DECLARED PROPERTY decides. A value none of the candidates fit is
	 * loud: seeding a catalogue row that silently loses its purpose or
	 * retention period would ship an incomplete verwerkingsregister.
	 *
	 * @param object             $entity     OR Verwerkingsactiviteit entity.
	 * @param array<int, string> $candidates Property names, newest first.
	 *
	 * @return string The property.
	 *
	 * @throws RuntimeException When no candidate property is declared.
	 */
	private static function firstDeclared(object $entity, array $candidates): string {
		foreach ($candidates as $property) {
			if (property_exists($entity, $property) === true) {
				return $property;
			}
		}

		throw new RuntimeException(
			'The deployed Verwerkingsactiviteit entity declares none of: ' . implode(', ', $candidates)
		);
	}//end firstDeclared()
}//end class
