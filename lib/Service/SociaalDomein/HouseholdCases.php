<?php

/**
 * The other cases of a household, as the case page shows them.
 *
 * Board DqSocialDomain draws "Andere zaken van dit huishouden" on a social
 * domain case: the cases of the people in the case's family plan. Two kinds of
 * row, kept apart:
 *
 * - A case in THIS domain that the reader may open is shown in full: its
 *   number, title, case type and status, and a link.
 * - A case in ANOTHER domain is never read here. It appears only after the
 *   reader looked it up on a chosen ground, through
 *   {@see CrossDomainExistence::lookUp()}, which logs every lookup and answers
 *   with nothing but `exists`, `domain` and `contact`. Those three fields are
 *   all such a row carries.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\SociaalDomein
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\SociaalDomein;

use OCA\Dossiq\Kernel\Contracts\HouseholdCasesInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\TrustedRevealRead;
use Override;

/**
 * Builds the household rows of a case.
 *
 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
 */
class HouseholdCases implements HouseholdCasesInterface {
	/**
	 * The case type categories of each domain, as the case types spell them.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const DOMAIN_CATEGORIES = SociaalDomeinStore::DOMAIN_CATEGORIES;

	/**
	 * Constructor.
	 *
	 * @param SociaalDomeinStore   $store     The one reader of the social domain register.
	 * @param CrossDomainExistence $existence The logged cross-domain lookup.
	 * @param TrustedRevealRead    $trusted   Runs the read that shows the BSN.
	 */
	public function __construct(
		private readonly SociaalDomeinStore $store,
		private readonly CrossDomainExistence $existence,
		private readonly TrustedRevealRead $trusted = new TrustedRevealRead(),
	) {
	}//end __construct()

	/**
	 * The BSNs of the people in the case's family plan, the case's own requester left in.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<int, string> The BSNs, or none without a plan.
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	#[Override]
	public function householdBsns(array $case): array {
		$plan = $this->planOf(case: $case);
		if ($plan === null) {
			return [];
		}

		$bsns = [];
		foreach ((array)($plan['gezinsleden'] ?? []) as $member) {
			if (is_array($member) === false) {
				continue;
			}

			$bsn = trim((string)($member['bsn'] ?? ''));
			if ($bsn !== '') {
				$bsns[$bsn] = true;
			}
		}

		// A numeric BSN comes back from array_keys() as an int; a BSN is a string.
		return array_map('strval', array_keys($bsns));
	}//end householdBsns()

	/**
	 * The case's family plan: the one it names, else the newest plan that names
	 * the case, as the plan card finds it (family-plan-by-case).
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed>|null The plan, or null without one.
	 *
	 * @spec openspec/changes/archive/2026-11-26-family-plan-by-case/tasks.md
	 */
	private function planOf(array $case): ?array {
		$named = trim((string)($case['gezinsplanId'] ?? ''));
		if ($named !== '') {
			return $this->store->read(schema: 'gezinsplan', id: $named);
		}

		$caseId = trim((string)($case['id'] ?? ''));
		if ($caseId === '') {
			return null;
		}

		$plans = $this->store->rows(schema: 'gezinsplan', filters: ['caseId' => $caseId]);
		if ($plans === []) {
			return null;
		}

		usort(
			$plans,
			static fn (array $one, array $two): int => strcmp((string)($two['preparedDate'] ?? ''), (string)($one['preparedDate'] ?? ''))
		);

		return $plans[0];
	}//end planOf()

	/**
	 * The domain a case type category belongs to, or '' when it is none of the three.
	 *
	 * @param string $category The case type category.
	 *
	 * @return string The domain.
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	public function domainOf(string $category): string {
		return $this->store->domainOfCategory(category: $category);
	}//end domainOf()

	/**
	 * The domain of a case, from its case type's category, or '' when none of the three.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The domain.
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	#[Override]
	public function ownDomain(array $case): string {
		$cache = [];
		$type  = $this->caseType(id: (string)($case['caseType'] ?? ''), cache: $cache);

		return $this->domainOf(category: trim((string)($type['category'] ?? '')));
	}//end ownDomain()

	/**
	 * The household's other cases in this case's own domain (its case type
	 * category) that the reader may open.
	 *
	 * @param array<string, mixed>   $case    The case the page shows.
	 * @param array<int, string>     $bsns    The household's BSNs.
	 * @param callable(string): bool $canRead Whether the reader may open a case.
	 *
	 * @return array<int, array<string, mixed>> One row per case: `caseId`,
	 *         `identifier`, `title`, `caseTypeTitle`, `statusLabel`,
	 *         `statusRole`, `access` (`full`).
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	#[Override]
	public function sameDomain(array $case, array $bsns, callable $canRead): array {
		$caseTypes = [];
		$ownType   = $this->caseType(id: (string)($case['caseType'] ?? ''), cache: $caseTypes);
		$category  = trim((string)($ownType['category'] ?? ''));
		if ($category === '') {
			return [];
		}

		$rows = [];
		foreach ($this->householdCasesOf(bsns: $bsns, ownId: (string)($case['id'] ?? '')) as $otherId => $other) {
			if ($canRead((string)$otherId) !== true) {
				continue;
			}

			$type = $this->caseType(id: (string)($other['caseType'] ?? ''), cache: $caseTypes);
			if (trim((string)($type['category'] ?? '')) === $category) {
				$rows[$otherId] = $this->row(case: $other, caseType: $type);
			}
		}

		return array_values($rows);
	}//end sameDomain()

	/**
	 * The other cases of every person registered under the household's BSNs, by id, first seen first.
	 *
	 * @param array<int, string> $bsns  The household's BSNs.
	 * @param string             $ownId The case the page shows, left out.
	 *
	 * @return array<string, array<string, mixed>> The cases by id; a case two people share appears once.
	 */
	private function householdCasesOf(array $bsns, string $ownId): array {
		$cases = [];
		foreach ($bsns as $bsn) {
			// The BSN is shown only on request in OpenRegister; finding people by it is trusted server work.
			$people = $this->trusted->run(fn () => $this->store->rows(schema: 'brpPerson', filters: ['citizenServiceNumber' => $bsn]));
			foreach ($people as $person) {
				foreach ($this->casesOf(personId: (string)($person['id'] ?? '')) as $other) {
					$cases[(string)($other['id'] ?? '')] ??= $other;
				}
			}
		}

		unset($cases[$ownId]);

		return $cases;
	}//end householdCasesOf()

	/**
	 * Read the case a page shows.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The case, or null when it does not resolve.
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md
	 */
	#[Override]
	public function readCase(string $caseId): ?array {
		return $this->store->read(schema: 'case', id: $caseId);
	}//end readCase()

	/**
	 * The cases a person brought in, each with an id.
	 *
	 * @param string $personId The BRP person uuid.
	 *
	 * @return array<int, array<string, mixed>> The cases.
	 */
	private function casesOf(string $personId): array {
		if ($personId === '') {
			return [];
		}

		return array_values(
			array_filter(
				$this->store->rows(schema: 'case', filters: ['initiatorSourceId' => $personId]),
				static fn (array $row): bool => (string)($row['id'] ?? '') !== ''
			)
		);
	}//end casesOf()

	/**
	 * A same-domain row, in full.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param array<string, mixed> $caseType Its case type.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $case, array $caseType): array {
		return [
			'caseId'        => (string)$case['id'],
			'identifier'    => (string)($case['identifier'] ?? ''),
			'title'         => (string)($case['title'] ?? ''),
			'caseTypeTitle' => (new LanguageMapText())->textOf(value: ($caseType['title'] ?? null)),
			'statusLabel'   => (string)($case['statusPublicLabel'] ?? ''),
			'statusRole'    => (string)($case['statusRole'] ?? ''),
			'access'        => 'full',
		];
	}//end row()

	/**
	 * Look the household up in the other domains, on a chosen ground: one
	 * logged lookup per person, and nothing but `exists`, `domain` and
	 * `contact` per domain that holds an open case.
	 *
	 * @param array<int, string> $bsns      The household's BSNs.
	 * @param string             $ownDomain The case's own domain, which is left out.
	 * @param string             $ground    The chosen ground.
	 * @param string             $requester The uid of whoever is asking.
	 *
	 * @return array<int, array{exists: bool, domain: string, contact: string}> One row per domain and contact.
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-another-domain-answers-only-that-a-case-exists-req-xdv-01
	 */
	#[Override]
	public function otherDomains(array $bsns, string $ownDomain, string $ground, string $requester): array {
		$this->existence->assertGround(ground: $ground);

		return $this->foundElsewhere(bsns: $bsns, asking: ['ownDomain' => $ownDomain, 'ground' => $ground, 'requester' => $requester]);
	}//end otherDomains()

	/**
	 * The other domains that know the household, once per domain and contact.
	 *
	 * @param array<int, string>    $bsns   The BSNs of the household.
	 * @param array<string, string> $asking The asking domain, the ground and the requester.
	 *
	 * @return array<int, array{exists: bool, domain: string, contact: string}>
	 */
	private function foundElsewhere(array $bsns, array $asking): array {
		$rows = [];
		foreach ($bsns as $bsn) {
			$answers = $this->existence->lookUp(bsn: $bsn, ownDomain: $asking['ownDomain'], ground: $asking['ground'], requester: $asking['requester']);
			foreach ($answers as $found) {
				$row = [
					'exists'  => (bool)($found['exists'] ?? false),
					'domain'  => (string)($found['domain'] ?? ''),
					'contact' => (string)($found['contact'] ?? ''),
				];
				$rows[$row['domain'] . '|' . $row['contact']] = $row;
			}
		}

		return array_values($rows);
	}//end foundElsewhere()

	/**
	 * A case type, read once per request.
	 *
	 * @param string                              $id    The case type uuid.
	 * @param array<string, array<string, mixed>> $cache The case types read so far.
	 *
	 * @return array<string, mixed> The case type, or an empty array.
	 */
	private function caseType(string $id, array &$cache): array {
		if ($id === '') {
			return [];
		}

		if (array_key_exists($id, $cache) === false) {
			$cache[$id] = ($this->store->read(schema: 'caseType', id: $id) ?? []);
		}

		return $cache[$id];
	}//end caseType()
}//end class
