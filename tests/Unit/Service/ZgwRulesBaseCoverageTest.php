<?php

/**
 * ZgwRulesBase helper coverage tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\FieldValidator;
use OCA\Dossiq\Service\Outbound\OutboundUrlGuard;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\ZgwRulesBase;
use OCA\Dossiq\Tests\Unit\Service\Outbound\OutboundFakes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The base's validator and lookup delegations, and a fetch whose request fails.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwRulesBase::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleLookups::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwReferenceResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Outbound\OutboundUrlGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Outbound\HostResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\FieldValidator::class)]
class ZgwRulesBaseCoverageTest extends TestCase {
	use OutboundFakes;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * A rules subclass exposing the protected helpers, with a fetch that fails.
	 *
	 * @param OutboundUrlGuard|null $guard The outbound guard the fetch uses.
	 *
	 * @return ZgwRulesBase
	 */
	private function rules(?OutboundUrlGuard $guard = null): ZgwRulesBase {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$rules        = new class(
			logger: $this->logger,
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			fieldValidator: new FieldValidator()
		) extends ZgwRulesBase {
			/**
			 * The guard handed to fetches.
			 *
			 * @var OutboundUrlGuard|null
			 */
			public ?OutboundUrlGuard $fakeGuard = null;

			/**
			 * The guard.
			 *
			 * @return OutboundUrlGuard
			 */
			protected function outboundGuard(): OutboundUrlGuard {
				return $this->fakeGuard;
			}//end outboundGuard()

			/**
			 * Fail the request.
			 *
			 * @param string               $url     The URL.
			 * @param array<string, mixed> $options The options.
			 *
			 * @return string
			 */
			protected function httpGet(string $url, array $options): string {
				throw new RuntimeException('connection reset');
			}//end httpGet()

			/**
			 * Expose the fetch.
			 *
			 * @param string $url The URL.
			 *
			 * @return array<string, mixed>|null
			 */
			public function fetch(string $url): ?array {
				return $this->fetchExternalUrl(url: $url);
			}//end fetch()

			/**
			 * Expose the UUID check.
			 *
			 * @param string $value The value.
			 *
			 * @return boolean
			 */
			public function uuid(string $value): bool {
				return $this->isUuid(value: $value);
			}//end uuid()

			/**
			 * Expose the date check.
			 *
			 * @param string $value The value.
			 *
			 * @return boolean
			 */
			public function date(string $value): bool {
				return $this->isValidDate(value: $value);
			}//end date()

			/**
			 * Expose the field lookup.
			 *
			 * @param string $field The field.
			 * @param string $value The value.
			 *
			 * @return array<string>
			 */
			public function allBy(string $field, string $value): array {
				return $this->findAllObjectsByField(register: 'zgw', schema: 'zaak', field: $field, value: $value);
			}//end allBy()
		};
		$rules->fakeGuard = $guard;

		return $rules;
	}//end rules()

	/**
	 * The UUID and date checks answer as the field validator does.
	 *
	 * @return void
	 */
	public function testUuidAndDateChecksDelegateToTheValidator(): void {
		$rules = $this->rules();

		$this->assertTrue(condition: $rules->uuid(value: '123e4567-e89b-12d3-a456-426614174000'));
		$this->assertFalse(condition: $rules->uuid(value: 'not-a-uuid'));
		$this->assertTrue(condition: $rules->date(value: '2026-02-28'));
		$this->assertFalse(condition: $rules->date(value: '2026-02-30'));
	}//end testUuidAndDateChecksDelegateToTheValidator()

	/**
	 * The field lookup answers the ids the request's object service finds.
	 *
	 * @return void
	 */
	public function testFieldLookupAnswersTheMatchingIds(): void {
		$rules = $this->rules();
		$this->assertSame(expected: [], actual: $rules->allBy(field: 'identificatie', value: 'Z-1'));

		$store = new class {
			/**
			 * The query asked for.
			 *
			 * @var array<string, mixed>
			 */
			public array $asked = [];

			/**
			 * Build the query.
			 *
			 * @param array<string, mixed> $requestParams The params.
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				$this->asked = [$requestParams, $register, $schema];
				return $requestParams;
			}//end buildSearchQuery()

			/**
			 * Search.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => [['id' => 'zaak-1'], ['@self' => ['id' => 'zaak-2']]]];
			}//end searchObjectsPaginated()
		};
		$rules->setContext(objectService: $store, mappingConfig: null);

		$this->assertSame(expected: ['zaak-1', 'zaak-2'], actual: $rules->allBy(field: 'identificatie', value: 'Z-1'));
		$this->assertSame(expected: [['identificatie' => 'Z-1', '_limit' => 100], 'zgw', 'zaak'], actual: $store->asked);
	}//end testFieldLookupAnswersTheMatchingIds()

	/**
	 * A fetch whose request fails is logged with its URL and answers null.
	 *
	 * @return void
	 */
	public function testFailingFetchIsLoggedAndAnswersNull(): void {
		$url   = 'https://selectielijst.example.com/api/v1/resultaten/1';
		$rules = $this->rules(guard: $this->guard(names: ['selectielijst.example.com' => ['93.184.216.34']]));
		$this->logger->expects($this->once())->method('warning')->with(
			'Failed to fetch external URL: connection reset',
			['url' => $url]
		);

		$this->assertNull(actual: $rules->fetch(url: $url));
	}//end testFailingFetchIsLoggedAndAnswersNull()
}//end class
