<?php

/**
 * RedactedUploadAct Unit Tests
 *
 * The act carries the document, the uploaded file and the officer unchanged,
 * and cannot be altered after it is built.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Redaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-redaction/spec.md#requirement-an-officer-can-upload-a-redacted-version-instead-req-drd-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Redaction;

use Error;
use OCA\Dossiq\Service\Redaction\RedactedUploadAct;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for RedactedUploadAct.
 *
 * @covers \OCA\Dossiq\Service\Redaction\RedactedUploadAct
 */
final class RedactedUploadActTest extends TestCase {

	/**
	 * Each value given to the act is read back unchanged, bytes included.
	 *
	 * @return void
	 */
	public function testTheActCarriesEveryValueUnchanged(): void {
		$act = new RedactedUploadAct(documentRef: 'doc-1', fileName: 'nota zwart.pdf', content: "%PDF-\x00gelakt ", userId: 'pjansen');

		self::assertSame(expected: 'doc-1', actual: $act->documentRef);
		self::assertSame(expected: 'nota zwart.pdf', actual: $act->fileName);
		self::assertSame(expected: "%PDF-\x00gelakt ", actual: $act->content);
		self::assertSame(expected: 'pjansen', actual: $act->userId);

	}//end testTheActCarriesEveryValueUnchanged()

	/**
	 * An empty upload is still carried as empty, so the service can refuse it.
	 *
	 * @return void
	 */
	public function testAnEmptyContentStaysEmpty(): void {
		$act = new RedactedUploadAct(documentRef: 'doc-1', fileName: 'leeg.pdf', content: '', userId: 'pjansen');

		self::assertSame(expected: '', actual: $act->content);

	}//end testAnEmptyContentStaysEmpty()

	/**
	 * The act cannot be changed after it is built.
	 *
	 * @return void
	 */
	public function testTheActCannotBeChanged(): void {
		$act = new RedactedUploadAct(documentRef: 'doc-1', fileName: 'n.pdf', content: 'bytes', userId: 'cas');

		$this->expectException(exception: Error::class);
		$act->userId = 'someone-else';

	}//end testTheActCannotBeChanged()
}//end class
