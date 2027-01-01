<?php

/**
 * The metadata normaliser keeps a document's direction, keywords and editable fields to what the register accepts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\InformatieobjectMetadataNormaliser;
use PHPUnit\Framework\TestCase;

class InformatieobjectMetadataNormaliserTest extends TestCase {

	public function testAKnownDirectionIsKeptTrimmed(): void {
		$normaliser = new InformatieobjectMetadataNormaliser();

		$this->assertSame('incoming', $normaliser->direction(' incoming '));
		$this->assertSame('outgoing', $normaliser->direction('outgoing'));
	}

	public function testAnythingElseBecomesInternal(): void {
		$normaliser = new InformatieobjectMetadataNormaliser();

		$this->assertSame('internal', $normaliser->direction('sideways'));
		$this->assertSame('internal', $normaliser->direction(null));
		$this->assertSame('internal', $normaliser->direction(['incoming']));
	}

	public function testKeywordsAreTrimmedDeduplicatedAndCutToTheLimit(): void {
		$long = str_repeat('é', 70);

		$keywords = (new InformatieobjectMetadataNormaliser())->keywords([' woo ', 'woo', 42, '', '   ', $long, ['x'], null]);

		$this->assertSame(['woo', '42', str_repeat('é', 64)], $keywords);
	}

	public function testAValueThatIsNotAListGivesNoKeywords(): void {
		$this->assertSame([], (new InformatieobjectMetadataNormaliser())->keywords('woo'));
	}

	public function testOnlyTheEditableFieldsPassAndTheNormalisedOnesAreCleaned(): void {
		$fields = (new InformatieobjectMetadataNormaliser())->editableFields([
			'title' => 'Besluit',
			'direction' => 'sideways',
			'keywords' => ['a', 'a'],
			'owner' => 'mallory',
			'description' => null,
		]);

		$this->assertSame(
			['title' => 'Besluit', 'description' => null, 'direction' => 'internal', 'keywords' => ['a']],
			$fields
		);
	}
}
