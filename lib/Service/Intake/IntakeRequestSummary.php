<?php

/**
 * What a behandelaar reads on a case about the DSO request it came from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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

namespace OCA\Dossiq\Service\Intake;

/**
 * Reads the facts of a permit intake record into one flat shape.
 *
 * The record is either integriq's mapped `dso_verzoek` (activities under
 * `mappedActivities` or `rawRequest.activiteiten`, `submissionDate`) or a
 * legacy vergunningaanvraag (`activiteiten`, `locatie`, `initiatiefnemer`,
 * `indieningsdatum`). Both answer the same keys, so the case page reads one
 * shape whichever intake made the case. An activity that is only a
 * reference keeps that reference as its name and no qualification.
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */
final class IntakeRequestSummary {

	/**
	 * The summary of a record.
	 *
	 * @param array<string, mixed> $record The intake record.
	 *
	 * @return array<string, mixed> identifier, status, submitted, location, applicant, applicantType,
	 *                              competentAuthority (strings, empty when absent) and activities
	 *                              (a list of name, group, ruleQualification).
	 *
	 * @spec openspec/specs/dso-omgevingsloket/spec.md
	 */
	public function summarize(array $record): array {
		$raw = $this->mapAt(record: $record, key: 'rawRequest');
		$applicant = $this->mapAt(record: $record, key: 'initiatiefnemer');
		if ($applicant === []) {
			$applicant = $this->mapAt(record: $raw, key: 'initiatiefnemer');
		}

		return [
			'identifier' => $this->firstText(records: [$record, $raw], keys: ['identificatie', 'verzoeknummer', 'requestId']),
			'status' => $this->firstText(records: [$record], keys: ['status']),
			'submitted' => $this->firstText(records: [$record, $raw], keys: ['indieningsdatum', 'submissionDate']),
			'location' => $this->locationOf(record: $record, raw: $raw),
			'applicant' => $this->firstText(records: [$applicant], keys: ['naam', 'name']),
			'applicantType' => $this->firstText(records: [$applicant], keys: ['type']),
			'competentAuthority' => $this->firstText(records: [$record, $raw], keys: ['bevoegdGezag']),
			'activities' => $this->activitiesOf(record: $record, raw: $raw),
		];
	}//end summarize()

	/**
	 * The address of the location the request is for.
	 *
	 * @param array<string, mixed> $record The intake record.
	 * @param array<string, mixed> $raw    Its raw request, when integriq kept one.
	 *
	 * @return string
	 */
	private function locationOf(array $record, array $raw): string {
		foreach ([$record['locatie'] ?? null, $raw['locatie'] ?? null] as $location) {
			if (is_string($location) === true && trim($location) !== '') {
				return trim($location);
			}

			if (is_array($location) === true) {
				$text = $this->firstText(records: [$location], keys: ['adres', 'naam', 'identificatie']);
				if ($text !== '') {
					return $text;
				}
			}
		}

		return '';
	}//end locationOf()

	/**
	 * The request's activities, with the rule qualification each carries.
	 *
	 * @param array<string, mixed> $record The intake record.
	 * @param array<string, mixed> $raw    Its raw request, when integriq kept one.
	 *
	 * @return list<array{name: string, group: string, ruleQualification: string}>
	 */
	private function activitiesOf(array $record, array $raw): array {
		$activities = [];
		foreach ([$record['mappedActivities'] ?? null, $record['activiteiten'] ?? null, $raw['activiteiten'] ?? null] as $list) {
			if (is_array($list) === true && $list !== []) {
				foreach ($list as $entry) {
					$activities[] = $this->activityOf(entry: $entry);
				}

				break;
			}
		}

		return array_values(array_filter($activities, static fn (array $activity): bool => $activity['name'] !== ''));
	}//end activitiesOf()

	/**
	 * One activity: a reference keeps itself as the name.
	 *
	 * @param mixed $entry The activity entry: an object, or a reference.
	 *
	 * @return array{name: string, group: string, ruleQualification: string}
	 */
	private function activityOf(mixed $entry): array {
		if (is_array($entry) === false) {
			$name = '';
			if (is_scalar($entry) === true) {
				$name = trim((string)$entry);
			}

			return ['name' => $name, 'group' => '', 'ruleQualification' => ''];
		}

		return [
			'name' => $this->firstText(records: [$entry], keys: ['activityName', 'naam', 'name', 'activityId', 'code', 'identificatie', 'imowId']),
			'group' => $this->firstText(records: [$entry], keys: ['activiteitgroep', 'activityGroup', 'group']),
			'ruleQualification' => $this->firstText(records: [$entry], keys: ['regelkwalificatie', 'ruleQualification']),
		];
	}//end activityOf()

	/**
	 * The first non-empty text among the keys of the records, in order.
	 *
	 * @param list<array<string, mixed>> $records The records to look in.
	 * @param list<string>               $keys    The keys, most specific first.
	 *
	 * @return string
	 */
	private function firstText(array $records, array $keys): string {
		foreach ($records as $record) {
			foreach ($keys as $key) {
				$value = $record[$key] ?? null;
				if (is_scalar($value) === true && trim((string)$value) !== '') {
					return trim((string)$value);
				}
			}
		}

		return '';
	}//end firstText()

	/**
	 * The map at a key, or none.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string               $key    The key.
	 *
	 * @return array<string, mixed>
	 */
	private function mapAt(array $record, string $key): array {
		$value = $record[$key] ?? null;
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end mapAt()
}//end class
