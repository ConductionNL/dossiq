<?php

/**
 * The run-state objects that take their fixed inputs at construction.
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

use OCA\Dossiq\Listener\DecisionConcludedRun;
use OCA\Dossiq\Repair\CaseDatingRun;
use OCA\Dossiq\Repair\SlugRename;
use OCA\Dossiq\Service\Actions\ActionMigrationRun;
use OCA\Dossiq\Service\Conversation\MajorCaseRun;
use OCA\Dossiq\Service\Flow\AdoptionRun;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;

/**
 * What a run is handed stays fixed (readonly); what it works out starts empty.
 */
class ConstructedRunStateObjectsTest extends TestCase {

	/**
	 * The action migration run holds its flow service and the existing actions, and is no dry run.
	 *
	 * @return void
	 */
	public function testAnActionMigrationRunIsLiveByDefault(): void {
		$service = new stdClass();
		$run     = new ActionMigrationRun(flowService: $service, existing: ['a' => 1]);

		$this->assertSame($service, $run->flowService);
		$this->assertSame(['a' => 1], $run->existing);
		$this->assertFalse($run->dryRun);
		$this->assertTrue((new ReflectionProperty(ActionMigrationRun::class, 'existing'))->isReadOnly());
	}//end testAnActionMigrationRunIsLiveByDefault()

	/**
	 * An adoption run neither enables nor dry-runs until told to.
	 *
	 * @return void
	 */
	public function testAnAdoptionRunEnablesNothingByDefault(): void {
		$service = new stdClass();
		$run     = new AdoptionRun(flowService: $service, uid: 'admin');

		$this->assertSame($service, $run->flowService);
		$this->assertSame('admin', $run->uid);
		$this->assertFalse($run->enable);
		$this->assertFalse($run->dryRun);
	}//end testAnAdoptionRunEnablesNothingByDefault()

	/**
	 * A major case run knows its case and who declared it, and nothing read yet.
	 *
	 * @return void
	 */
	public function testAMajorCaseRunStartsWithNothingRead(): void {
		$run = new MajorCaseRun(caseId: 'case-1', declaredBy: 'jan');

		$this->assertSame(['case-1', 'jan', [], []], [$run->caseId, $run->declaredBy, $run->case, $run->responders]);
		$this->assertTrue((new ReflectionProperty(MajorCaseRun::class, 'caseId'))->isReadOnly());
		$this->assertTrue((new ReflectionProperty(MajorCaseRun::class, 'declaredBy'))->isReadOnly());
	}//end testAMajorCaseRunStartsWithNothingRead()

	/**
	 * A slug rename knows both slugs and has found neither schema yet.
	 *
	 * @return void
	 */
	public function testASlugRenameStartsWithNeitherSchema(): void {
		$rename = new SlugRename(from: 'supplierInvoice', to: 'caseSupplierInvoice');

		$this->assertSame(['supplierInvoice', 'caseSupplierInvoice', '', null, null], [$rename->from, $rename->to, $rename->with, $rename->old, $rename->new]);
		$this->assertTrue((new ReflectionProperty(SlugRename::class, 'from'))->isReadOnly());
		$this->assertTrue((new ReflectionProperty(SlugRename::class, 'to'))->isReadOnly());
	}//end testASlugRenameStartsWithNeitherSchema()

	/**
	 * A case dating run starts with nothing to do and a zero tally.
	 *
	 * @return void
	 */
	public function testACaseDatingRunStartsWithAZeroTally(): void {
		$service = new stdClass();
		$run     = new CaseDatingRun(objectService: $service, register: 'dossiq');

		$this->assertSame($service, $run->objectService);
		$this->assertSame('dossiq', $run->register);
		$this->assertSame(['', null, []], [$run->schema, $run->now, $run->todo]);
		$this->assertSame(['dated' => 0, 'failed' => 0, 'skipped' => 0], $run->tally);
	}//end testACaseDatingRunStartsWithAZeroTally()

	/**
	 * A concluded-decision run starts empty, with the event and the object service still to be set.
	 *
	 * @return void
	 */
	public function testADecisionConcludedRunStartsEmpty(): void {
		$run = new DecisionConcludedRun();

		$this->assertSame(
			['', '', '', '', '', '', '', null],
			[$run->flowCase, $run->status, $run->decisionId, $run->subjectId, $run->externalRef, $run->caseId, $run->besluitId, $run->decisionRecord]
		);
		$this->assertFalse((new ReflectionProperty(DecisionConcludedRun::class, 'event'))->isInitialized($run));
		$this->assertFalse((new ReflectionProperty(DecisionConcludedRun::class, 'objectService'))->isInitialized($run));
	}//end testADecisionConcludedRunStartsEmpty()
}//end class
