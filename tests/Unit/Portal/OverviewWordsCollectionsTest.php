<?php

/**
 * OverviewWords::collectionsSpoken(): the case collections' labels read in
 * the language of the contribution call.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\OverviewWords;
use OCA\Dossiq\Portal\PortalConversation;
use OCA\Dossiq\Portal\PortalContributionProvider;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The column and detail labels of the resident's case collections.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
 */
#[CoversClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
class OverviewWordsCollectionsTest extends TestCase {
	/**
	 * Words that answer in "English": the key itself.
	 *
	 * @return OverviewWords The words.
	 */
	private function englishWords(): OverviewWords {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return new OverviewWords(l10n: $factory);
	}//end englishWords()

	/**
	 * Every column and detail label dossiq writes reads in English; a label
	 * a deployment chose itself, and anything that is not a label, stays.
	 *
	 * @return void
	 */
	public function testTheCaseLabelsReadInTheCallsLanguage(): void {
		$collections = [
			'mijnZaken' => [
				'label'        => 'Mijn zaken',
				'columns'      => PortalContributionProvider::CITIZEN_CASE_COLUMNS,
				'fieldConfigs' => PortalContributionProvider::CITIZEN_CASE_DETAIL_LABELS + ['eigenVeld' => ['label' => 'Eigen veld'], 'zonder' => ['render' => 'date']],
			],
			'leeg' => 'geen collectie',
		];

		$spoken = $this->englishWords()->collectionsSpoken(collections: $collections);

		$this->assertSame(
			['Case number', 'Subject', 'Status', 'Outcome', 'Started on', 'Ready by', 'Term runs from', 'Received outside office hours'],
			array_column($spoken['mijnZaken']['columns'], 'label')
		);
		$this->assertSame('badge', $spoken['mijnZaken']['columns'][2]['render']);
		$this->assertSame('My cases', $spoken['mijnZaken']['label']);
		$labels = array_map(static fn (array $config): ?string => ($config['label'] ?? null), $spoken['mijnZaken']['fieldConfigs']);
		$this->assertSame(
			[
				'assignedGroupPublicName' => 'Handled by',
				'statusPublicDescription' => 'About the status',
				'resultPublicDescription' => 'About the outcome',
				'endDate'                 => 'End date',
				'plannedDecisionDate'     => 'Decision expected on',
				'receivedAt'              => 'Received on',
				'wooPublicationUrl'       => 'Published decision',
				'portalFacts'             => null,
				'eigenVeld'               => 'Eigen veld',
				'zonder'                  => null,
			],
			$labels
		);
		$this->assertSame('geen collectie', $spoken['leeg']);
	}//end testTheCaseLabelsReadInTheCallsLanguage()

	/**
	 * The turn's value words on a case tag read in the call's language too,
	 * on the collection and on the field; a word dossiq does not know stays.
	 *
	 * @return void
	 */
	public function testTheTurnWordsReadInTheCallsLanguage(): void {
		$turn        = ['applicant' => 'Wacht op u', 'us' => 'In behandeling', 'other' => 'Eigen woord', 'odd' => 3];
		$collections = [
			'mijnZaken' => [
				'fieldConfigs' => ['portalTurn' => ['valueLabels' => $turn]],
				'valueLabels'  => ['portalTurn' => $turn],
			],
		];

		$spoken   = $this->englishWords()->collectionsSpoken(collections: $collections);
		$expected = ['applicant' => 'Waiting for you', 'us' => 'In progress', 'other' => 'Eigen woord', 'odd' => 3];

		$this->assertSame($expected, $spoken['mijnZaken']['fieldConfigs']['portalTurn']['valueLabels']);
		$this->assertSame($expected, $spoken['mijnZaken']['valueLabels']['portalTurn']);
		$this->assertSame($collections, (new OverviewWords())->collectionsSpoken(collections: $collections));
	}//end testTheTurnWordsReadInTheCallsLanguage()

	/**
	 * The resident's message forms read in the call's language: the reply
	 * and the question from the case page, their button and field labels;
	 * the ids, schema and guards stay as they are.
	 *
	 * @return void
	 */
	public function testTheMessageFormsReadInTheCallsLanguage(): void {
		$conversation = new PortalConversation();
		$actions      = [$conversation->replyAction(), $conversation->askAction()];

		$spoken = $this->englishWords()->actionsSpoken(actions: $actions);
		$labels = static fn (array $action): array => array_map(static fn (array $config): ?string => ($config['label'] ?? null), $action['fieldConfigs']);

		$this->assertSame('Send a reply', $spoken[0]['label']);
		$this->assertSame(
			['subject' => 'Subject', 'content' => 'Your message', 'attachments' => 'Attachments', 'caseId' => 'Which case is your message about?'],
			$labels($spoken[0])
		);
		$this->assertSame('Ask a question about this case', $spoken[1]['label']);
		$this->assertSame(
			['caseId' => null, 'subject' => 'Subject', 'content' => 'What would you like to know?', 'attachments' => 'Attachments'],
			$labels($spoken[1])
		);
		$this->assertSame(PortalConversation::REPLY_ACTION, $spoken[0]['id']);
		$this->assertSame($actions[0]['crossRefs'], $spoken[0]['crossRefs']);
		$this->assertSame($actions, (new OverviewWords())->actionsSpoken(actions: $actions));
	}//end testTheMessageFormsReadInTheCallsLanguage()

	/**
	 * Without translations the labels stay Dutch, as before.
	 *
	 * @return void
	 */
	public function testWithoutTranslationsTheLabelsStayDutch(): void {
		$collections = ['mijnZaken' => ['columns' => PortalContributionProvider::CITIZEN_CASE_COLUMNS]];

		$this->assertSame($collections, (new OverviewWords())->collectionsSpoken(collections: $collections));
	}//end testWithoutTranslationsTheLabelsStayDutch()
}//end class
