<?php

/**
 * Dossiq first-run readiness.
 *
 * The minimum an instance needs before it can take a case, read live and
 * reported per item. Nothing here blocks: the wizard has no gate, and an
 * instance an administrator deliberately leaves half configured is a
 * legitimate instance. An instance nobody can see the state
 * of is not.
 *
 * Every item is a question asked of the tree at request time, never a stored
 * completion flag: a flag drifts the moment somebody deletes the thing it
 * recorded. An item whose read raises reports not done and names the failure,
 * per ADR-102.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Setup;

use OCA\Dossiq\Kernel\Contracts\FirstRunReadinessInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use RuntimeException;
use Throwable;
use Override;

/**
 * Reads the five readiness items, and the tour steps that lost their surface.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
class FirstRunReadiness implements FirstRunReadinessInterface {

	use SearchesObjects;

	/**
	 * OpenRegister's working-calendar service, the thing that makes a term
	 * count in working days rather than in guesses.
	 *
	 * @var string
	 */
	public const CALENDAR_SERVICE_CLASS = 'OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService';

	/**
	 * OpenRegister's organisation store.
	 *
	 * @var string
	 */
	public const ORGANISATION_MAPPER_CLASS = 'OCA\OpenRegister\Db\OrganisationMapper';

	/**
	 * The shipped manifest the tour steps are judged against.
	 *
	 * @var string
	 */
	private const MANIFEST = __DIR__ . '/../../../src/manifest.json';

	/**
	 * How long the judged tour steps of the shipped manifest are kept, in seconds.
	 *
	 * The key already changes with the manifest file, so this only bounds how
	 * long an entry nobody asks for again stays in the cache.
	 */
	private const TOUR_STEPS_TTL = 86400;

	/**
	 * Where the judged tour steps of the shipped manifest are kept, or null without a cache.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $cache;

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settingsService OpenRegister availability and config.
	 * @param IAppConfig         $appConfig       App-config reader.
	 * @param ICacheFactory|null $cacheFactory    The local cache for the judged tour steps; null judges every time.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IAppConfig $appConfig,
		?ICacheFactory $cacheFactory = null,
	) {
		$this->cache = $cacheFactory?->createLocal(AppIdentity::APP_ID . '_setup');
	}//end __construct()

	/**
	 * The items as declared, in the order an administrator works through them.
	 *
	 * @return array<int, array<string, mixed>> The declared items.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function declared(): array {
		$parsed = self::readJsonFile(path: __DIR__ . '/../../Settings/first_run_readiness.json');
		$items = ($parsed['items'] ?? []);
		if (is_array($items) === false) {
			return [];
		}

		return array_values(array_filter($items, 'is_array'));
	}//end declared()

	/**
	 * Every declared item, or only the named ones, with whether it is done and why not.
	 *
	 * @param array<int, string>|null $only The item ids to read, or null for every declared item.
	 *
	 * @return array<int, array<string, mixed>> The reported items, in declared order.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function report(?array $only = null): array {
		$reported = [];
		foreach ($this->declared() as $item) {
			$id = (string)($item['id'] ?? '');
			if ($only !== null && in_array($id, $only, true) === false) {
				continue;
			}

			$read = $this->read(id: $id);
			$reported[] = [
				'id' => $id,
				'title' => (string)($item['title'] ?? ''),
				'body' => (string)($item['body'] ?? ''),
				'screen' => (string)($item['screen'] ?? ''),
				'done' => $read['done'],
				'failure' => $read['failure'],
			];
		}

		return $reported;
	}//end report()

	/**
	 * The tour steps that name a surface this app no longer has.
	 *
	 * A step naming a page that is gone is skipped in silence by the runner,
	 * which is how a tour quietly stops teaching half the product: nothing
	 * errors, nothing logs, the step simply never appears. So it is reported
	 * beside the readiness items, where somebody can see it.
	 *
	 * Only `page` and `nav-item` targets can be judged from here: an `element`
	 * target names a DOM test id, which no manifest resolves, so those are
	 * reported as unverifiable rather than counted as broken. Judging them
	 * belongs in the runner, which can see the DOM.
	 *
	 * @param array<string, mixed>|null $manifest The manifest to judge, or null
	 *        for the shipped one. Taken as an argument so a test can hand it a
	 *        tour that DOES name a missing page: a scan that only ever runs
	 *        over a healthy tree reports the same green as one that works.
	 *
	 * @return array<int, array<string, mixed>> The broken and unverifiable steps.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function brokenTourSteps(?array $manifest = null): array {
		if ($manifest === null) {
			return $this->shippedBrokenTourSteps();
		}

		$surfaces = $this->declaredSurfaces(manifest: $manifest);
		$broken = [];

		foreach (($manifest['walkthrough']['tours'] ?? []) as $tour) {
			$broken = array_merge($broken, self::brokenStepsOf(tour: $tour, surfaces: $surfaces));
		}

		return $broken;
	}//end brokenTourSteps()

	/**
	 * The broken tour steps of the shipped manifest, judged once per manifest file.
	 *
	 * The shipped manifest only changes with an app update, and decoding it
	 * (about 750 KB) took 5 ms of every admin page boot (perf-K1, 7 Dec
	 * 2026, GET /api/setup/status). The key carries the file's modification
	 * time and size, so an updated manifest is judged afresh.
	 *
	 * @return array<int, array<string, mixed>> The broken and unverifiable steps.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function shippedBrokenTourSteps(): array {
		return $this->fromShippedManifest(
			name: 'tour-steps',
			judge: fn (array $manifest): array => $this->brokenTourSteps(manifest: $manifest)
		);
	}//end shippedBrokenTourSteps()

	/**
	 * The readiness items the setup wizard's rows name, in the shipped manifest.
	 *
	 * The wizard's closing step marks a row done from the `readiness` item it
	 * names (`readinessItem`), and it reads them from the status every admin
	 * page boot carries. Those items, and only those, go into that boot
	 * document; the First run tab asks for the full report.
	 *
	 * @return array<int, string> The item ids, each once.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function wizardItems(): array {
		return $this->fromShippedManifest(name: 'wizard-items', judge: [self::class, 'readinessItemsOf']);
	}//end wizardItems()

	/**
	 * The readiness items the rows of a manifest's setup steps name.
	 *
	 * @param array<string, mixed> $manifest The app manifest.
	 *
	 * @return array<int, string> The item ids, each once.
	 */
	public static function readinessItemsOf(array $manifest): array {
		$ids = [];
		foreach (($manifest['setup']['steps'] ?? []) as $step) {
			foreach (($step['rows'] ?? []) as $row) {
				$ids[] = (string)($row['readinessItem'] ?? '');
			}
		}

		return array_values(array_unique(array_filter($ids)));
	}//end readinessItemsOf()

	/**
	 * What one judge makes of the shipped manifest, judged once per manifest file.
	 *
	 * @param string   $name  The name the result is cached under.
	 * @param callable $judge Takes the decoded manifest, returns the result.
	 *
	 * @return array<int, mixed> The result.
	 */
	private function fromShippedManifest(string $name, callable $judge): array {
		$key = $this->manifestKey(name: $name);
		if ($this->cache !== null && $key !== '') {
			$cached = $this->cache->get($key);
			if (is_array($cached) === true) {
				return $cached;
			}
		}

		$result = $judge($this->manifest());
		if ($this->cache !== null && $key !== '') {
			$this->cache->set($key, $result, self::TOUR_STEPS_TTL);
		}

		return $result;
	}//end fromShippedManifest()

	/**
	 * The cache key of the shipped manifest as it is on disk now, or '' when it cannot be read.
	 *
	 * @param string $name What is cached under the key.
	 *
	 * @return string The key.
	 */
	private function manifestKey(string $name): string {
		if (is_file(self::MANIFEST) === false) {
			return '';
		}

		$modified = filemtime(self::MANIFEST);
		$size = filesize(self::MANIFEST);
		if ($modified === false || $size === false) {
			return '';
		}

		return $name . '-' . $modified . '-' . $size;
	}//end manifestKey()

	/**
	 * The steps of one tour that name a missing surface, or one that cannot be judged here.
	 *
	 * @param mixed              $tour     The tour, as the manifest holds it.
	 * @param array<int, string> $surfaces Every surface a step could name.
	 *
	 * @return array<int, array<string, mixed>> The broken and unverifiable steps, in step order.
	 */
	private static function brokenStepsOf(mixed $tour, array $surfaces): array {
		$broken = [];
		foreach (($tour['steps'] ?? []) as $step) {
			$row = self::stepRow(tour: $tour, step: $step);
			$state = self::stateOf(row: $row, surfaces: $surfaces);
			if ($state !== null) {
				$row['state'] = $state;
				$broken[] = $row;
			}
		}

		return $broken;
	}//end brokenStepsOf()

	/**
	 * A step as the report names it: its tour, its id, the surface it targets and the target's kind.
	 *
	 * @param mixed $tour The tour, as the manifest holds it.
	 * @param mixed $step The step, as the manifest holds it.
	 *
	 * @return array{tour: string, step: string, surface: string, kind: string} The row.
	 */
	private static function stepRow(mixed $tour, mixed $step): array {
		$target = ($step['target'] ?? []);

		return [
			'tour' => (string)($tour['id'] ?? ''),
			'step' => (string)($step['id'] ?? ''),
			// A `selector` target carries no ref, so the report would name
			// nothing at all for it.
			'surface' => (string)($target['ref'] ?? $target['selector'] ?? ''),
			'kind' => (string)($target['kind'] ?? ''),
		];
	}//end stepRow()

	/**
	 * Whether a step is unverifiable here, names a missing surface, or is fine (null).
	 *
	 * @param array{tour: string, step: string, surface: string, kind: string} $row      The step.
	 * @param array<int, string>                                               $surfaces Every surface a step could name.
	 *
	 * @return string|null `unverifiable`, `missing`, or null.
	 */
	private static function stateOf(array $row, array $surfaces): ?string {
		if (in_array($row['kind'], ['page', 'nav-item'], true) === false) {
			return 'unverifiable';
		}

		if (in_array($row['surface'], $surfaces, true) === true) {
			return null;
		}

		return 'missing';
	}//end stateOf()

	/**
	 * Every surface a tour step could name: the pages and the menu entries.
	 *
	 * @param array<string, mixed> $manifest The app manifest.
	 *
	 * @return array<int, string> The ids.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function declaredSurfaces(array $manifest): array {
		$ids = [];
		foreach (($manifest['pages'] ?? []) as $page) {
			$ids[] = (string)($page['id'] ?? '');
		}

		foreach (($manifest['menu'] ?? []) as $entry) {
			$ids[] = (string)($entry['id'] ?? '');
			foreach (($entry['children'] ?? []) as $child) {
				$ids[] = (string)($child['id'] ?? '');
			}
		}

		return array_values(array_unique(array_filter($ids)));
	}//end declaredSurfaces()

	/**
	 * The app manifest, as shipped.
	 *
	 * @return array<string, mixed> The manifest, empty when it cannot be read.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function manifest(): array {
		return self::readJsonFile(path: self::MANIFEST);
	}//end manifest()

	/**
	 * A shipped JSON file, decoded.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed> Its content, empty when it is missing, unreadable or not an object.
	 */
	private static function readJsonFile(string $path): array {
		if (is_file($path) === false) {
			return [];
		}

		$raw = file_get_contents($path);
		if ($raw === false) {
			return [];
		}

		$parsed = json_decode($raw, true);
		if (is_array($parsed) === false) {
			return [];
		}

		return $parsed;
	}//end readJsonFile()

	/**
	 * Read one item, turning any failure into "not done" and a sentence.
	 *
	 * @param string $id The item id.
	 *
	 * @return array{done: bool, failure: string} Whether it is satisfied.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function read(string $id): array {
		try {
			$done = match ($id) {
				'organisation' => $this->hasOrganisation(),
				'mail-account' => $this->hasMailAccount(),
				'published-case-type' => $this->hasPublishedCaseType(),
				'role-with-holder' => $this->hasRoleWithHolder(),
				'working-calendar' => $this->hasWorkingCalendar(),
				// An item declared with no reader cannot be answered, which is
				// the failure D-3 exists to surface rather than to hide.
				default => throw new RuntimeException('no reader is declared for "' . $id . '"'),
			};

			return ['done' => $done, 'failure' => ''];
		} catch (Throwable $e) {
			// NOT DONE, and the sentence. An item whose read raises and an item
			// that is satisfied look identical to an administrator otherwise,
			// and only one of them is safe to stop worrying about (ADR-102).
			return ['done' => false, 'failure' => $e->getMessage()];
		}//end try
	}//end read()

	/**
	 * Whether OpenRegister holds at least one organisation.
	 *
	 * @return bool True when one exists.
	 *
	 * @throws RuntimeException When OpenRegister cannot answer.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function hasOrganisation(): bool {
		$mapper = $this->settingsService->getOpenRegisterClass(self::ORGANISATION_MAPPER_CLASS);
		if ($mapper === null) {
			throw new RuntimeException('OpenRegister does not answer for organisations');
		}

		return $mapper->findAll(limit: 1) !== [];
	}//end hasOrganisation()

	/**
	 * Whether a shared mailbox is picked.
	 *
	 * @return bool True when one is configured.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function hasMailAccount(): bool {
		return $this->appConfig->getValueString('dossiq', 'email_mail_account_id', '') !== '';
	}//end hasMailAccount()

	/**
	 * Whether at least one case type is published rather than draft.
	 *
	 * @return bool True when one is published.
	 *
	 * @throws RuntimeException When the case types cannot be read.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function hasPublishedCaseType(): bool {
		// One published case type answers the question: do not read them all.
		$rows = $this->search(schemaKey: 'case_type_schema', filters: ['isDraft' => false, '_limit' => 1]);

		return $rows !== [];
	}//end hasPublishedCaseType()

	/**
	 * Whether at least one role names a holder.
	 *
	 * @return bool True when one does.
	 *
	 * @throws RuntimeException When the roles cannot be read.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function hasRoleWithHolder(): bool {
		foreach ($this->search(schemaKey: 'role_schema', filters: []) as $role) {
			if (trim((string)($role['participant'] ?? '')) !== '') {
				return true;
			}
		}

		return false;
	}//end hasRoleWithHolder()

	/**
	 * Whether the engine can count a working day.
	 *
	 * @return bool True when the calendar service answers.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function hasWorkingCalendar(): bool {
		return $this->settingsService->getOpenRegisterClass(self::CALENDAR_SERVICE_CLASS) !== null;
	}//end hasWorkingCalendar()

	/**
	 * Read objects of one configured schema.
	 *
	 * @param string               $schemaKey The settings key naming the schema.
	 * @param array<string, mixed> $filters   Equality filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @throws RuntimeException When OpenRegister is not configured for it.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function search(string $schemaKey, array $filters): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: $schemaKey);
		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('the "' . $schemaKey . '" schema is not configured');
		}

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: $filters,
		);
	}//end search()

}//end class
