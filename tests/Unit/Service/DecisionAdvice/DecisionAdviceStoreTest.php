<?php

/**
 * Unit tests for DecisionAdviceStore over an object service that answers entities.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionAdvice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionAdvice;

use JsonSerializable;
use OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceRefusal;
use OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * OpenRegister's find() and saveObject() answer ObjectEntity, not arrays: the
 * store reads both through jsonSerialize().
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceRefusal::class)]
class DecisionAdviceStoreTest extends TestCase {

	/**
	 * An entity that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return JsonSerializable The entity.
	 */
	private static function entity(array $row): JsonSerializable {
		return new class($row) implements JsonSerializable {
			/**
			 * The entity.
			 *
			 * @param array<string, mixed> $row What it serialises to.
			 */
			public function __construct(private array $row) {
			}

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}
		};
	}//end entity()

	/**
	 * The store over an object service answering entities.
	 *
	 * @return DecisionAdviceStore The store.
	 */
	private function store(): DecisionAdviceStore {
		$objects = new class {
			/**
			 * Find answers an entity, or one without a case.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       Where to read.
			 * @param bool                   $_rbac         Ignored.
			 * @param bool                   $_multitenancy Ignored.
			 *
			 * @return JsonSerializable
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): JsonSerializable {
				if ($id === 'advice-caseless') {
					return DecisionAdviceStoreTest::entityOf(row: ['id' => $id]);
				}

				return DecisionAdviceStoreTest::entityOf(row: ['id' => $id, 'case' => 'case-1', 'recommendation' => 'Bestuurlijke sanctie']);
			}

			/**
			 * Save answers the stored entity.
			 *
			 * @param array<string, mixed> $object        The fields.
			 * @param ObjectSaveOptions    $options       Where to save.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return JsonSerializable
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): JsonSerializable {
				return DecisionAdviceStoreTest::entityOf(row: ['id' => 'advice-new'] + $object);
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'decision_advice_schema' => 'decisionAdvice',
				default => '',
			}
		);

		return new DecisionAdviceStore($settings);
	}//end store()

	/**
	 * The entity helper, for the anonymous object service.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return JsonSerializable The entity.
	 */
	public static function entityOf(array $row): JsonSerializable {
		return self::entity(row: $row);
	}//end entityOf()

	/**
	 * A found entity is read as its serialised row.
	 *
	 * @return void
	 */
	public function testAFoundEntityIsReadAsItsRow(): void {
		$this->assertSame(
			['id' => 'advice-1', 'case' => 'case-1', 'recommendation' => 'Bestuurlijke sanctie'],
			$this->store()->find(adviceId: 'advice-1')
		);
	}//end testAFoundEntityIsReadAsItsRow()

	/**
	 * A saved entity is answered as its serialised row.
	 *
	 * @return void
	 */
	public function testASavedEntityIsAnsweredAsItsRow(): void {
		$this->assertSame(
			['id' => 'advice-new', 'case' => 'case-2', 'outcome' => 'Waarschuwing'],
			$this->store()->save(advice: ['case' => 'case-2', 'outcome' => 'Waarschuwing'])
		);
	}//end testASavedEntityIsAnsweredAsItsRow()

	/**
	 * An entity without a case is no advice: 404.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutACaseIsNotFound(): void {
		try {
			$this->store()->find(adviceId: 'advice-caseless');
			$this->fail('Expected a refusal.');
		} catch (DecisionAdviceRefusal $e) {
			$this->assertSame(404, $e->getStatus());
		}
	}//end testAnEntityWithoutACaseIsNotFound()
}//end class
