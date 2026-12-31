<?php

/**
 * Edge cases of the hearing-skip guard.
 *
 * BezwaarLifecycleTest asserts the main allow/deny split. This file pins the
 * exact refusal sentence and which spellings of the hearing-waiver flag count
 * as a waiver. The decision deadline is the term guard's, see
 * TermNotExceededGuardTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Edge cases of HoorzittingAfzienGuard.
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard::class)]
#[UsesClass(\OCA\Dossiq\Lifecycle\GuardVerdict::class)]
final class BezwaarGuardEdgesTest extends TestCase {

	private const HEARING_REFUSAL = 'De hoorzitting mag alleen worden overgeslagen als het hoorrecht is afgezien (AWB art. 7:3).';

	/**
	 * Every accepted spelling of a waiver allows skipping the hearing.
	 *
	 * @param mixed $flag The stored hearingWaived value.
	 *
	 * @return void
	 */
	#[DataProvider('waivedProvider')]
	public function testAWaiverInAnyAcceptedSpellingAllowsTheSkip(mixed $flag): void {
		$result = (new HoorzittingAfzienGuard())->check(['hearingWaived' => $flag], 'hoorzitting_overslaan', 'alice');

		$this->assertTrue($result->isAllowed());
		$this->assertNull($result->getMessage());
	}//end testAWaiverInAnyAcceptedSpellingAllowsTheSkip()

	/**
	 * Spellings that count as a waiver.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function waivedProvider(): array {
		return [
			'boolean true' => [true],
			'string true' => ['true'],
			'integer one' => [1],
			'string one' => ['1'],
		];
	}//end waivedProvider()

	/**
	 * Anything else is refused with the AWB art. 7:3 sentence.
	 *
	 * @param mixed $flag The stored hearingWaived value.
	 *
	 * @return void
	 */
	#[DataProvider('notWaivedProvider')]
	public function testAnythingElseRefusesTheSkipWithTheStatutorySentence(mixed $flag): void {
		$result = (new HoorzittingAfzienGuard())->check(['hearingWaived' => $flag], 'hoorzitting_overslaan', 'alice');

		$this->assertFalse($result->isAllowed());
		$this->assertSame(self::HEARING_REFUSAL, $result->getMessage());
	}//end testAnythingElseRefusesTheSkipWithTheStatutorySentence()

	/**
	 * Spellings that do not count as a waiver.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function notWaivedProvider(): array {
		return [
			'null' => [null],
			'string false' => ['false'],
			'integer zero' => [0],
			'string zero' => ['0'],
			'string yes' => ['yes'],
			'upper-case TRUE' => ['TRUE'],
			'integer two' => [2],
		];
	}//end notWaivedProvider()
}//end class
