<?php

/**
 * MandaatCheckService edge-case unit tests
 *
 * The paths without a configured store (no mandate or role schema), the
 * failing role lookup that fails closed, and the per-user mandate listing
 * with its unilateral flag.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-02-authorization-engine/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\ConflictOfInterestService;
use OCA\Dossiq\Service\MandaatCheckService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An object service answering slug searches per schema and recording them.
 */
class MandaatEdgesObjectServiceDouble {

	/**
	 * Every search, in order, as [register, schema, filters].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	public array $searches = [];

	/**
	 * Schemas whose search throws.
	 *
	 * @var array<int, string>
	 */
	public array $failingSchemas = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows per schema.
	 */
	public function __construct(
		public array $rows = [],
	) {
	}//end __construct()

	/**
	 * The slug search OpenRegister's released versions expose.
	 *
	 * @param string               $registerSlug  The register.
	 * @param string               $schemaSlug    The schema.
	 * @param array<string, mixed> $filters       The filters.
	 * @param bool                 $_rbac         RBAC.
	 * @param bool                 $_multitenancy Multitenancy.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$this->searches[] = [$registerSlug, $schemaSlug, $filters];
		if (in_array($schemaSlug, $this->failingSchemas, true) === true) {
			throw new RuntimeException('register offline');
		}

		return ($this->rows[$schemaSlug] ?? []);
	}//end searchObjectsBySlug()
}//end class

/**
 * Edge cases of MandaatCheckService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\MandaatCheckService::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\MandateConditions::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\MandateRows::class)]
#[UsesClass(\OCA\Dossiq\Service\ConflictOfInterestService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MandaatCheckServiceEdgesTest extends TestCase {

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the given object service and config.
	 *
	 * @param object|null           $objectService The object service, or null.
	 * @param array<string, string> $config        Config values.
	 *
	 * @return MandaatCheckService The service.
	 */
	private function service(?object $objectService, array $config): MandaatCheckService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($config[$key] ?? '')
		);

		return new MandaatCheckService(
			$settings,
			$this->logger,
			new ConflictOfInterestService($this->createMock(LoggerInterface::class)),
		);
	}//end service()

	/**
	 * The full config.
	 *
	 * @return array<string, string> Config values.
	 */
	private static function fullConfig(): array {
		return [
			'register' => 'dossiq',
			'mandaat_schema' => 'mandate',
			'medewerker_rol_toewijzing_schema' => 'roleAssignment',
		];
	}//end fullConfig()

	/**
	 * Without a mandate schema there are no active rows, and nothing is searched.
	 *
	 * @return void
	 */
	public function testActiveRowsWithoutAMandateSchemaIsEmpty(): void {
		$objects = new MandaatEdgesObjectServiceDouble(['mandate' => [['id' => 'm-1']]]);
		$config = self::fullConfig();
		unset($config['mandaat_schema']);
		$service = $this->service($objects, $config);

		$this->assertSame([], $service->activeRows(new DateTimeImmutable('2026-12-01'), ['decisionType' => 'x']));
		$this->assertSame([], $service->getApplicableMandaten('wmo-toekenning', ''));
		$this->assertSame([], $objects->searches);
	}//end testActiveRowsWithoutAMandateSchemaIsEmpty()

	/**
	 * Without an object service no role resolves and nothing applies to the user.
	 *
	 * @return void
	 */
	public function testNoObjectServiceResolvesNoRole(): void {
		$service = $this->service(null, self::fullConfig());

		$this->assertNull($service->resolveUserRole('pieter', new DateTimeImmutable('2026-12-01')));
		$this->assertSame([], $service->getApplicableForUser('pieter', 'wmo', 'wmo-toekenning'));
	}//end testNoObjectServiceResolvesNoRole()

	/**
	 * Without a role-assignment schema the role lookup answers null, unsearched.
	 *
	 * @return void
	 */
	public function testNoRoleSchemaResolvesNoRole(): void {
		$objects = new MandaatEdgesObjectServiceDouble(['roleAssignment' => [['roleId' => 'rol-a']]]);
		$config = self::fullConfig();
		unset($config['medewerker_rol_toewijzing_schema']);

		$this->assertNull($this->service($objects, $config)->resolveUserRole('pieter', new DateTimeImmutable('2026-12-01')));
		$this->assertSame([], $objects->searches);
	}//end testNoRoleSchemaResolvesNoRole()

	/**
	 * A failing role lookup is logged as an error and answers no role (fail closed).
	 *
	 * @return void
	 */
	public function testAFailingRoleLookupFailsClosedAndLogs(): void {
		$objects = new MandaatEdgesObjectServiceDouble();
		$objects->failingSchemas = ['roleAssignment'];
		$this->logger->expects($this->once())->method('error')->with(
			'MandaatCheckService.resolveUserRole lookup failed (fail-closed)',
			['userId' => 'pieter', 'error' => 'register offline']
		);

		$role = $this->service($objects, self::fullConfig())->resolveUserRole('pieter', new DateTimeImmutable('2026-12-01'));

		$this->assertNull($role);
		$this->assertSame([['dossiq', 'roleAssignment', ['userId' => 'pieter']]], $objects->searches);
	}//end testAFailingRoleLookupFailsClosedAndLogs()

	/**
	 * A role lookup that throws denies the mandate check itself.
	 *
	 * The resolver answering no role is only half of failing closed: the one
	 * caller must read that as "not competent", not as a reason to look further.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md#a-transient-backend-error-denies-the-role-gated-action
	 */
	public function testAFailingRoleLookupDeniesTheMandateCheck(): void {
		$objects = new MandaatEdgesObjectServiceDouble(['mandate' => [['id' => 'm-1', 'mandateeRole' => 'rol-a']]]);
		$objects->failingSchemas = ['roleAssignment'];
		$this->logger->expects($this->once())->method('error')->with(
			'MandaatCheckService.resolveUserRole lookup failed (fail-closed)',
			['userId' => 'pieter', 'error' => 'register offline']
		);

		$verdict = $this->service($objects, self::fullConfig())->isAuthorized(
			userId: 'pieter',
			decisionType: 'besluit',
			caseId: 'case-1',
			caseProperties: [],
			decisionDate: new DateTimeImmutable('2026-12-01')
		);

		$this->assertFalse($verdict['authorized']);
		$this->assertSame(MandaatCheckService::REDEN_NIET_BEVOEGD, $verdict['reason']);
		$this->assertArrayNotHasKey('mandaatId', $verdict);
	}//end testAFailingRoleLookupDeniesTheMandateCheck()

	/**
	 * A user without an active role on today's date has no applicable mandates.
	 *
	 * @return void
	 */
	public function testApplicableForUserWithoutAnActiveRoleIsEmpty(): void {
		$objects = new MandaatEdgesObjectServiceDouble(
			[
				'roleAssignment' => [['roleId' => 'rol-a', 'validFrom' => '2000-01-01', 'validUntil' => '2001-01-01']],
				'mandate' => [['id' => 'm-1', 'mandateeRole' => 'rol-a']],
			]
		);

		$this->assertSame([], $this->service($objects, self::fullConfig())->getApplicableForUser('pieter'));
		$this->assertSame(['roleAssignment'], array_column($objects->searches, 1));
	}//end testApplicableForUserWithoutAnActiveRoleIsEmpty()

	/**
	 * A role assignment without a role id counts as no role.
	 *
	 * @return void
	 */
	public function testARoleWithoutAnIdCountsAsNoRole(): void {
		$objects = new MandaatEdgesObjectServiceDouble(
			[
				'roleAssignment' => [['allocationType' => 'primair']],
				'mandate' => [['id' => 'm-1']],
			]
		);

		$this->assertSame([], $this->service($objects, self::fullConfig())->getApplicableForUser('pieter'));
		$this->assertSame(['roleAssignment'], array_column($objects->searches, 1));
	}//end testARoleWithoutAnIdCountsAsNoRole()

	/**
	 * The user's mandates: their role's (unilateral), role-less ones (not
	 * unilateral); other roles' and non-matching types are left out.
	 *
	 * @return void
	 */
	public function testApplicableForUserFiltersToTheRoleAndFlagsUnilateral(): void {
		$objects = new MandaatEdgesObjectServiceDouble(
			[
				'roleAssignment' => [
					['roleId' => 'rol-tijdelijk', 'allocationType' => 'tijdelijk'],
					['roleId' => 'rol-a', 'allocationType' => 'primair'],
				],
				'mandate' => [
					['id' => 'm-own', 'mandateeRole' => 'rol-a', 'terms' => ['decisionTypes' => ['wmo-toekenning']]],
					['id' => 'm-open', 'terms' => ['caseTypes' => ['wmo']]],
					['id' => 'm-other', 'mandateeRole' => 'rol-b'],
					['id' => 'm-type', 'mandateeRole' => 'rol-a', 'terms' => ['decisionTypes' => ['omgevingsvergunning']]],
					['id' => 'm-case', 'mandateeRole' => 'rol-a', 'terms' => ['caseTypes' => ['jeugd']]],
					['id' => 'm-expired', 'mandateeRole' => 'rol-a', 'validUntil' => '2000-01-01'],
				],
			]
		);

		$rows = $this->service($objects, self::fullConfig())->getApplicableForUser('pieter', 'wmo', 'wmo-toekenning');

		$this->assertSame(
			[
				['id' => 'm-own', 'mandateeRole' => 'rol-a', 'terms' => ['decisionTypes' => ['wmo-toekenning']], 'unilateral' => true],
				['id' => 'm-open', 'terms' => ['caseTypes' => ['wmo']], 'unilateral' => false],
			],
			$rows
		);
		$this->assertSame(
			[
				['dossiq', 'roleAssignment', ['userId' => 'pieter']],
				['dossiq', 'mandate', ['status' => 'active']],
			],
			$objects->searches
		);
	}//end testApplicableForUserFiltersToTheRoleAndFlagsUnilateral()
}//end class
