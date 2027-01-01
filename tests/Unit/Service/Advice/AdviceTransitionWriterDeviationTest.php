<?php

/**
 * Unit tests for the trail entry of a council deviation from an advice.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceTransitionWriter;
use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Audit\StatutoryEntryTags;
use OCA\Dossiq\Service\InternalWriteMarker;
use PHPUnit\Framework\TestCase;

/**
 * A recorded deviation lands in the audit trail of the advice request with its decision, its reasoning and the referral tag.
 *
 * @covers \OCA\Dossiq\Service\Advice\AdviceTransitionWriter::recordDeviation
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class AdviceTransitionWriterDeviationTest extends TestCase {

	/**
	 * The deviation is written as a council-deviation-recorded entry on the request, tagged as a referral.
	 *
	 * @return void
	 */
	public function testADeviationIsRecordedOnTheRequest(): void {
		$trail = $this->createMock(RecordEntryTrail::class);
		$trail->expects($this->once())->method('record')->with(
			['register' => 'reg', 'schema' => 'advice-schema', 'objectUuid' => 'req-1'],
			'council-deviation-recorded',
			['decision' => 'rejected', 'motivatie' => 'The advice misses the Woo ground.'],
			StatutoryEntryTags::TAG_BAC_REFERRAL
		);
		$writer = new AdviceTransitionWriter($trail, $this->createMock(InternalWriteMarker::class));

		$writer->recordDeviation(
			['register' => 'reg', 'schema' => 'advice-schema'],
			['request' => 'req-1', 'decision' => 'rejected', 'motivatie' => 'The advice misses the Woo ground.']
		);
	}//end testADeviationIsRecordedOnTheRequest()
}//end class
