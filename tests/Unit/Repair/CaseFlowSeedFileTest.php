<?php

/**
 * The case-flow seed file is read, or a warning says why it was not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CaseFlowSeedFile;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Repair\CaseFlowSeedFile::class)]
class CaseFlowSeedFileTest extends TestCase {

	/**
	 * Let the built-ins answer again.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The shipped seed file decodes to an array and warns about nothing.
	 *
	 * @return void
	 */
	public function testTheShippedFileIsRead(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->assertIsArray((new CaseFlowSeedFile())->load(output: $output));
	}//end testTheShippedFileIsRead()

	/**
	 * A seed file that cannot be read gives null and a warning naming where it was looked for.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileWarns(): void {
		FunctionShadow::override('is_readable', static fn (string $path): bool => false);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			$this->stringStartsWith('Case-flow seed file not found at ')
		);

		$this->assertNull((new CaseFlowSeedFile())->load(output: $output));
	}//end testAnUnreadableFileWarns()

	/**
	 * A seed file that is not JSON gives null and says so.
	 *
	 * @return void
	 */
	public function testAFileThatIsNotJsonWarns(): void {
		FunctionShadow::override('file_get_contents', static fn (string $path): string => '{not json');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Case-flow seed file is not valid JSON.');

		$this->assertNull((new CaseFlowSeedFile())->load(output: $output));
	}//end testAFileThatIsNotJsonWarns()
}//end class
