<?php

/**
 * The parameter objects that carry one run's working state start empty.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

/**
 * These final classes hold only public properties: a service fills one per
 * run (a tally, a stamp, a search) instead of passing long argument lists.
 * The callers read the defaults as "nothing yet", so a changed default
 * changes what an empty run reports. Properties the caller must set first
 * (a service, a file node) have no default and stay uninitialised.
 */
class RunStateObjectsTest extends TestCase {

	/**
	 * Marks a property with no default.
	 *
	 * @var string
	 */
	private const UNSET = "\0unset";

	/**
	 * Every run-state class with the default of each of its properties.
	 *
	 * @return array<string, array{0: class-string, 1: array<string, mixed>}>
	 */
	public static function runStateProvider(): array {
		return [
			'SavedMailRead' => [
				\OCA\Dossiq\Controller\SavedMailRead::class,
				[
					'caseId' => '',
					'fileId' => 0,
					'node' => self::UNSET,
				],
			],
			'TransitionTally' => [
				\OCA\Dossiq\Service\ProcessMining\TransitionTally::class,
				[
					'matrix' => [],
					'totalCount' => 0,
					'reworkSum' => 0,
				],
			],
			'CapacityStamp' => [
				\OCA\Dossiq\Service\CapacityStamp::class,
				[
					'caseId' => '',
					'actorId' => '',
					'action' => '',
					'absentee' => '',
				],
			],
			'EscalationSearch' => [
				\OCA\Dossiq\Service\EscalationSearch::class,
				[
					'objectService' => self::UNSET,
					'register' => '',
					'mandateSchema' => '',
					'assignmentSchema' => '',
				],
			],
			'CallRouting' => [
				\OCA\Dossiq\Service\Kcc\CallRouting::class,
				[
					'vaardigheid' => '',
					'candidates' => [],
					'overflowWachttijd' => 0,
					'maxQueueLengte' => 0,
				],
			],
			'ProposalReview' => [
				\OCA\Dossiq\Service\ProposalReview::class,
				[
					'caseId' => '',
					'documentRef' => '',
					'reviewerId' => '',
					'proposal' => [],
				],
			],
			'InspectionCarryOverRun' => [
				\OCA\Dossiq\Service\Inspection\InspectionCarryOverRun::class,
				[
					'schema' => '',
					'object' => [],
					'template' => NULL,
					'answers' => [],
					'snapshot' => [],
				],
			],
			'ForfeitInvoiceRun' => [
				\OCA\Dossiq\Service\Money\ForfeitInvoiceRun::class,
				[
					'action' => [],
					'caseId' => '',
					'openCase' => [],
					'caseType' => [],
					'payer' => NULL,
				],
			],
			'RoleRoutingRun' => [
				\OCA\Dossiq\Service\RoleRoutingRun::class,
				[
					'strategy' => '',
					'rule' => [],
					'case' => [],
					'caseId' => '',
					'roles' => [],
				],
			],
			'AwbScanRun' => [
				\OCA\Dossiq\Command\Backfill\AwbScanRun::class,
				[
					'objectService' => self::UNSET,
					'includeDeleted' => self::UNSET,
					'output' => self::UNSET,
					'closed' => [],
					'schema' => '',
					'candidates' => [],
				],
			],
			'ShippedAdoption' => [
				\OCA\Dossiq\Controller\ShippedAdoption::class,
				[
					'schema' => '',
					'objectsKey' => '',
					'id' => '',
					'set' => '',
					'newShipped' => [],
					'overLocalChange' => false,
				],
			],
			'MandateCheck' => [
				\OCA\Dossiq\Service\MandateCheck::class,
				[
					'userId' => '',
					'decisionType' => '',
					'caseId' => '',
					'caseProperties' => [],
					'decisionDate' => self::UNSET,
					'relation' => [],
				],
			],
			'MandateImportTally' => [
				\OCA\Dossiq\Service\MandateImportTally::class,
				[
					'decisionId' => '',
					'prior' => [],
					'newCount' => 0,
					'changedCount' => 0,
					'unchangedCount' => 0,
					'diff' => [],
				],
			],
			'CreateTaskRun' => [
				\OCA\Dossiq\Service\Mcp\CreateTaskRun::class,
				[
					'user' => NULL,
					'caseId' => '',
					'title' => '',
					'leadTimeDays' => 0,
					'for' => 'handler',
					'openCase' => NULL,
				],
			],
			'NoticeRegistration' => [
				\OCA\Dossiq\Service\Money\NoticeRegistration::class,
				[
					'termInstanceId' => '',
					'instance' => [],
					'receiptDate' => self::UNSET,
					'channel' => '',
					'documentLink' => '',
					'sender' => '',
				],
			],
			'SpanProposalRequest' => [
				\OCA\Dossiq\Service\SpanProposalRequest::class,
				[
					'caseId' => '',
					'documentRef' => '',
					'userId' => '',
					'textLength' => 0,
					'ruleSpanCount' => 0,
					'responseTimeMs' => 0,
				],
			],
			'LedgerStamp' => [
				\OCA\Dossiq\Service\Starter\LedgerStamp::class,
				[
					'set' => '',
					'version' => '',
					'targetSchema' => '',
					'targetObject' => '',
					'object' => [],
					'shipped' => NULL,
				],
			],
			'KpiRun' => [
				\OCA\Dossiq\Service\KpiRun::class,
				[
					'ids' => [],
					'userId' => '',
					'now' => self::UNSET,
					'today' => '',
					'monthStart' => '',
					'monthEnd' => '',
					'closed' => [],
					'openCases' => [],
				],
			],
		];
	}//end runStateProvider()

	/**
	 * A fresh object holds exactly the declared defaults, and no more properties.
	 *
	 * @param class-string         $class    The class.
	 * @param array<string, mixed> $defaults Property name to default.
	 *
	 * @return void
	 */
	#[DataProvider('runStateProvider')]
	public function testAFreshObjectHoldsItsDefaults(string $class, array $defaults): void {
		$reflection = new ReflectionClass($class);
		$this->assertTrue($reflection->isFinal(), $class . ' is final');
		$this->assertSame([], $reflection->getMethods(), $class . ' carries state, not behaviour');

		$object = new $class();
		$actual = [];
		foreach ($reflection->getProperties() as $property) {
			$this->assertTrue($property->isPublic(), $class . '::$' . $property->getName() . ' is public');
			$actual[$property->getName()] = self::UNSET;
			if ($property->isInitialized($object) === true) {
				$actual[$property->getName()] = $property->getValue($object);
			}
		}

		$this->assertSame($defaults, $actual);
	}//end testAFreshObjectHoldsItsDefaults()

	/**
	 * Two objects share no state: what one run writes, another does not see.
	 *
	 * @param class-string         $class    The class.
	 * @param array<string, mixed> $defaults Property name to default.
	 *
	 * @return void
	 */
	#[DataProvider('runStateProvider')]
	public function testTwoRunsShareNoState(string $class, array $defaults): void {
		$first  = new $class();
		$second = new $class();
		$this->assertNotSame($first, $second);

		foreach ($defaults as $name => $default) {
			if (is_array($default) === true) {
				$first->$name[] = new stdClass();
				$this->assertSame($default, $second->$name, $class . '::$' . $name . ' is not shared');
			}
		}
	}//end testTwoRunsShareNoState()
}//end class
