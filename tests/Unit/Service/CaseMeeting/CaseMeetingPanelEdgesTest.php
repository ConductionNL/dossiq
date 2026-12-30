<?php

/**
 * The case page's meeting panel at its edges: reading it from the register, and the odd rows a meeting can hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseMeeting
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseMeeting;

use OCA\Dossiq\Service\CaseMeeting\CaseMeetingPanel;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
#[CoversClass(\OCA\Dossiq\Service\CaseMeeting\CaseMeetingPanel::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseMeeting\ConsentRecipients::class)]
class CaseMeetingPanelEdgesTest extends TestCase {

	/**
	 * The empty panel.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private const EMPTY_PANEL = ['meeting' => [], 'report' => [], 'anonymisedReport' => [], 'withoutConsent' => [], 'withConsent' => []];

	/**
	 * An IL10N that fills its placeholders as given.
	 *
	 * @param string|null $longDay What l('date', ...) answers; null formats the date as "j F Y".
	 *
	 * @return IL10N&MockObject The translator.
	 */
	private function l10n(?string $longDay=null): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, mixed $data): string => $longDay ?? $data->format('j F Y')
		);

		return $l10n;
	}//end l10n()

	/**
	 * An object service that records every numeric-id search and answers rows per schema.
	 *
	 * @param array<int, array<int, mixed>> $rowsBySchema The rows per schema id.
	 *
	 * @return object The service; its public $queries holds every query.
	 */
	private static function objects(array $rowsBySchema): object {
		return new class ($rowsBySchema) {
			/**
			 * Every query searched, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<int, mixed>> $rowsBySchema The rows per schema id.
			 */
			public function __construct(private readonly array $rowsBySchema) {
			}//end __construct()

			/**
			 * Answer a search with the rows of its schema.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return $this->rowsBySchema[$query['@self']['schema']] ?? [];
			}//end searchObjects()
		};
	}//end objects()

	/**
	 * A panel over a settings service answering the given object service and register.
	 *
	 * @param object|null $objects  The object service.
	 * @param string      $register The configured register.
	 * @param IL10N|null  $l10n     The translator.
	 *
	 * @return CaseMeetingPanel
	 */
	private function panelOver(?object $objects, string $register, ?IL10N $l10n=null): CaseMeetingPanel {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register') ? $register : 'unexpected-key-' . $key
		);

		return new CaseMeetingPanel(settingsService: $settings, l10n: $l10n ?? $this->l10n());
	}//end panelOver()

	/**
	 * The panel of a case reads the case's meetings and consents from the register and draws the latest meeting.
	 *
	 * @return void
	 */
	public function testDescribeReadsTheMeetingsAndConsentsOfTheCase(): void {
		// The schemas are slugs, so the panel always takes the slug search.
		$objects = new class {
			/**
			 * Every slug search, in order.
			 *
			 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
			 */
			public array $searches = [];

			/**
			 * Answer a slug search.
			 *
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->searches[] = [$register, $schema, $filters];
				if ($schema === 'mdoOverleg') {
					return [
						['id' => 'old', 'consultationDate' => '2026-01-05'],
						'not a meeting',
						['id' => 'new', 'consultationDate' => '2026-03-01', 'participants' => [
							['name' => 'Jeugdarts', 'organisation' => 'GGD', 'extern' => true, 'consentParticipationByClient' => true],
						]],
					];
				}

				return [['recipientParties' => ['GGD'], 'tegegevens' => ['school absence']]];
			}//end searchObjectsBySlug()
		};

		$panel = $this->panelOver(objects: $objects, register: 'dossiq')->describe(caseId: 'case-1');

		self::assertSame(
			[
				['dossiq', 'mdoOverleg', ['caseIds' => 'case-1', '_limit' => 50]],
				['dossiq', 'toestemming', ['caseId' => 'case-1', '_limit' => 50]],
			],
			$objects->searches
		);
		self::assertSame([['id' => 'new', 'consultationDate' => '2026-03-01', 'participantsLine' => 'Jeugdarts, GGD (external)']], $panel['meeting']);
		self::assertSame(
			[['organisation' => 'GGD', 'consentText' => 'GGD: consent present.', 'sharedText' => 'Shared: school absence.']],
			$panel['withConsent']
		);
	}//end testDescribeReadsTheMeetingsAndConsentsOfTheCase()

	/**
	 * A register by numeric id still searches the schemas by slug, and a case without meetings draws nothing.
	 *
	 * @return void
	 */
	public function testDescribeWithoutMeetingsDrawsTheEmptyPanel(): void {
		$objects = new class {
			/**
			 * Every slug search, in order.
			 *
			 * @var array<int, string>
			 */
			public array $schemas = [];

			/**
			 * Answer a slug search with nothing.
			 *
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, mixed> No rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->schemas[] = $register . '/' . $schema;

				return [];
			}//end searchObjectsBySlug()
		};

		self::assertSame(self::EMPTY_PANEL, $this->panelOver(objects: $objects, register: '7')->describe(caseId: 'case-1'));
		self::assertSame(['7/mdoOverleg', '7/toestemming'], $objects->schemas);
	}//end testDescribeWithoutMeetingsDrawsTheEmptyPanel()

	/**
	 * Without OpenRegister, a register or a case there is nothing to read: the empty panel, and no search.
	 *
	 * @return void
	 */
	public function testDescribeWithoutStoreRegisterOrCaseDrawsTheEmptyPanel(): void {
		$objects = self::objects(rowsBySchema: []);

		self::assertSame(self::EMPTY_PANEL, $this->panelOver(objects: null, register: 'dossiq')->describe(caseId: 'case-1'));
		self::assertSame(self::EMPTY_PANEL, $this->panelOver(objects: $objects, register: '')->describe(caseId: 'case-1'));
		self::assertSame(self::EMPTY_PANEL, $this->panelOver(objects: $objects, register: 'dossiq')->describe(caseId: ''));
		self::assertSame([], $objects->queries);
	}//end testDescribeWithoutStoreRegisterOrCaseDrawsTheEmptyPanel()

	/**
	 * Rows that are not participants, or have no name, are left off the line; an external without organisation is marked alone.
	 *
	 * @return void
	 */
	public function testTheParticipantsLineSkipsUnnamedRowsAndMarksAnExternalWithoutOrganisation(): void {
		$line = CaseMeetingPanel::participantsLine(
			participants: [
				'not a participant',
				['name' => '   ', 'organisation' => 'GGD', 'extern' => true],
				['name' => 'Jeugdconsulent'],
				['name' => 'Huisarts', 'organisation' => '  ', 'extern' => true],
			],
			l10n: $this->l10n()
		);

		self::assertSame('Jeugdconsulent · huisarts (external)', $line);
	}//end testTheParticipantsLineSkipsUnnamedRowsAndMarksAnExternalWithoutOrganisation()

	/**
	 * An external party without an organisation is named by its participant's name, in both consent lists.
	 *
	 * @return void
	 */
	public function testAnExternalWithoutOrganisationIsNamedByItsName(): void {
		$panel = CaseMeetingPanel::panel(
			meeting: [
				'participants' => [
					'not a participant',
					['name' => 'Huisarts', 'extern' => true, 'consentParticipationByClient' => true],
					['name' => 'Wijkagent', 'organisation' => '', 'extern' => true],
				],
			],
			l10n: $this->l10n(),
			consents: [['recipientParties' => ['huisarts'], 'tegegevens' => ['  ', 'medication', '']]]
		);

		self::assertSame([['organisation' => 'Wijkagent']], $panel['withoutConsent']);
		self::assertSame(
			[['organisation' => 'Huisarts', 'consentText' => 'Huisarts: consent present.', 'sharedText' => 'Shared: medication.']],
			$panel['withConsent']
		);
		self::assertSame('', $panel['meeting'][0]['id']);
		self::assertSame('', $panel['meeting'][0]['consultationDate']);
	}//end testAnExternalWithoutOrganisationIsNamedByItsName()

	/**
	 * A party without a name is named by no consent, whatever the consents list.
	 *
	 * @return void
	 */
	public function testAnUnnamedPartyHasNoConsent(): void {
		self::assertNull(CaseMeetingPanel::consentFor(party: '  ', consents: [['recipientParties' => ['GGD']]]));
		self::assertNull(CaseMeetingPanel::consentFor(party: 'GGD', consents: ['not a consent', ['recipientParties' => ['', '  ']]]));
	}//end testAnUnnamedPartyHasNoConsent()

	/**
	 * A party matches a recipient when either name holds the other, in any casing.
	 *
	 * @return void
	 */
	public function testAPartyMatchesARecipientEitherWayRound(): void {
		$consents = [['recipientParties' => ['Gemeente Utrecht']]];

		self::assertSame($consents[0], CaseMeetingPanel::consentFor(party: 'Wmo-team gemeente Utrecht', consents: $consents));
		self::assertSame($consents[0], CaseMeetingPanel::consentFor(party: 'utrecht', consents: $consents));
		self::assertNull(CaseMeetingPanel::consentFor(party: 'Gemeente Zeist', consents: $consents));
	}//end testAPartyMatchesARecipientEitherWayRound()

	/**
	 * A validTo that is no date is shown as stored; a date the translator cannot write is shown as its day.
	 *
	 * @return void
	 */
	public function testAConsentsEndThatCannotBeWrittenIsShownAsStored(): void {
		$meeting = ['participants' => [['name' => 'Jeugdarts', 'organisation' => 'GGD', 'extern' => true, 'consentParticipationByClient' => true]]];

		$notADate = CaseMeetingPanel::panel(meeting: $meeting, l10n: $this->l10n(), consents: [['recipientParties' => ['GGD'], 'validTo' => 'until revoked']]);
		self::assertSame('GGD: consent present, valid until until revoked.', $notADate['withConsent'][0]['consentText']);

		$unwritten = CaseMeetingPanel::panel(
			meeting: $meeting,
			l10n: $this->l10n(longDay: ''),
			consents: [['recipientParties' => ['GGD'], 'validTo' => '2027-05-01T00:00:00+02:00']]
		);
		self::assertSame('GGD: consent present, valid until 2027-05-01.', $unwritten['withConsent'][0]['consentText']);
	}//end testAConsentsEndThatCannotBeWrittenIsShownAsStored()

	/**
	 * Only meetings are compared: a row that is not one is never the latest, and an earlier meeting does not replace a later.
	 *
	 * @return void
	 */
	public function testTheLatestMeetingSkipsRowsThatAreNoMeeting(): void {
		self::assertNull(CaseMeetingPanel::latest(meetings: ['a', 42, null]));

		$latest = CaseMeetingPanel::latest(meetings: [['id' => 'late', 'consultationDate' => '2026-12-01'], 'x', ['id' => 'early', 'consultationDate' => '2026-01-01']]);
		self::assertSame('late', $latest['id'] ?? null);
	}//end testTheLatestMeetingSkipsRowsThatAreNoMeeting()
}//end class
