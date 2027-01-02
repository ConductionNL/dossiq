<?php

/**
 * The shipped retired-node table keeps its replacements in step with the node classes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Flow;

use OCA\Dossiq\Service\Flow\RetiredAskSteps;
use OCA\Dossiq\Service\Flow\RetiredDocumentSteps;
use OCA\Dossiq\Service\Flow\RetiredNodeMap;
use OCA\Dossiq\Service\Flow\RetiredNodeTranslator;
use OCA\Dossiq\Service\Flow\RetiredWebhookSteps;
use PHPUnit\Framework\TestCase;

/**
 * The table the map ships with answers what it answered before it moved to JSON.
 */
final class RetiredNodeMapShippedTableTest extends TestCase {

	/**
	 * Every retired type maps to its replacement and translation key.
	 *
	 * @return void
	 */
	public function testEveryRetiredTypeKeepsItsReplacementAndTranslation(): void {
		$map      = new RetiredNodeMap();
		$expected = [
			'dossiq.action.scheduleReminder' => [null, null],
			'dossiq.action.sendEmail'        => [RetiredNodeTranslator::SEND_EMAIL, RetiredNodeMap::EMAIL_ACTION],
			'dossiq.sendEmail'               => [RetiredNodeTranslator::SEND_EMAIL, RetiredNodeMap::EMAIL_TRANSITION],
			'dossiq.action.notifyRole'       => [RetiredNodeTranslator::SEND_NOTIFICATION, RetiredNodeMap::NOTIFY_ROLE],
			'dossiq.notify'                  => [RetiredNodeTranslator::SEND_NOTIFICATION, RetiredNodeMap::NOTIFY_TRANSITION],
			'dossiq.setField'                => [RetiredNodeTranslator::OBJECT_WRITE, RetiredNodeMap::SET_FIELD],
			'dossiq.evaluateDecision'        => [RetiredNodeTranslator::DECISION_TABLE, RetiredNodeMap::DECISION],
			'dossiq.action.createDocument'   => [RetiredDocumentSteps::GENERATE_DOCUMENT, RetiredNodeMap::DOCUMENT_CREATE],
			'dossiq.action.mergeTemplate'    => [RetiredDocumentSteps::GENERATE_DOCUMENT, RetiredNodeMap::DOCUMENT_MERGE],
			'dossiq.requestDecision'         => ['decidiq.request-decision', null],
			'dossiq.webhook'                 => [RetiredWebhookSteps::SOURCE_CALL, RetiredNodeMap::WEBHOOK_TRANSITION],
			'dossiq.action.callWebhook'      => [RetiredWebhookSteps::SOURCE_CALL, RetiredNodeMap::WEBHOOK_ACTION],
			'dossiq.askPerson'               => [RetiredAskSteps::USER_TASK, RetiredNodeMap::ASK_PERSON],
		];

		foreach ($expected as $type => [$replacement, $translation]) {
			$row = $map->rowFor(type: $type);
			$this->assertNotNull($row, $type);
			$this->assertSame($replacement, $row['replacement'], $type);
			$this->assertSame($translation, ($row['translation'] ?? null), $type);
			$this->assertNotSame('', $row['reason'], $type);
		}
	}//end testEveryRetiredTypeKeepsItsReplacementAndTranslation()

	/**
	 * A type that was never retired has no row.
	 *
	 * @return void
	 */
	public function testAnUnretiredTypeHasNoRow(): void {
		$this->assertNull((new RetiredNodeMap())->rowFor(type: 'dossiq.something-current'));
	}//end testAnUnretiredTypeHasNoRow()
}//end class
