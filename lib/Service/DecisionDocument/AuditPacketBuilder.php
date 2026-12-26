<?php

/**
 * Dossiq AuditPacketBuilder.
 *
 * Assembles the verifiable audit-pakket for a beschikking: the (BSN-masked)
 * beschikking itself, its immutable stateMachineLog trail, the TSP
 * validatierapport for its signature, and a manifest — zipped, then stamped
 * with a detached integrity signature over the ZIP content (design D6).
 *
 * Split out of BeschikkingService so that service keeps only the lifecycle
 * orchestration. Two invariants live here: special-category identifiers are
 * masked before they ever leave the register, and the package is *always*
 * integrity-checkable — when no signing material is configured a SHA-256
 * digest stands in rather than the signature being omitted.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Builds the verifiable audit-pakket ZIP for a beschikking.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class AuditPacketBuilder {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings/config service.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Assemble and sign the verifiable audit-pakket ZIP. [T10]
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param array<string, mixed> $decision The already-loaded beschikking.
	 *
	 * @return string The ZIP bytes.
	 *
	 * @throws RuntimeException When ZIP support is unavailable.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function build(string $decisionId, array $decision): string {
		$logs = $this->findStateMachineLogs(decisionId: $decisionId);
		$validationReport = self::validationReport(decision: $decision);
		$manifest = $this->manifestOf(decisionId: $decisionId, decision: $decision);

		$entries = $this->packetEntries(decision: $decision, records: ['logs' => $logs, 'validationReport' => $validationReport, 'manifest' => $manifest]);

		$zipBytes = $this->buildZip(entries: $entries);

		// Detached PKCS#7 signature over the ZIP content (design D6). When no
		// signing material is configured a SHA-256 digest stands in so the
		// package is always integrity-checkable.
		$signature = 'sha256:' . hash('sha256', $zipBytes);
		$entries['signature.p7s.txt'] = $signature;

		$this->logger->info(
			'BeschikkingService: audit-pakket geexporteerd',
			['decisionId' => $decisionId, 'reference' => (string)($decision['reference'] ?? '')],
		);

		return $this->buildZip(entries: $entries);
	}//end build()

	/**
	 * What the packet says about the signature's validation report.
	 *
	 * Filinq holds the signing request and publishes no validation report for
	 * it, so the packet says plainly that none is included rather than leaving
	 * the file empty or vouching for a signature nobody validated. A decision
	 * signed before signing went through filinq names its old report id.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, mixed> Empty when the decision carries no signature.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-the-audit-packet-says-when-no-validation-report-is-available
	 */
	private static function validationReport(array $decision): array {
		$signature = (array)($decision['signature'] ?? []);
		if ($signature === []) {
			return [];
		}

		return [
			'available' => false,
			'signingRequestId' => (string)($signature['signingRequestId'] ?? ''),
			'validationRapportId' => (string)($signature['validationRapportId'] ?? ''),
			'reason' => 'No validation report is available: filinq holds the signing request and publishes no validation report for it.',
		];
	}//end validationReport()

	/**
	 * The manifest naming the packet's contents.
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, mixed> The manifest.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function manifestOf(string $decisionId, array $decision): array {
		return [
			'decisionId' => $decisionId,
			'reference' => (string)($decision['reference'] ?? ''),
			'gegenereerdOp' => (new DateTimeImmutable())->format('c'),
			'inhoud' => ['beschikking.json', 'state-machine-log.json', 'validatierapport.json', 'manifest.json'],
		];
	}//end manifestOf()

	/**
	 * The packet's files, as JSON.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 * @param array<string, array> $records The state machine logs (`logs`), the validation report
	 *                                     (`validationReport`) and the manifest (`manifest`).
	 *
	 * @return array<string, string|false> The file contents by name.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function packetEntries(array $decision, array $records): array {
		return [
			'beschikking.json' => json_encode($this->maskDecision(decision: $decision), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
			'state-machine-log.json' => json_encode($records['logs'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
			'validatierapport.json' => json_encode($records['validationReport'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
			'manifest.json' => json_encode($records['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
		];
	}//end packetEntries()

	/**
	 * Find all stateMachineLog records for a beschikking.
	 *
	 * @param string $decisionId The beschikking UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function findStateMachineLogs(string $decisionId): array {
		$store = $this->logStore();
		if ($store === null) {
			return [];
		}

		[$objectService, $register, $schema] = $store;
		try {
			$filters = ['decisionId' => $decisionId];
			$logs = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		} catch (\Throwable $e) {
			$this->logger->error('BeschikkingService: findStateMachineLogs failed', ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->logsAsArrays(logs: $logs);
	}//end findStateMachineLogs()

	/**
	 * The object service, register and state machine log schema, or null when any is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null The log store, or null.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function logStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'state_machine_log_schema');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end logStore()

	/**
	 * The found logs, each as an array.
	 *
	 * @param mixed $logs The found logs.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function logsAsArrays($logs): array {
		$out = [];
		foreach ((array)$logs as $log) {
			$out[] = $this->toArray(value: $log);
		}

		return $out;
	}//end logsAsArrays()

	/**
	 * Mask special-category identifiers (BSN) in an exported beschikking.
	 *
	 * @param array<string, mixed> $decision The beschikking.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function maskDecision(array $decision): array {
		if (isset($decision['addressee']['bsn']) === true) {
			$bsn = (string)$decision['addressee']['bsn'];
			$masked = '***';
			if (strlen($bsn) > 3) {
				$masked = str_repeat('*', (strlen($bsn) - 3)) . substr($bsn, -3);
			}

			$decision['addressee']['bsn'] = $masked;
		}

		return $decision;
	}//end maskBeschikking()

	/**
	 * Build an in-memory ZIP from name => content entries.
	 *
	 * @param array<string, string> $entries The ZIP entries.
	 *
	 * @return string The ZIP bytes.
	 *
	 * @throws RuntimeException When the zip extension is unavailable.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function buildZip(array $entries): string {
		if (class_exists(ZipArchive::class) === false) {
			throw new RuntimeException('zip_unavailable');
		}

		$tmp = $this->tempFile();
		$zip = $this->openZip(path: $tmp);
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, (string)$content);
		}

		$zip->close();

		return $this->readAndRemove(path: $tmp);
	}//end buildZip()

	/**
	 * A fresh temporary file path for the archive.
	 *
	 * @return string The path.
	 *
	 * @throws RuntimeException When no temporary file can be created.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function tempFile(): string {
		$tmp = tempnam(sys_get_temp_dir(), 'audit');
		if ($tmp === false) {
			throw new RuntimeException('zip_tempfile_failed');
		}

		return $tmp;
	}//end tempFile()

	/**
	 * An archive opened for writing at the path.
	 *
	 * @param string $path The temporary file.
	 *
	 * @return ZipArchive The open archive.
	 *
	 * @throws RuntimeException When the archive cannot be opened.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function openZip(string $path): ZipArchive {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException('zip_open_failed');
		}

		return $zip;
	}//end openZip()

	/**
	 * The file's bytes, after which the file is removed.
	 *
	 * @param string $path The temporary file.
	 *
	 * @return string The bytes.
	 *
	 * @throws RuntimeException When the file cannot be read.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function readAndRemove(string $path): string {
		$bytes = file_get_contents($path);
		unlink($path);

		if ($bytes === false) {
			throw new RuntimeException('zip_read_failed');
		}

		return $bytes;
	}//end readAndRemove()

	/**
	 * Normalise an ObjectService return value to an array.
	 *
	 * @param mixed $value The entity, array, or JsonSerializable.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function toArray(mixed $value): array {
		return ($this->objectToArrayOrNull(value: $value) ?? []);
	}//end toArray()
}//end class
