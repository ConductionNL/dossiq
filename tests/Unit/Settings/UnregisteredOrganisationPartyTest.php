<?php

/**
 * An organisation without a Dutch registry entry is a party: the schema needs
 * no registry number, the case leaf reads it, and La Frankendesk's Stadt
 * Freiburg is one, requester of its three cases.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/organisation-without-registry-entry/specs/case-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Kernel\Contracts\CaseLeafProviderInterface;
use OCA\Dossiq\Service\People\RequesterProjection;
use PHPUnit\Framework\TestCase;

/**
 * The unregisteredOrganisation party set and its use in the frankendesk set.
 */
class UnregisteredOrganisationPartyTest extends TestCase {

	private const ROOT = __DIR__.'/../../../lib/Settings';

	/**
	 * The decoded JSON file.
	 *
	 * @param string $path Path under lib/Settings.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function json(string $path): array {
		$decoded = json_decode((string)file_get_contents(self::ROOT.'/'.$path), true);
		self::assertIsArray(actual: $decoded, message: $path.' is not valid JSON');

		return $decoded;
	}//end json()

	/**
	 * The schema needs a name only, provides ns#Requester, carries a master entity ref and is in the register.
	 *
	 * @return void
	 */
	public function testTheSchemaNeedsNoRegistryNumber(): void {
		$fragment = $this->json(path: 'register.d/25-unregistered-organisation.json');
		$schema   = $fragment['components']['schemas']['unregisteredOrganisation'];

		self::assertSame(expected: ['name'], actual: $schema['required']);
		self::assertArrayHasKey(key: 'masterEntityRef', array: $schema['properties']);
		self::assertArrayNotHasKey(key: 'x-openregister-registry', array: $schema);
		self::assertContains(needle: 'https://openregister.app/ns#Requester', haystack: $schema['configuration']['implements']);
		self::assertContains(needle: 'unregisteredOrganisation', haystack: $fragment['components']['registers']['dossiq']['schemas']);
	}//end testTheSchemaNeedsNoRegistryNumber()

	/**
	 * The case leaf and the projection read the set after the two registry sets.
	 *
	 * @return void
	 */
	public function testTheSetIsReadAfterTheRegistrySets(): void {
		self::assertSame(
			expected: ['brpPerson', 'kvkCompany', 'unregisteredOrganisation'],
			actual: CaseLeafProviderInterface::PARTY_SCHEMAS
		);
		self::assertSame(
			expected: ['brpPerson', 'kvkCompany', 'unregisteredOrganisation'],
			actual: array_keys(RequesterProjection::SETS)
		);
	}//end testTheSetIsReadAfterTheRegistrySets()

	/**
	 * Stadt Freiburg is an unregistered organisation with the master entity ref Pipelinq's client carries, and requests its three cases.
	 *
	 * @return void
	 */
	public function testFreiburgRequestsItsThreeCases(): void {
		$set      = $this->json(path: 'example-sets/frankendesk.json');
		$keys     = array_column($set['objects'], 'key');
		$byKey    = array_combine($keys, $set['objects']);
		$freiburg = $byKey['fd-organisatie-freiburg'];

		self::assertSame(expected: 'unregisteredOrganisation', actual: $freiburg['schema']);
		self::assertSame(expected: '6b766b00-0000-4000-8002-000000000087', actual: $freiburg['data']['masterEntityRef']);
		self::assertArrayNotHasKey(key: 'kvkNumber', array: $freiburg['data']);

		$requested = [];
		foreach ($set['objects'] as $position => $object) {
			if (($object['data']['requester'] ?? null) === '{{object:fd-organisatie-freiburg.id}}') {
				$requested[] = $object['data']['identifier'];
				self::assertGreaterThan(expected: array_search('fd-organisatie-freiburg', $keys, true), actual: $position);
			}
		}

		sort($requested);
		self::assertSame(expected: ['2026-0401', '2026-0412', '2026-0420'], actual: $requested);
	}//end testFreiburgRequestsItsThreeCases()
}//end class
