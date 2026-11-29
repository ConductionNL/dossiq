<?php

/**
 * Woo Contract Registrar Test
 *
 * Every Kernel contract the Woo component implements is aliased to its
 * implementation, so other components get the shared instance.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Woo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Woo;

use OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar;
use OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar;
use OCA\Dossiq\Kernel\Contracts\WooCaseDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\WooCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\WooCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\WooDeliveredSetVerifierInterface;
use OCA\Dossiq\Kernel\Contracts\WooDeliveredSetWriterInterface;
use OCA\Dossiq\Kernel\Contracts\WooDossierReturnInterface;
use OCA\Dossiq\Kernel\Contracts\WooGatherAddInterface;
use OCA\Dossiq\Kernel\Contracts\WooReceivedAnswersInterface;
use OCA\Dossiq\Kernel\Contracts\WooRecordedDeliveryInterface;
use OCA\Dossiq\Kernel\Contracts\WooReportReadLogInterface;
use OCA\Dossiq\Kernel\Contracts\WooRequestIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\WooSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\WooSourcesInterface;
use OCA\Dossiq\Kernel\Contracts\WooThroughputReportInterface;
use OCA\Dossiq\Service\Publication\SourceCollectionReturn;
use OCA\Dossiq\Woo\WooCaseDocuments;
use OCA\Dossiq\Woo\WooCollection;
use OCA\Dossiq\Woo\WooCollectionQueries;
use OCA\Dossiq\Woo\WooContractRegistrar;
use OCA\Dossiq\Woo\WooDeliveredSetVerifier;
use OCA\Dossiq\Woo\WooDeliveredSetWriter;
use OCA\Dossiq\Woo\WooGatherAdd;
use OCA\Dossiq\Woo\WooReceivedAnswers;
use OCA\Dossiq\Woo\WooReportReadLog;
use OCA\Dossiq\Woo\WooRequestIntake;
use OCA\Dossiq\Woo\WooSearchPlans;
use OCA\Dossiq\Woo\WooSources;
use OCA\Dossiq\Woo\WooThroughputReport;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Woo\WooContractRegistrar
 * @covers \OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar
 * @covers \OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar
 */
class WooContractRegistrarTest extends TestCase {

	/**
	 * The aliases in the order they are registered: intake and reports, then
	 * gathering the documents, then delivering them.
	 *
	 * @var array<int, array{0: class-string, 1: class-string}>
	 */
	private const EXPECTED = [
		[WooReportReadLogInterface::class, WooReportReadLog::class],
		[WooRequestIntakeInterface::class, WooRequestIntake::class],
		[WooThroughputReportInterface::class, WooThroughputReport::class],
		[WooCaseDocumentsInterface::class, WooCaseDocuments::class],
		[WooCollectionInterface::class, WooCollection::class],
		[WooCollectionQueriesInterface::class, WooCollectionQueries::class],
		[WooGatherAddInterface::class, WooGatherAdd::class],
		[WooSearchPlansInterface::class, WooSearchPlans::class],
		[WooSourcesInterface::class, WooSources::class],
		[WooDeliveredSetVerifierInterface::class, WooDeliveredSetVerifier::class],
		[WooDeliveredSetWriterInterface::class, WooDeliveredSetWriter::class],
		[WooDossierReturnInterface::class, SourceCollectionReturn::class],
		[WooReceivedAnswersInterface::class, WooReceivedAnswers::class],
		[WooRecordedDeliveryInterface::class, WooDeliveredSetWriter::class],
	];

	/**
	 * Run a registrar over a context that records every alias.
	 *
	 * @param object $registrar The registrar under test.
	 * @param int    $expected  How many aliases it must register.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function aliasesOf(object $registrar, int $expected): array {
		$aliases = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects(self::exactly(count: $expected))->method(constraint: 'registerServiceAlias')->willReturnCallback(
			callback: static function (string $alias, string $target) use (&$aliases): void {
				$aliases[] = [$alias, $target];
			}
		);
		$context->expects(self::never())->method(constraint: 'registerService');

		$registrar->register(context: $context);

		return $aliases;
	}//end aliasesOf()

	/**
	 * The component's own registrar binds the intake and the two reports, in order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheComponentRegistrarBindsTheIntakeAndTheReports(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 0, length: 3),
			actual: $this->aliasesOf(registrar: new WooContractRegistrar(), expected: 3)
		);
	}//end testTheComponentRegistrarBindsTheIntakeAndTheReports()

	/**
	 * The collection registrar binds only the six contracts for gathering documents.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheCollectionRegistrarBindsOnlyItsSix(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 3, length: 6),
			actual: $this->aliasesOf(registrar: new DocumentCollectionContractRegistrar(), expected: 6)
		);
	}//end testTheCollectionRegistrarBindsOnlyItsSix()

	/**
	 * The delivery registrar binds only the five contracts for delivering them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testTheDeliveryRegistrarBindsOnlyItsFive(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 9),
			actual: $this->aliasesOf(registrar: new DocumentDeliveryContractRegistrar(), expected: 5)
		);
	}//end testTheDeliveryRegistrarBindsOnlyItsFive()

	/**
	 * Each aliased implementation implements the contract it is bound to.
	 *
	 * @return void
	 */
	public function testEachImplementationFulfilsItsContract(): void {
		foreach (self::EXPECTED as [$contract, $implementation]) {
			self::assertTrue(
				condition: is_subclass_of(object_or_class: $implementation, class: $contract),
				message: $implementation . ' implements ' . $contract
			);
		}
	}//end testEachImplementationFulfilsItsContract()
}//end class
