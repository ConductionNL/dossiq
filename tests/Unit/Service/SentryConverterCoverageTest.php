<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SentryConverter;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every if-part operator, the case-file on-part, and the refusals the tables leave.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SentryConverter::class)]
class SentryConverterCoverageTest extends TestCase {

	/**
	 * Each operator becomes its JSON Logic form.
	 *
	 * @return void
	 */
	public function testEveryOperatorConverts(): void {
		$converter = new SentryConverter();
		$var       = ['var' => 'status'];

		$this->assertSame(expected: ['==' => [$var, 'open']], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'value' => 'open'], where: 'w'));
		$this->assertSame(expected: ['>=' => [$var, 3]], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'operator' => 'gte', 'value' => 3], where: 'w'));
		$this->assertSame(expected: ['!!' => $var], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'operator' => 'truthy'], where: 'w'));
		$this->assertSame(expected: ['!' => $var], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'operator' => 'falsy'], where: 'w'));
		$this->assertSame(expected: ['in' => [$var, ['a', 'b']]], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'operator' => 'in', 'value' => ['a', 'b']], where: 'w'));
		$this->assertSame(expected: ['!' => ['in' => [$var, ['a']]]], actual: $converter->convertIfPart(ifPart: ['field' => 'status', 'operator' => 'notIn', 'value' => ['a']], where: 'w'));
	}//end testEveryOperatorConverts()

	/**
	 * An if-part without a field is refused.
	 *
	 * @return void
	 */
	public function testAnIfPartWithoutAFieldIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('here has an ifPart with no field.');
		(new SentryConverter())->convertIfPart(ifPart: ['field' => '  ', 'value' => 1], where: 'here');
	}//end testAnIfPartWithoutAFieldIsRefused()

	/**
	 * An operator outside the table is refused, naming the table.
	 *
	 * @return void
	 */
	public function testAnOperatorOutsideTheTableIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage("here uses operator 'like', which is outside the conversion table (eq, neq, gt, gte, lt, lte, in, notIn, truthy, falsy).");
		(new SentryConverter())->convertIfPart(ifPart: ['field' => 'a', 'operator' => 'like'], where: 'here');
	}//end testAnOperatorOutsideTheTableIsRefused()

	/**
	 * A case-file on-part becomes the object-write event, set by default and on change.
	 *
	 * @return void
	 */
	public function testACaseFileOnPartBecomesTheObjectWriteEvent(): void {
		$converter = new SentryConverter();

		$this->assertSame(
			expected: ['on' => ['event' => 'object.updated']],
			actual: $converter->convertSentry(sentry: ['onPart' => ['caseFileItem' => 'aanvraag']], where: 'w')
		);
		$this->assertSame(
			expected: ['on' => ['event' => 'object.updated']],
			actual: $converter->convertSentry(sentry: ['onPart' => ['caseFileItem' => 'aanvraag', 'caseFileEvent' => 'changed']], where: 'w')
		);
	}//end testACaseFileOnPartBecomesTheObjectWriteEvent()

	/**
	 * A case-file event outside the table is refused.
	 *
	 * @return void
	 */
	public function testACaseFileEventOutsideTheTableIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage("here names caseFileEvent 'deleted', which is outside the conversion table (set, changed).");
		(new SentryConverter())->convertSentry(sentry: ['onPart' => ['caseFileItem' => 'aanvraag', 'caseFileEvent' => 'deleted']], where: 'here');
	}//end testACaseFileEventOutsideTheTableIsRefused()

	/**
	 * An on-part naming neither a plan item nor a case-file item is refused.
	 *
	 * @return void
	 */
	public function testAnOnPartNamingNothingIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('here has an onPart naming neither a planItem nor a caseFileItem.');
		(new SentryConverter())->convertSentry(sentry: ['onPart' => ['planItem' => ' ', 'caseFileItem' => '']], where: 'here');
	}//end testAnOnPartNamingNothingIsRefused()
}//end class
