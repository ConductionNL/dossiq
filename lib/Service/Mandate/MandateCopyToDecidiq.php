<?php

/**
 * Dossiq: copies the local mandate matrix into decidiq's delegatie- en mandaatregister.
 *
 * Every mandate under a determined mandate decision becomes one decidiq
 * `authority-delegation` per role assignment of the mandate's role, naming
 * that assignment's account (FINISH-ORDER DECISIONS 7 Dec 2026, option (b)).
 * `migratedFromObject` carries the pair's key, so a second run writes nothing
 * new. A dry run reads and reports, and writes nothing.
 *
 * The local matrix is not touched: it keeps running beside the copy until the
 * copy reports nothing left to copy (design.md section 4).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes one decidiq delegation per role assignment and local mandate.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class MandateCopyToDecidiq {
	use SearchesObjects;

	/**
	 * Decidiq's register slug.
	 */
	public const TARGET_REGISTER = 'decidiq';

	/**
	 * Decidiq's delegation schema slug.
	 */
	public const TARGET_SCHEMA = 'authority-delegation';

	/**
	 * The most rows read from one schema in one run.
	 */
	private const READ_LIMIT = 5000;

	/**
	 * The local schemas the copy reads, by app-config key.
	 */
	private const SOURCES = [
		'decisions'   => 'mandaterings_besluit_schema',
		'mandates'    => 'mandaat_schema',
		'roles'       => 'organisatie_rol_schema',
		'assignments' => 'medewerker_rol_toewijzing_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService             $settingsService The object service and the configured schema ids.
	 * @param MandateDelegationProjection $projection      Decides each row.
	 * @param LoggerInterface             $logger          Logs a write that failed.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly MandateDelegationProjection $projection,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy, or with $write false only count, the mandates decidiq does not have yet.
	 *
	 * @param bool   $write Whether to write; false is a dry run.
	 * @param string $today Today, Y-m-d.
	 *
	 * @return array{status: string, message: string, copied: int, alreadyThere: int, failed: int, skipped: array<string, int>}
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function copy(bool $write, string $today): array {
		$summary = ['status' => 'ok', 'message' => '', 'copied' => 0, 'alreadyThere' => 0, 'failed' => 0, 'skipped' => []];
		$objectService = $this->settingsService->getObjectService();
		$sources       = $this->sources();
		if ($objectService === null || $sources === null) {
			return ['status' => 'blocked', 'message' => 'OpenRegister is unavailable, or the mandate matrix schemas are not configured.'] + $summary;
		}

		try {
			$rows = $this->read(objectService: $objectService, sources: $sources);
		} catch (Throwable $e) {
			return ['status' => 'blocked', 'message' => 'Could not read the mandate matrix or decidiq\'s delegations: ' . $e->getMessage()] + $summary;
		}

		return $this->copiedPairs(rows: $rows, run: ['write' => $write, 'today' => $today], summary: $summary);
	}//end copy()

	/**
	 * Copy every pair the rows hold and tally each outcome on the summary.
	 *
	 * @param array<string, mixed>              $rows    The matrix rows and decidiq's delegations.
	 * @param array{write: bool, today: string} $run     Whether to write, and today.
	 * @param array<string, mixed>              $summary The summary so far.
	 *
	 * @return array<string, mixed> The summary.
	 */
	private function copiedPairs(array $rows, array $run, array $summary): array {
		foreach ($this->pairs(rows: $rows) as $pair) {
			$summary = $this->tally(summary: $summary, outcome: $this->copyPair(pair: $pair, rows: $rows, write: $run['write'], today: $run['today']));
		}

		return $summary;
	}//end copiedPairs()

	/**
	 * The delegations the local matrix grants today, as decidiq would hold them; null when it cannot be read.
	 *
	 * The fallback when decidiq is not installed (Ruben, 10 Dec 2026: decidiq
	 * stays optional, the local matrix stays). The same projection as the copy,
	 * so a mandate narrowed on an axis decidiq lacks grants nothing here either.
	 *
	 * @param string $today Today, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function localDelegations(string $today): ?array {
		$objectService = $this->settingsService->getObjectService();
		$sources       = $this->sources();
		if ($objectService === null || $sources === null) {
			return null;
		}

		try {
			$rows = $this->readLocal(objectService: $objectService, sources: $sources);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq could not read the local mandate matrix: ' . $e->getMessage(), ['app' => 'dossiq']);
			return null;
		}

		return $this->projectedPairs(rows: $rows, today: $today);
	}//end localDelegations()

	/**
	 * Every pair the local rows hold, projected as a decidiq delegation; a pair that does not project is left out.
	 *
	 * @param array<string, mixed> $rows  The local matrix rows.
	 * @param string               $today Today, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function projectedPairs(array $rows, string $today): array {
		$delegations = [];
		foreach ($this->pairs(rows: $rows) as $pair) {
			$delegation = $this->projectPair(pair: $pair, rows: $rows, today: $today);
			if (is_array($delegation) === true) {
				$delegations[] = $delegation;
			}
		}

		return $delegations;
	}//end projectedPairs()

	/**
	 * The configured schema ids of the local matrix, or null when one is missing.
	 *
	 * @return array<string, string>|null
	 */
	private function sources(): ?array {
		$register = (string)$this->settingsService->getConfigValue('register');
		$sources  = ['register' => $register];
		foreach (self::SOURCES as $name => $key) {
			$sources[$name] = (string)$this->settingsService->getConfigValue($key);
		}

		if (in_array('', $sources, true) === true) {
			return null;
		}

		return $sources;
	}//end sources()

	/**
	 * Every row the copy needs, read as the system (occ runs without a user).
	 *
	 * @param object                $objectService The OpenRegister object service.
	 * @param array<string, string> $sources       The register and schema ids.
	 *
	 * @return array<string, mixed> The local rows by kind, the role and decision indexes, and the keys decidiq has.
	 */
	private function read(object $objectService, array $sources): array {
		$rows = $this->readLocal(objectService: $objectService, sources: $sources);
		foreach ($this->search(objectService: $objectService, register: self::TARGET_REGISTER, schema: self::TARGET_SCHEMA) as $delegation) {
			$rows['copied'][(string)($delegation['migratedFromObject'] ?? '')] = true;
		}

		return $rows;
	}//end read()

	/**
	 * The local matrix rows, read as the system, with no keys from decidiq.
	 *
	 * @param object                $objectService The OpenRegister object service.
	 * @param array<string, string> $sources       The register and schema ids.
	 *
	 * @return array<string, mixed> The local rows by kind and the role and decision indexes.
	 */
	private function readLocal(object $objectService, array $sources): array {
		$rows = ['objectService' => $objectService];
		foreach (array_keys(self::SOURCES) as $name) {
			$rows[$name] = $this->search(objectService: $objectService, register: $sources['register'], schema: $sources[$name]);
		}

		$rows['decisionIndex'] = $this->index(rows: $rows['decisions']);
		$rows['roleIndex']     = $this->index(rows: $rows['roles']);
		$rows['copied']        = [];

		return $rows;
	}//end readLocal()

	/**
	 * One schema's rows, read as the system.
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param string|int $register      The register.
	 * @param string|int $schema        The schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function search(object $objectService, string|int $register, string|int $schema): array {
		return $this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn (): array => $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['_limit' => self::READ_LIMIT]
			)
		);
	}//end search()

	/**
	 * Each mandate with each assignment of its role; a mandate nobody holds pairs with null.
	 *
	 * @param array<string, mixed> $rows The rows read.
	 *
	 * @return array<int, array{mandate: array<string, mixed>, assignment: array<string, mixed>|null}>
	 */
	private function pairs(array $rows): array {
		$byRole = [];
		foreach ($rows['assignments'] as $assignment) {
			$byRole[(string)($assignment['roleId'] ?? '')][] = $assignment;
		}

		$pairs = [];
		foreach ($rows['mandates'] as $mandate) {
			$held = ($byRole[(string)($mandate['mandateeRole'] ?? '')] ?? [null]);
			foreach ($held as $assignment) {
				$pairs[] = ['mandate' => $mandate, 'assignment' => $assignment];
			}
		}

		return $pairs;
	}//end pairs()

	/**
	 * Copy one pair: 'copied', 'already', 'failed', or the reason it is skipped.
	 *
	 * @param array{mandate: array<string, mixed>, assignment: array<string, mixed>|null} $pair  The pair.
	 * @param array<string, mixed>                                                        $rows  The rows read.
	 * @param bool                                                                        $write Whether to write.
	 * @param string                                                                      $today Today, Y-m-d.
	 *
	 * @return string
	 */
	private function copyPair(array $pair, array $rows, bool $write, string $today): string {
		$projected = $this->projectPair(pair: $pair, rows: $rows, today: $today);
		if (is_string($projected) === true) {
			return $projected;
		}

		if ($write === false || $this->save(objectService: $rows['objectService'], delegation: $projected) === true) {
			return 'copied';
		}

		return 'failed';
	}//end copyPair()

	/**
	 * The delegation one pair projects to, or the outcome that stops it ('already' or 'skip:<reason>').
	 *
	 * @param array{mandate: array<string, mixed>, assignment: array<string, mixed>|null} $pair  The pair.
	 * @param array<string, mixed>                                                        $rows  The rows read.
	 * @param string                                                                      $today Today, Y-m-d.
	 *
	 * @return array<string, mixed>|string
	 */
	private function projectPair(array $pair, array $rows, string $today): array|string {
		$decision = ($rows['decisionIndex'][(string)($pair['mandate']['mandateDecision'] ?? '')] ?? []);
		$stop     = $this->stopBeforeProjecting(pair: $pair, rows: $rows, decision: $decision);
		if ($stop !== null) {
			return $stop;
		}

		return $this->projected(pair: $pair, rows: $rows, decision: $decision, today: $today);
	}//end projectPair()

	/**
	 * The outcome that stops a pair before it is projected: refused, nobody assigned, or already copied; null to go on.
	 *
	 * @param array{mandate: array<string, mixed>, assignment: array<string, mixed>|null} $pair     The pair.
	 * @param array<string, mixed>                                                        $rows     The rows read.
	 * @param array<string, mixed>                                                        $decision The mandate decision.
	 *
	 * @return string|null
	 */
	private function stopBeforeProjecting(array $pair, array $rows, array $decision): ?string {
		$mandate = $pair['mandate'];
		$refusal = $this->projection->refusal(decision: $decision, mandate: $mandate);
		if ($refusal !== null) {
			return 'skip:' . $refusal;
		}

		if ($pair['assignment'] === null) {
			return 'skip:no one is assigned the mandate\'s role';
		}

		$key = $this->projection->key(mandateId: (string)($mandate['id'] ?? ''), assignmentId: (string)($pair['assignment']['id'] ?? ''));
		if (isset($rows['copied'][$key]) === true) {
			return 'already';
		}

		return null;
	}//end stopBeforeProjecting()

	/**
	 * The delegation a pair projects to, or 'skip:<reason>' when the projection skips it.
	 *
	 * @param array{mandate: array<string, mixed>, assignment: array<string, mixed>|null} $pair     The pair, with its assignment.
	 * @param array<string, mixed>                                                        $rows     The rows read.
	 * @param array<string, mixed>                                                        $decision The mandate decision.
	 * @param string                                                                      $today    Today, Y-m-d.
	 *
	 * @return array<string, mixed>|string
	 */
	private function projected(array $pair, array $rows, array $decision, string $today): array|string {
		$source    = [
			'decision'   => $decision,
			'mandate'    => $pair['mandate'],
			'role'       => ($rows['roleIndex'][(string)($pair['mandate']['mandateeRole'] ?? '')] ?? []),
			'assignment' => $pair['assignment'],
		];
		$projected = $this->projection->project(source: $source, today: $today);
		if (isset($projected['skip']) === true) {
			return 'skip:' . $projected['skip'];
		}

		return $projected['delegation'];
	}//end projected()

	/**
	 * Write one delegation into decidiq's register as the system.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $delegation    The delegation row.
	 *
	 * @return bool True when it was written.
	 */
	private function save(object $objectService, array $delegation): bool {
		try {
			$saved = $this->savedAsSystem(objectService: $objectService, delegation: $delegation);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: could not copy a mandate to decidiq', ['key' => $delegation['migratedFromObject'], 'exception' => $e->getMessage()]);
			return false;
		}

		return $saved !== null;
	}//end save()

	/**
	 * Save the delegation in decidiq's register, as the system where OpenRegister allows it.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $delegation    The delegation to save.
	 *
	 * @return mixed The saved delegation, or null.
	 */
	private function savedAsSystem(object $objectService, array $delegation): mixed {
		return $this->runAsSystemIfAvailable(
			objectService: $objectService,
			operation: fn (): ?array => $this->saveObjectAsArray(
				objectService: $objectService,
				register: self::TARGET_REGISTER,
				schema: self::TARGET_SCHEMA,
				object: $delegation
			)
		);
	}//end savedAsSystem()

	/**
	 * Count one outcome into the summary.
	 *
	 * @param array<string, mixed> $summary The summary so far.
	 * @param string               $outcome The pair's outcome.
	 *
	 * @return array<string, mixed>
	 */
	private function tally(array $summary, string $outcome): array {
		$counter = ['copied' => 'copied', 'already' => 'alreadyThere', 'failed' => 'failed'][$outcome] ?? null;
		if ($counter !== null) {
			$summary[$counter]++;
			return $summary;
		}

		$reason = substr($outcome, strlen('skip:'));
		$summary['skipped'][$reason] = (($summary['skipped'][$reason] ?? 0) + 1);

		return $summary;
	}//end tally()

	/**
	 * Rows by id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function index(array $rows): array {
		$out = [];
		foreach ($rows as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if ($id !== '') {
				$out[$id] = $row;
			}
		}

		return $out;
	}//end index()
}//end class
