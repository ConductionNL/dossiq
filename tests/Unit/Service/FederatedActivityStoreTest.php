<?php

/**
 * Unit test for FederatedActivityStore.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\FederatedActivityStore;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Every property reads back what the constructor was given.
 *
 * @covers \OCA\Dossiq\Service\FederatedActivityStore
 */
class FederatedActivityStoreTest extends TestCase {
	/**
	 * Each property reads back unchanged.
	 *
	 * @return void
	 */
	public function testEveryPropertyReadsBack(): void {
		$objectService = new \stdClass();
		$register = 'register-value';
		$shareSchema = 'shareSchema-value';
		$activitySchema = 'activitySchema-value';

		$value = new FederatedActivityStore(
			objectService: $objectService,
			register: $register,
			shareSchema: $shareSchema,
			activitySchema: $activitySchema,
		);

		$this->assertSame(expected: $objectService, actual: $value->objectService);
		$this->assertSame(expected: $register, actual: $value->register);
		$this->assertSame(expected: $shareSchema, actual: $value->shareSchema);
		$this->assertSame(expected: $activitySchema, actual: $value->activitySchema);
	}//end testEveryPropertyReadsBack()


	/**
	 * The share is read with the store's scope, and a share the store cannot
	 * read is null rather than a throw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#scenario-the-token-not-a-session-is-what-lets-the-remote-org-in
	 */
	public function testTheShareIsReadInTheStoreScope(): void {
		$objectService = new class {
			/**
			 * @var array<string, mixed> The flags the last find carried.
			 */
			public array $flags = [];


			/**
			 * @param string $id      The object id.
			 * @param object $options The find options.
			 * @param bool   $_rbac   RBAC flag.
			 *
			 * @return array<string, string> The share.
			 */
			public function find(string $id, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->flags = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($id === 'hidden' && $_rbac === true) {
					throw new DoesNotExistException('not found in the object index');
				}

				return ['id' => $id];
			}//end find()
		};

		$lifted = new FederatedActivityStore(objectService: $objectService, register: '1', shareSchema: '3', activitySchema: '4', scope: ['_rbac' => false, '_multitenancy' => false]);
		$this->assertSame(expected: ['id' => 'hidden'], actual: $lifted->shareObject(federatedShareId: 'hidden'));
		$this->assertSame(expected: ['rbac' => false, 'multitenancy' => false], actual: $objectService->flags);

		$scoped = new FederatedActivityStore(objectService: $objectService, register: '1', shareSchema: '3', activitySchema: '4');
		$this->assertNull($scoped->shareObject(federatedShareId: 'hidden'));
		$this->assertSame(expected: ['rbac' => true, 'multitenancy' => true], actual: $objectService->flags);
	}//end testTheShareIsReadInTheStoreScope()
}//end class
