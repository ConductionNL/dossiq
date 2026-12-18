<?php

/**
 * Unit tests for the answer of a zaak-document join (method-decomposition 8gs).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcJoinAnswer;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * A join answers with its fixed relation display, and a created one with the rules' registratiedatum.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcJoinAnswerTest extends TestCase {

	/**
	 * An updated join's answer gains the relation display; an answer that is no array is left as it is.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testAnUpdatedJoinAnswersWithItsRelationDisplay(): void {
		$answer = new ZrcJoinAnswer();

		$updated = $answer->enrichZioJsonResponse(response: new JSONResponse(data: ['url' => 'https://h/zio/1', 'aardRelatieWeergave' => 'sent']));
		$this->assertSame(
			expected: ['url' => 'https://h/zio/1', 'aardRelatieWeergave' => 'Hoort bij, omgekeerd: kent'],
			actual: $updated->getData()
		);

		$this->assertSame(expected: 'plain', actual: $answer->enrichZioJsonResponse(response: new JSONResponse(data: 'plain'))->getData());
	}//end testAnUpdatedJoinAnswersWithItsRelationDisplay()

	/**
	 * A created join answers with the relation display and the rules' registratiedatum, unless it carries one.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testACreatedJoinAnswersWithTheRulesRegistrationDate(): void {
		$answer = new ZrcJoinAnswer();

		$this->assertSame(
			expected: ['aardRelatieWeergave' => 'Hoort bij, omgekeerd: kent', 'registratiedatum' => '2026-01-01'],
			actual: $answer->enrichZioResponse(mapped: [], body: ['registrationDate' => '2026-01-01'])
		);
		$this->assertSame(
			expected: ['registratiedatum' => 'kept', 'aardRelatieWeergave' => 'Hoort bij, omgekeerd: kent'],
			actual: $answer->enrichZioResponse(mapped: ['registratiedatum' => 'kept'], body: ['registrationDate' => 'other'])
		);
		$this->assertSame(
			expected: ['aardRelatieWeergave' => 'Hoort bij, omgekeerd: kent'],
			actual: $answer->enrichZioResponse(mapped: [], body: [])
		);
	}//end testACreatedJoinAnswersWithTheRulesRegistrationDate()
}//end class
