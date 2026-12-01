<?php

/**
 * The dispatch row, validated against the dispatch schema dossiq really ships.
 *
 * WHY IT EXISTS. `Dispatch::row()` writes the document and the party as uuids,
 * and the schema declared both `format: uri`. OpenRegister refused every save
 * ("Property 'document' should match format 'uri'"), and
 * `CorrespondentWriter::writeDispatch()` swallows a failed save on purpose, so
 * no document ever got a dispatch row and every unit test stayed green (live
 * red: contacts-domain, the fixture copying the writer's shape answered 400).
 * The fields hold the uuid dossiq writes or the URL a ZGW client sends
 * (the `verzending` mapping in lib/Settings/zgw_mappings/documents_mappings.json maps informatieobject and betrokkene
 * onto them), so neither carries a format. These tests hand the real row to
 * the merged register's own schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\Dispatch;
use OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Dispatch rows fit the dispatch schema.
 */
final class DispatchRowMatchesTheRealSchemaTest extends TestCase {

	private const CASE_ID = '9b1f3c4e-2d6a-4f1e-8a7b-5c3d2e1f0a9b';
	private const DOCUMENT_ID = '3f2c1a4e-1111-4222-8333-944455556666';
	private const PARTY_ID = 'ed3a759e-e1c2-4bd3-b3f6-d826775ff7ea';

	/**
	 * Both roles a correspondent can have.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function roles(): array {
		return [
			'sender' => [DocumentCorrespondents::ROLE_SENDER],
			'recipient' => [DocumentCorrespondents::ROLE_RECIPIENT],
		];
	}//end roles()

	/**
	 * The row the writer saves is one OpenRegister accepts.
	 *
	 * @param string $role The correspondent role.
	 *
	 * @return void
	 */
	#[DataProvider('roles')]
	public function testTheRowTheWriterSavesFitsTheSchema(string $role): void {
		$row = (new Dispatch(caseId: self::CASE_ID, documentId: self::DOCUMENT_ID, party: self::PARTY_ID, role: $role))->row(today: '2026-11-30');

		$this->assertSame(expected: self::DOCUMENT_ID, actual: $row['document']);
		$this->assertSame(expected: self::PARTY_ID, actual: $row['involvedParty']);
		$this->assertSame(expected: [], actual: (new RealSchemaValidator())->errors(slug: 'dispatch', payload: $row));
	}//end testTheRowTheWriterSavesFitsTheSchema()

	/**
	 * A ZGW client's verzending, which names both by URL, still fits.
	 *
	 * @return void
	 */
	public function testAZgwVerzendingByUrlStillFits(): void {
		$row = [
			'document' => 'https://zgw.example.nl/documenten/api/v1/enkelvoudiginformatieobjecten/' . self::DOCUMENT_ID,
			'involvedParty' => 'https://zgw.example.nl/zaken/api/v1/rollen/' . self::PARTY_ID,
			'relationshipType' => DocumentCorrespondents::ROLE_RECIPIENT,
			'sendDate' => '2026-11-30',
		];

		$this->assertSame(expected: [], actual: (new RealSchemaValidator())->errors(slug: 'dispatch', payload: $row));
	}//end testAZgwVerzendingByUrlStillFits()

	/**
	 * The document stays required: a dispatch without one is refused.
	 *
	 * @return void
	 */
	public function testADispatchWithoutADocumentIsRefused(): void {
		$errors = (new RealSchemaValidator())->errors(
			slug: 'dispatch',
			payload: ['involvedParty' => self::PARTY_ID, 'relationshipType' => DocumentCorrespondents::ROLE_SENDER]
		);

		$this->assertNotSame(expected: [], actual: $errors);
	}//end testADispatchWithoutADocumentIsRefused()
}//end class
