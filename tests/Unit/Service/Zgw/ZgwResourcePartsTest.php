<?php

/**
 * Tests for ZgwResourceParts: each ZGW resource part is built once, lazily, and
 * the write and destroy parts check against the same write rules.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwResourceDestroy;
use OCA\Dossiq\Service\Zgw\ZgwResourceList;
use OCA\Dossiq\Service\Zgw\ZgwResourceParts;
use OCA\Dossiq\Service\Zgw\ZgwResourceShow;
use OCA\Dossiq\Service\Zgw\ZgwResourceWrite;
use OCA\Dossiq\Service\Zgw\ZgwStoredObject;
use OCA\Dossiq\Service\Zgw\ZgwWriteRules;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The parts, built once each.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceList::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceShow::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceDestroy::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwStoredObject::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteStore::class)]
class ZgwResourcePartsTest extends TestCase {

	/**
	 * The business rules handed in.
	 *
	 * @var ZgwBusinessRulesService
	 */
	private ZgwBusinessRulesService $rules;

	/**
	 * The parts under test.
	 *
	 * @return ZgwResourceParts
	 */
	private function parts(): ZgwResourceParts {
		$this->rules = $this->createMock(ZgwBusinessRulesService::class);

		return new ZgwResourceParts(
			zgw: $this->createMock(ZgwService::class),
			pagination: $this->createMock(ZgwPaginationHelper::class),
			rules: $this->rules,
			objectService: new stdClass(),
			logger: new NullLogger()
		);
	}//end parts()

	/**
	 * A private property of a built part.
	 *
	 * @param object $part The part.
	 * @param string $name The property.
	 *
	 * @return mixed
	 */
	private function property(object $part, string $name): mixed {
		return (new \ReflectionProperty($part, $name))->getValue($part);
	}//end property()

	/**
	 * Each accessor answers its own part type, and the same instance every time.
	 *
	 * @return void
	 */
	public function testEachPartIsBuiltOnce(): void {
		$parts = $this->parts();

		self::assertInstanceOf(ZgwResourceList::class, $parts->lister());
		self::assertSame($parts->lister(), $parts->lister());
		self::assertInstanceOf(ZgwResourceShow::class, $parts->reader());
		self::assertSame($parts->reader(), $parts->reader());
		self::assertInstanceOf(ZgwResourceWrite::class, $parts->writer());
		self::assertSame($parts->writer(), $parts->writer());
		self::assertInstanceOf(ZgwStoredObject::class, $parts->storedObject());
		self::assertSame($parts->storedObject(), $parts->storedObject());
		self::assertInstanceOf(ZgwResourceDestroy::class, $parts->destroyer());
		self::assertSame($parts->destroyer(), $parts->destroyer());
	}//end testEachPartIsBuiltOnce()

	/**
	 * The writer and the destroyer share one set of write rules, built on the given business rules.
	 *
	 * @return void
	 */
	public function testWriterAndDestroyerShareTheWriteRules(): void {
		$parts = $this->parts();

		$writeRules = $this->property(part: $parts->writer(), name: 'rules');
		$destroyRules = $this->property(part: $parts->destroyer(), name: 'rules');

		self::assertInstanceOf(ZgwWriteRules::class, $writeRules);
		self::assertSame($writeRules, $destroyRules);
		self::assertSame($this->rules, $this->property(part: $writeRules, name: 'rules'));
	}//end testWriterAndDestroyerShareTheWriteRules()

	/**
	 * The destroyer built first still shares its rules with a later writer.
	 *
	 * @return void
	 */
	public function testTheRulesAreSharedWhicheverPartComesFirst(): void {
		$parts = $this->parts();

		$destroyRules = $this->property(part: $parts->destroyer(), name: 'rules');

		self::assertSame($destroyRules, $this->property(part: $parts->writer(), name: 'rules'));
	}//end testTheRulesAreSharedWhicheverPartComesFirst()

	/**
	 * The business rules are handed out as given.
	 *
	 * @return void
	 */
	public function testTheBusinessRulesAreHandedOut(): void {
		$parts = $this->parts();

		self::assertSame($this->rules, $parts->rules());
	}//end testTheBusinessRulesAreHandedOut()
}//end class
