<?php

/**
 * IntakeRequestSummary Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\IntakeRequestSummary;
use PHPUnit\Framework\TestCase;

/**
 * The case page reads one shape for a legacy vergunningaanvraag and an integriq verzoek.
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */
class IntakeRequestSummaryTest extends TestCase {

	/**
	 * A legacy vergunningaanvraag gives its activities with their rule qualification,
	 * its location and its applicant.
	 *
	 * @return void
	 */
	public function testLegacyVergunningaanvraag(): void {
		$summary = (new IntakeRequestSummary())->summarize(
			record: [
				'identificatie' => 'OLO-2026-0042',
				'status' => 'in_behandeling',
				'indieningsdatum' => '2026-11-02',
				'bevoegdGezag' => 'Gemeente Zuiddrecht',
				'locatie' => ['identificatie' => 'loc-1', 'adres' => 'Kerkstraat 1, Zuiddrecht'],
				'initiatiefnemer' => ['naam' => 'J. Jansen', 'type' => 'particulier'],
				'activiteiten' => [
					['naam' => 'Bouwen van een bijbehorend bouwwerk', 'activiteitgroep' => 'bouwen', 'regelkwalificatie' => 'vergunningplicht'],
					['naam' => 'Kappen van een boom', 'regelkwalificatie' => 'meldingsplicht'],
				],
			]
		);

		self::assertSame('OLO-2026-0042', $summary['identifier']);
		self::assertSame('in_behandeling', $summary['status']);
		self::assertSame('2026-11-02', $summary['submitted']);
		self::assertSame('Kerkstraat 1, Zuiddrecht', $summary['location']);
		self::assertSame('J. Jansen', $summary['applicant']);
		self::assertSame('particulier', $summary['applicantType']);
		self::assertSame('Gemeente Zuiddrecht', $summary['competentAuthority']);
		self::assertSame(
			[
				['name' => 'Bouwen van een bijbehorend bouwwerk', 'group' => 'bouwen', 'ruleQualification' => 'vergunningplicht'],
				['name' => 'Kappen van een boom', 'group' => '', 'ruleQualification' => 'meldingsplicht'],
			],
			$summary['activities']
		);
	}//end testLegacyVergunningaanvraag()

	/**
	 * An integriq verzoek answers from its mapped activities and its raw request.
	 *
	 * @return void
	 */
	public function testIntegriqVerzoekReadsMappedActivitiesAndRawRequest(): void {
		$summary = (new IntakeRequestSummary())->summarize(
			record: [
				'submissionDate' => '2026-12-01T09:30:00+01:00',
				'mappedActivities' => [
					['activityName' => 'Bouwactiviteit (omgevingsplan)', 'regelkwalificatie' => 'vergunningplicht', 'mapped' => true],
				],
				'rawRequest' => [
					'verzoeknummer' => '2026120100001',
					'locatie' => 'Dorpsweg 7, Zuiddrecht',
					'initiatiefnemer' => ['naam' => 'Bouwbedrijf De Vries B.V.', 'type' => 'bedrijf'],
					'activiteiten' => [['naam' => 'ignored, the mapped list wins']],
				],
			]
		);

		self::assertSame('2026120100001', $summary['identifier']);
		self::assertSame('2026-12-01T09:30:00+01:00', $summary['submitted']);
		self::assertSame('Dorpsweg 7, Zuiddrecht', $summary['location']);
		self::assertSame('Bouwbedrijf De Vries B.V.', $summary['applicant']);
		self::assertSame('bedrijf', $summary['applicantType']);
		self::assertSame(
			[['name' => 'Bouwactiviteit (omgevingsplan)', 'group' => '', 'ruleQualification' => 'vergunningplicht']],
			$summary['activities']
		);
	}//end testIntegriqVerzoekReadsMappedActivitiesAndRawRequest()

	/**
	 * An activity that is only a reference keeps it as its name; empty ones are dropped,
	 * and an empty record answers every key empty.
	 *
	 * @return void
	 */
	public function testReferencesAndEmptyRecord(): void {
		$summary = (new IntakeRequestSummary())->summarize(record: ['activiteiten' => ['act-uuid-1', '', ['naam' => '']]]);

		self::assertSame([['name' => 'act-uuid-1', 'group' => '', 'ruleQualification' => '']], $summary['activities']);
		self::assertSame('', $summary['identifier']);
		self::assertSame('', $summary['location']);
		self::assertSame('', $summary['applicant']);
		self::assertSame([], (new IntakeRequestSummary())->summarize(record: [])['activities']);
	}//end testReferencesAndEmptyRecord()
}//end class
