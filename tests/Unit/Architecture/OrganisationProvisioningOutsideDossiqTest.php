<?php

/**
 * Provisioning an organisation is OpenRegister's call, and dossiq takes no part in it.
 *
 * A tenant is an OpenRegister Organisation. The admin activates it with
 * OpenRegister's own `PUT /api/organisations/{uuid}/activate`: the manifest's
 * lifecycle actions call that endpoint directly, dossiq has no route of its
 * own that activates or provisions an organisation, and no PHP class under
 * lib/ calls OpenRegister's lifecycle endpoints for it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
class OrganisationProvisioningOutsideDossiqTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * The manifest fragment that carries the organisation lifecycle actions.
	 *
	 * @var string
	 */
	private const ORGANISATIONS_FRAGMENT = 'src/manifest.d/67-environment-organisations.json';

	/**
	 * OpenRegister's activate endpoint, as the manifest addresses it.
	 *
	 * @var string
	 */
	private const OPENREGISTER_ACTIVATE = '/apps/openregister/api/organisations/@objectId/activate';

	/**
	 * Every api-call action in a decoded manifest fragment, wherever it is nested.
	 *
	 * @param mixed $node A decoded JSON value.
	 *
	 * @return list<array<string, mixed>> The actions.
	 */
	private static function apiCalls(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		$found = [];
		if (($node['type'] ?? null) === 'api-call' && isset($node['url']) === true) {
			$found[] = $node;
		}

		foreach ($node as $child) {
			$found = array_merge($found, self::apiCalls(node: $child));
		}

		return $found;
	}//end apiCalls()

	/**
	 * The manifest's activate action is OpenRegister's PUT, with no dossiq route in between.
	 *
	 * @return void
	 */
	public function testTheActivateActionCallsOpenRegisterDirectly(): void {
		$fragment = json_decode(
			json: (string) file_get_contents(filename: self::ROOT.'/'.self::ORGANISATIONS_FRAGMENT),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		$activate = array_values(
			array_filter(
				self::apiCalls(node: $fragment),
				static fn (array $action): bool => str_ends_with(haystack: (string) $action['url'], needle: '/activate')
			)
		);

		$this->assertNotSame(expected: [], actual: $activate, message: 'The organisations page has an activate action.');
		foreach ($activate as $action) {
			$this->assertSame(expected: self::OPENREGISTER_ACTIVATE, actual: $action['url']);
			$this->assertSame(expected: 'PUT', actual: $action['method'] ?? null);
		}
	}//end testTheActivateActionCallsOpenRegisterDirectly()

	/**
	 * Dossiq declares no route of its own that activates or provisions an organisation.
	 *
	 * The onboarding go-live route (`/api/saas/tenants/{tenantId}/onboarding/activate`)
	 * is dossiq's own onboarding step and writes no organisation status, so it is
	 * not an organisation route.
	 *
	 * @return void
	 */
	public function testNoDossiqRouteActivatesOrProvisionsAnOrganisation(): void {
		$routes = require self::ROOT.'/appinfo/routes.php';

		$offending = [];
		foreach ($routes as $group) {
			foreach ($group as $route) {
				$url = (string) ($route['url'] ?? '');
				if (preg_match('#/organisations?/[^/]+/(activate|provision|deprovision)\b#', $url) === 1) {
					$offending[] = $url;
				}
			}
		}

		$this->assertSame(expected: [], actual: $offending);
	}//end testNoDossiqRouteActivatesOrProvisionsAnOrganisation()

	/**
	 * No PHP class under lib/ calls OpenRegister's organisation lifecycle endpoints.
	 *
	 * Comments that name the endpoint are allowed; a string literal that builds
	 * the call is not.
	 *
	 * @return void
	 */
	public function testNoClassUnderLibCallsTheOrganisationLifecycleEndpoints(): void {
		$offending = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT.'/lib'));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			foreach (token_get_all((string) file_get_contents(filename: $file->getPathname())) as $token) {
				if (is_array($token) === true
					&& $token[0] === T_CONSTANT_ENCAPSED_STRING
					&& preg_match('#organisations/.*/(activate|provision|deprovision)#', $token[1]) === 1
				) {
					$offending[] = $file->getFilename().': '.$token[1];
				}
			}
		}

		$this->assertSame(expected: [], actual: $offending);
	}//end testNoClassUnderLibCallsTheOrganisationLifecycleEndpoints()
}//end class
