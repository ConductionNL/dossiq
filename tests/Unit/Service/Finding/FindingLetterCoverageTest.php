<?php

/**
 * FindingLetter block and field-lookup tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use DateTime;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentGenerationServiceInterface;
use OCA\Dossiq\Service\Actions\ActionResult;
use OCA\Dossiq\Service\Finding\FindingLetter;
use OCA\Dossiq\Service\Finding\FindingOnCase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Defaults;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A letter without a declared block fills 'finding'; fields come from properties kept as a map, or stay empty.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingLetter::class)]
#[UsesClass(\OCA\Dossiq\Service\Actions\ActionResult::class)]
class FindingLetterCoverageTest extends TestCase {

	/**
	 * The data block handed to the template for a case.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed> The data the template received.
	 */
	private function dataFor(array $case): array {
		$findings = $this->createMock(originalClassName: FindingOnCase::class);
		$findings->method('approvingRole')->willReturn('');
		$findings->method('read')->willReturn(
			[
				'case' => $case,
				'caseType' => [
					'findingLetter' => [
						'template' => ['slug' => 'bevinding'],
						'block' => '  ',
						'fields' => ['subject' => ['onderwerp'], 'missing' => ['nowhere', 'neither']],
					],
				],
				'finding' => ['id' => 'f-1', 'verdict' => 'rejected'],
			]
		);
		$findings->method('write')->willReturn(['id' => 'f-1']);

		$data      = [];
		$documents = $this->createMock(originalClassName: CaseDocumentGenerationServiceInterface::class);
		$documents->expects($this->once())->method('generateFromFilinqSlug')->willReturnCallback(
			static function (string $caseId, array $template, array $given) use (&$data): ActionResult {
				$data = $given;

				return new ActionResult(succeeded: true, data: ['informatieobject' => 'doc-1']);
			}
		);

		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-12-07T08:00:00+00:00'));
		$defaults = $this->createMock(originalClassName: Defaults::class);
		$defaults->method('getName')->willReturn('Gemeente Zuiddrecht');

		(new FindingLetter(findings: $findings, documents: $documents, clock: $clock, defaults: $defaults))->write(caseId: 'case-1', findingId: 'f-1');

		return $data;
	}//end dataFor()

	/**
	 * Without a declared block the data goes under `finding`; a property map is read by name.
	 *
	 * @return void
	 */
	public function testTheDefaultBlockAndAPropertyMap(): void {
		$data = $this->dataFor(case: ['id' => 'case-1', 'properties' => ['onderwerp' => ' Parkeren ']]);

		self::assertSame(expected: ['finding'], actual: array_keys($data));
		self::assertSame(expected: 'Parkeren', actual: $data['finding']['subject']);
		self::assertSame(expected: '', actual: $data['finding']['missing']);
		self::assertSame(expected: 'rejected', actual: $data['finding']['verdict']);
	}//end testTheDefaultBlockAndAPropertyMap()

	/**
	 * A case without properties leaves every field empty.
	 *
	 * @return void
	 */
	public function testACaseWithoutPropertiesLeavesFieldsEmpty(): void {
		$data = $this->dataFor(case: ['id' => 'case-1']);

		self::assertSame(expected: ['', ''], actual: [$data['finding']['subject'], $data['finding']['missing']]);
	}//end testACaseWithoutPropertiesLeavesFieldsEmpty()
}//end class
