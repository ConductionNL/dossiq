<?php

/**
 * Audit packet builder test
 *
 * The audit packet of a beschikking is a ZIP with the decision (its BSN
 * masked to the last three digits), the state machine log of that decision,
 * the signing validation report and a manifest, plus a SHA-256 digest of
 * that content. A log that cannot be read leaves an empty log, not a failed
 * export.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use ZipArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../../Support/function-shadows.php';

#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class AuditPacketBuilderZipTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * A register with two log rows for the decision and one for another.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register = new InMemoryRegister();
		$this->register->seed(schema: 'stateMachineLog', uuid: 'log-1', row: ['decisionId' => 'dec-1', 'to' => 'concept']);
		$this->register->seed(schema: 'stateMachineLog', uuid: 'log-2', row: ['decisionId' => 'dec-1', 'to' => 'ondertekend']);
		$this->register->seed(schema: 'stateMachineLog', uuid: 'log-3', row: ['decisionId' => 'dec-2', 'to' => 'concept']);
	}//end setUp()

	/**
	 * The builder over the register, with the given log schema.
	 *
	 * @param string               $logSchema The state machine log schema.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return AuditPacketBuilder
	 */
	private function builder(string $logSchema = 'stateMachineLog', ?LoggerInterface $logger = null): AuditPacketBuilder {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'state_machine_log_schema' => $logSchema][$key] ?? ''
		);

		return new AuditPacketBuilder($settings, ($logger ?? new NullLogger()));
	}//end builder()

	/**
	 * The entries of a ZIP, by name.
	 *
	 * @param string $bytes The ZIP.
	 *
	 * @return array<string, string>
	 */
	private function entries(string $bytes): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'audit-test');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$entries = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);
			$entries[$name] = (string)$zip->getFromName($name);
		}

		$zip->close();
		unlink($path);
		return $entries;
	}//end entries()

	/**
	 * The packet holds the masked decision, its own log, the report and the manifest, and a digest.
	 *
	 * @return void
	 */
	public function testThePacketHoldsTheMaskedDecisionItsLogAndTheReport(): void {
		$decision = ['reference' => 'B-2026-1', 'addressee' => ['bsn' => '999993653', 'name' => 'J. Jansen'], 'signature' => ['validationRapportId' => 'rap-7']];
		$entries = $this->entries($this->builder()->build('dec-1', $decision));

		$this->assertSame(
			['beschikking.json', 'state-machine-log.json', 'validatierapport.json', 'manifest.json', 'signature.p7s.txt'],
			array_keys($entries)
		);
		$this->assertSame(
			['reference' => 'B-2026-1', 'addressee' => ['bsn' => '******653', 'name' => 'J. Jansen'], 'signature' => ['validationRapportId' => 'rap-7']],
			json_decode($entries['beschikking.json'], true)
		);
		$this->assertStringNotContainsString('999993653', implode('', $entries));
		$this->assertSame(['concept', 'ondertekend'], array_column(json_decode($entries['state-machine-log.json'], true), 'to'));
		// Filinq publishes no validation report, so the packet says so (signing-through-filinq).
		$report = json_decode($entries['validatierapport.json'], true);
		$this->assertFalse($report['available']);
		$this->assertSame('rap-7', $report['validationRapportId']);

		$manifest = json_decode($entries['manifest.json'], true);
		$this->assertSame('dec-1', $manifest['decisionId']);
		$this->assertSame('B-2026-1', $manifest['reference']);
		$this->assertSame(['beschikking.json', 'state-machine-log.json', 'validatierapport.json', 'manifest.json'], $manifest['inhoud']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $manifest['gegenereerdOp']));
		$this->assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/', $entries['signature.p7s.txt']);
	}//end testThePacketHoldsTheMaskedDecisionItsLogAndTheReport()

	/**
	 * Without a signature there is no report; a short BSN is fully masked.
	 *
	 * @return void
	 */
	public function testNoReportIdFetchesNoReportAndAShortBsnIsHidden(): void {
		$entries = $this->entries($this->builder()->build('dec-1', ['addressee' => ['bsn' => '123']]));

		$this->assertSame([], json_decode($entries['validatierapport.json'], true));
		$this->assertSame(['addressee' => ['bsn' => '***']], json_decode($entries['beschikking.json'], true));
	}//end testNoReportIdFetchesNoReportAndAShortBsnIsHidden()

	/**
	 * A log that cannot be read, or is not configured, is an empty log.
	 *
	 * @return void
	 */
	public function testAnUnreadableLogIsAnEmptyLog(): void {
		$this->register->missingSchemas = ['stateMachineLog'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('DecisionLifecycleService: findStateMachineLogs failed');

		$entries = $this->entries($this->builder('stateMachineLog', $logger)->build('dec-1', []));
		$this->assertSame([], json_decode($entries['state-machine-log.json'], true));

		$entries = $this->entries($this->builder('')->build('dec-1', []));
		$this->assertSame([], json_decode($entries['state-machine-log.json'], true));
	}//end testAnUnreadableLogIsAnEmptyLog()

	/**
	 * What building the packet throws while $function answers as $impl.
	 *
	 * @param string   $function The global function overridden.
	 * @param callable $impl     What answers instead.
	 *
	 * @return string The exception message, or '' when nothing was thrown.
	 */
	private function failureWith(string $function, callable $impl): string {
		$builder = $this->builder();
		try {
			FunctionShadow::with($function, $impl, static fn (): string => $builder->build('dec-1', ['reference' => 'B-2026-1']));
		} catch (RuntimeException $e) {
			return $e->getMessage();
		}

		return '';
	}//end failureWith()

	/**
	 * Every step of writing the ZIP that fails is named, rather than answering an empty or partial packet.
	 *
	 * @return void
	 */
	public function testAZipThatCannotBeWrittenIsNamed(): void {
		$this->assertSame('zip_unavailable', $this->failureWith('class_exists', static fn (string $class): bool => $class !== ZipArchive::class && \class_exists($class)));
		$this->assertSame('zip_tempfile_failed', $this->failureWith('tempnam', static fn (string $dir, string $prefix): false => false));
		$this->assertSame('zip_open_failed', $this->failureWith('tempnam', static fn (string $dir, string $prefix): string => $dir));

		$read = [];
		$this->assertSame(
			'zip_read_failed',
			$this->failureWith(
				'file_get_contents',
				static function (string $path) use (&$read): false {
					$read[] = $path;
					return false;
				}
			)
		);
		$this->assertCount(1, $read);
		$this->assertFileDoesNotExist($read[0]);
	}//end testAZipThatCannotBeWrittenIsNamed()
}//end class
