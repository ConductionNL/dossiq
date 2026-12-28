<?php

/**
 * Unit tests for FindingLetter.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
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

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use DateTime;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentGenerationServiceInterface;
use OCA\Dossiq\Service\Actions\ActionResult;
use OCA\Dossiq\Service\Finding\FindingLetter;
use OCA\Dossiq\Service\Finding\FindingOnCase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The letter a case type declares for an approved finding is rendered from
 * the case and the finding, and filed on the case once.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Actions\ActionResult::class)]
class FindingLetterTest extends TestCase {

	/**
	 * The complaint type's letter, as the register declares it.
	 */
	private const LETTER = [
		'template' => ['slug' => 'antwoord-op-klacht', 'namespace' => 'dossiq'],
		'block' => 'complaint',
		'fields' => [
			'number' => ['identifier'],
			'subject' => ['klachtOnderwerp', 'title'],
			'receivedAt' => ['receivedAt', 'startDate'],
			'complainantName' => ['initiatorDisplayName', 'klager'],
		],
	];

	/**
	 * The finding with its case and type.
	 *
	 * @var FindingOnCase&MockObject
	 */
	private FindingOnCase&MockObject $findings;

	/**
	 * Asks Filinq for the letter.
	 *
	 * @var CaseDocumentGenerationServiceInterface&MockObject
	 */
	private CaseDocumentGenerationServiceInterface&MockObject $documents;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->findings  = $this->createMock(originalClassName: FindingOnCase::class);
		$this->findings->method('approvingRole')->willReturnCallback(
			static fn (array $caseType): string => trim((string)(((array)($caseType['findingApproval'] ?? []))['genericRole'] ?? ''))
		);
		$this->documents = $this->createMock(originalClassName: CaseDocumentGenerationServiceInterface::class);
	}

	/**
	 * The letter writer over the mocks.
	 *
	 * @return FindingLetter
	 */
	private function letter(): FindingLetter {
		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-12-07T08:00:00+00:00'));
		$defaults = $this->createMock(originalClassName: Defaults::class);
		$defaults->method('getName')->willReturn('Gemeente Zuiddrecht');

		return new FindingLetter(findings: $this->findings, documents: $this->documents, clock: $clock, defaults: $defaults);
	}

	/**
	 * The read the mock answers.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param array<string, mixed> $finding  Fields of the finding.
	 *
	 * @return void
	 */
	private function reads(array $caseType, array $finding = []): void {
		$this->findings->method('read')->willReturn(
			[
				'case' => [
					'id' => 'case-1',
					'identifier' => 'KL-2026-0042',
					'title' => 'Klacht',
					'startDate' => '2026-11-02',
					'initiatorDisplayName' => '',
					'properties' => [
						['name' => 'klachtOnderwerp', 'value' => 'Wachttijd aan de balie'],
						['name' => 'klager', 'value' => 'R. de Boer'],
					],
				],
				'caseType' => $caseType,
				'finding' => $finding + [
					'id' => 'finding-1',
					'case' => 'case-1',
					'verdict' => 'upheld',
					'verdictLabel' => 'Gegrond',
					'motivation' => "Twee regels\nuitleg",
					'approvedAt' => '2026-12-06T10:00:00+00:00',
					'approvedByName' => 'Joris Vink',
				],
			]
		);
	}

	/**
	 * An approved verdict gets its letter: the block from the case and the
	 * finding, through Filinq's template by slug, and the finding names it.
	 *
	 * @return void
	 */
	public function testAnApprovedVerdictGetsItsLetter(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator'], 'findingLetter' => self::LETTER]);
		$this->documents->expects($this->once())->method('generateFromFilinqSlug')
			->with(
				'case-1',
				['slug' => 'antwoord-op-klacht', 'namespace' => 'dossiq'],
				[
					'complaint' => [
						'number' => 'KL-2026-0042',
						'subject' => 'Wachttijd aan de balie',
						'receivedAt' => '2026-11-02',
						'complainantName' => 'R. de Boer',
						'verdict' => 'upheld',
						'verdictLabel' => 'Gegrond',
						'motivation' => "Twee regels\nuitleg",
						'date' => '2026-12-07',
						'signatory' => 'Joris Vink',
						'organisation' => 'Gemeente Zuiddrecht',
					],
				]
			)
			->willReturn(new ActionResult(succeeded: true, data: ['informatieobject' => 'doc-9', 'case' => 'case-1']));
		$this->findings->expects($this->once())->method('write')
			->with('finding-1', ['letter' => 'doc-9', 'letterAt' => '2026-12-07T08:00:00+00:00'])
			->willReturn(['id' => 'finding-1', 'letter' => 'doc-9']);

		self::assertSame('doc-9', $this->letter()->write(caseId: 'case-1', findingId: 'finding-1')['letter']);
	}

	/**
	 * The letter waits for the approval the case type asks for.
	 *
	 * @return void
	 */
	public function testTheLetterWaitsForTheApproval(): void {
		$this->reads(caseType: ['findingApproval' => ['genericRole' => 'coordinator'], 'findingLetter' => self::LETTER], finding: ['approvedAt' => '']);
		$this->documents->expects($this->never())->method('generateFromFilinqSlug');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The verdict is not approved yet.');
		$this->letter()->write(caseId: 'case-1', findingId: 'finding-1');
	}

	/**
	 * A finding gets one letter.
	 *
	 * @return void
	 */
	public function testAFindingGetsOneLetter(): void {
		$this->reads(caseType: ['findingLetter' => self::LETTER], finding: ['letterAt' => '2026-12-07T07:00:00+00:00']);
		$this->documents->expects($this->never())->method('generateFromFilinqSlug');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('made already');
		$this->letter()->write(caseId: 'case-1', findingId: 'finding-1');
	}

	/**
	 * A case type that declares no letter offers none.
	 *
	 * @return void
	 */
	public function testATypeWithoutALetterOffersNone(): void {
		$this->reads(caseType: []);
		$this->documents->expects($this->never())->method('generateFromFilinqSlug');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('writes no letter');
		$this->letter()->write(caseId: 'case-1', findingId: 'finding-1');
	}

	/**
	 * Filinq's refusal reaches the person, and the finding names no letter.
	 *
	 * @return void
	 */
	public function testFilinqsRefusalIsPassedOn(): void {
		$this->reads(caseType: ['findingLetter' => self::LETTER]);
		$this->documents->method('generateFromFilinqSlug')->willReturn(new ActionResult(succeeded: false, error: 'Generating a document needs the Filinq app.'));
		$this->findings->expects($this->never())->method('write');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('needs the Filinq app');
		$this->letter()->write(caseId: 'case-1', findingId: 'finding-1');
	}
}
