<?php

/**
 * Woo Contract Registrar Test
 *
 * Every Kernel contract the Woo component implements is aliased to its
 * implementation, so other components get the shared instance.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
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

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar;
use OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar;
use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDeliveredSetVerifierInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDeliveredSetWriterInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDossierReturnInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureGatherAddInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureReceivedAnswersInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRecordedDeliveryInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureReportReadLogInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRequestIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSourcesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureThroughputReportInterface;
use OCA\Dossiq\Service\Publication\SourceCollectionReturn;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Disclosure\DisclosureCollection;
use OCA\Dossiq\Disclosure\DisclosureCollectionQueries;
use OCA\Dossiq\Disclosure\DisclosureContractRegistrar;
use OCA\Dossiq\Disclosure\DisclosureDeliveredSetVerifier;
use OCA\Dossiq\Disclosure\DisclosureDeliveredSetWriter;
use OCA\Dossiq\Disclosure\DisclosureGatherAdd;
use OCA\Dossiq\Disclosure\DisclosureReceivedAnswers;
use OCA\Dossiq\Disclosure\DisclosureReportReadLog;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use OCA\Dossiq\Disclosure\DisclosureSearchPlans;
use OCA\Dossiq\Disclosure\DisclosureSources;
use OCA\Dossiq\Disclosure\DisclosureThroughputReport;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureContractRegistrar::class)]
#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\DocumentCollectionContractRegistrar::class)]
#[CoversClass(\OCA\Dossiq\AppInfo\Registrar\DocumentDeliveryContractRegistrar::class)]
class DisclosureContractRegistrarTest extends TestCase {

	/**
	 * The aliases in the order they are registered: intake and reports, then
	 * gathering the documents, then delivering them.
	 *
	 * @var array<int, array{0: string, 1: class-string}>
	 */
	private const EXPECTED = [
		[DisclosureReportReadLogInterface::class, DisclosureReportReadLog::class],
		[DisclosureRequestIntakeInterface::class, RequestCaseIntake::class],
		[DisclosureContractRegistrar::FORMER_INTAKE_NAME, RequestCaseIntake::class],
		[DisclosureThroughputReportInterface::class, DisclosureThroughputReport::class],
		[DisclosureCaseDocumentsInterface::class, DisclosureCaseDocuments::class],
		[DisclosureCollectionInterface::class, DisclosureCollection::class],
		[DisclosureCollectionQueriesInterface::class, DisclosureCollectionQueries::class],
		[DisclosureGatherAddInterface::class, DisclosureGatherAdd::class],
		[DisclosureSearchPlansInterface::class, DisclosureSearchPlans::class],
		[DisclosureSourcesInterface::class, DisclosureSources::class],
		[DisclosureDeliveredSetVerifierInterface::class, DisclosureDeliveredSetVerifier::class],
		[DisclosureDeliveredSetWriterInterface::class, DisclosureDeliveredSetWriter::class],
		[DisclosureDossierReturnInterface::class, SourceCollectionReturn::class],
		[DisclosureReceivedAnswersInterface::class, DisclosureReceivedAnswers::class],
		[DisclosureRecordedDeliveryInterface::class, DisclosureDeliveredSetWriter::class],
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
	 * The component's own registrar binds the intake, the intake's former service name and the two reports, in order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheComponentRegistrarBindsTheIntakeAndTheReports(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 0, length: 4),
			actual: $this->aliasesOf(registrar: new DisclosureContractRegistrar(), expected: 4)
		);
	}//end testTheComponentRegistrarBindsTheIntakeAndTheReports()

	/**
	 * The collection registrar binds only the six contracts for gathering documents.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheCollectionRegistrarBindsOnlyItsSix(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 4, length: 6),
			actual: $this->aliasesOf(registrar: new DocumentCollectionContractRegistrar(), expected: 6)
		);
	}//end testTheCollectionRegistrarBindsOnlyItsSix()

	/**
	 * The delivery registrar binds only the five contracts for delivering them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheDeliveryRegistrarBindsOnlyItsFive(): void {
		self::assertSame(
			expected: array_slice(array: self::EXPECTED, offset: 10),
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
			if ($contract === DisclosureContractRegistrar::FORMER_INTAKE_NAME) {
				// A former service name kept for old callers, not a contract.
				continue;
			}

			self::assertTrue(
				condition: is_subclass_of(object_or_class: $implementation, class: $contract),
				message: $implementation . ' implements ' . $contract
			);
		}
	}//end testEachImplementationFulfilsItsContract()
}//end class
