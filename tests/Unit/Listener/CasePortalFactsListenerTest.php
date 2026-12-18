<?php

/**
 * CasePortalFactsListener tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CasePortalFactsListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A case carries the facts its case type shows the resident.
 */
class CasePortalFactsListenerTest extends TestCase {

	private const SCHEMA = '41';

	private const DEFINITIONS = [
		['name' => 'onderwerp', 'title' => ['nl' => 'Onderwerp'], 'order' => 1, 'propertyType' => 'string', 'portalVisible' => true],
		['name' => 'verzoekerEmail', 'title' => ['nl' => 'E-mail verzoeker'], 'order' => 3],
	];

	/**
	 * The listener over a store holding the definitions (or failing, or absent).
	 *
	 * @param string               $store  'ok', 'fails' or 'none'.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CasePortalFactsListener
	 */
	private function listener(string $store = 'ok', ?LoggerInterface $logger = null): CasePortalFactsListener {
		$objects = new class ($store === 'fails', self::DEFINITIONS) {
			/** @var array<int, array> */
			public array $asked = [];

			public function __construct(private bool $fails, private array $rows) {
			}

			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->asked[] = $query;
				if ($this->fails === true) {
					throw new RuntimeException('store down');
				}

				return $this->rows;
			}
		};

		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($store === 'none' ? null : $objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'case_schema' => self::SCHEMA,
				'register' => '5',
				'property_definition_schema' => '42',
				default => '',
			}
		);

		return new CasePortalFactsListener(
			settingsService: $settings,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A case object.
	 *
	 * @param array  $payload The case.
	 * @param string $schema  Its schema.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('case-1');

		return $entity;
	}//end entity()

	/**
	 * A new case with properties carries the marked ones as facts.
	 *
	 * @return void
	 */
	public function testANewCaseCarriesItsMarkedProperties(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: [
			'caseType' => 'ct-woo',
			'properties' => [['name' => 'onderwerp', 'value' => 'Wdto'], ['name' => 'verzoekerEmail', 'value' => 'e@example.org']],
		]));
		$this->listener()->handle($event);

		$this->assertSame(
			expected: ['portalFacts' => [['label' => 'Onderwerp', 'value' => 'Wdto', 'render' => 'text']]],
			actual: $event->getModifiedData()
		);
	}//end testANewCaseCarriesItsMarkedProperties()

	/**
	 * Facts that did not change leave the save alone; a cleared property clears its fact.
	 *
	 * @return void
	 */
	public function testTheFactsFollowTheProperties(): void {
		$same = new ObjectUpdatingEvent($this->entity(payload: [
			'caseType' => 'ct-woo',
			'properties' => [['name' => 'onderwerp', 'value' => 'Wdto']],
			'portalFacts' => [['label' => 'Onderwerp', 'value' => 'Wdto', 'render' => 'text']],
		]));
		$this->listener()->handle($same);
		$this->assertSame(expected: [], actual: $same->getModifiedData());

		$cleared = new ObjectUpdatingEvent($this->entity(payload: [
			'caseType' => 'ct-woo',
			'properties' => [],
			'portalFacts' => [['label' => 'Onderwerp', 'value' => 'Wdto', 'render' => 'text']],
		]));
		$this->listener()->handle($cleared);
		$this->assertSame(expected: ['portalFacts' => []], actual: $cleared->getModifiedData());
	}//end testTheFactsFollowTheProperties()

	/**
	 * Another schema, a case without type or properties, no store, or a failing store: nothing is stamped.
	 *
	 * @return void
	 */
	public function testNothingToStampLeavesTheSaveAlone(): void {
		$properties = [['name' => 'onderwerp', 'value' => 'Wdto']];

		$other = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-woo', 'properties' => $properties], schema: '99'));
		$this->listener()->handle($other);
		$this->assertSame(expected: [], actual: $other->getModifiedData());

		$bare = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-woo']));
		$this->listener()->handle($bare);
		$this->assertSame(expected: [], actual: $bare->getModifiedData());

		$noStore = new ObjectCreatingEvent($this->entity(payload: ['caseType' => 'ct-woo', 'properties' => $properties]));
		$this->listener(store: 'none')->handle($noStore);
		$this->assertSame(expected: [], actual: $noStore->getModifiedData());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$failed = new ObjectUpdatingEvent($this->entity(payload: ['caseType' => 'ct-woo', 'properties' => $properties]));
		$this->listener(store: 'fails', logger: $logger)->handle($failed);
		$this->assertSame(expected: [], actual: $failed->getModifiedData());
	}//end testNothingToStampLeavesTheSaveAlone()
}//end class
