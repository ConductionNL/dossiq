<?php

/**
 * The stateless readers are instances, so no caller reaches them statically
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Controller\Support\SignedIn;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Listener\Support\SerialisedObject;
use OCA\Dossiq\Middleware\Support\ApiPathAliases;
use OCA\Dossiq\Middleware\Support\StandardProtocolPaths;
use OCA\Dossiq\Service\CaseType\ApprovalGateDeclaration;
use OCA\Dossiq\Service\Email\AuthenticationResult;
use OCA\Dossiq\Service\Email\Filters\FilterOutcome;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCA\Dossiq\Service\Email\InboundMessageRow;
use OCA\Dossiq\Service\Email\MailAddress;
use OCA\Dossiq\Service\Flow\FlowMigrationSummary;
use OCA\Dossiq\Service\FrozenRecord\CanonicalValue;
use OCA\Dossiq\Service\Kcc\RoutingRuleOrder;
use OCA\Dossiq\Service\Pause\PauseReason;
use OCA\Dossiq\Service\Queue\JsonPreference;
use OCA\Dossiq\Service\Registrar\ConfiguredAdapter;
use OCA\Dossiq\Service\Routing\RoutingNote;
use OCA\Dossiq\Service\Support\FilledValue;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use OCA\Dossiq\Service\Support\RowList;
use OCA\Dossiq\Service\Support\StoredArray;
use OCA\Dossiq\Service\Term\TermDefinitionReadings;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\Transitions\StatusPublicLabels;
use OCA\Dossiq\Service\Zgw\ZgwSearchScope;
use OCA\Dossiq\Service\Zgw\ZgwSearchScopes;
use OCA\Dossiq\Disclosure\DisclosurePublicationSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Support\StoredArray::class)]
#[CoversClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[CoversClass(\OCA\Dossiq\Service\Support\ReferencedUuid::class)]
#[CoversClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[CoversClass(\OCA\Dossiq\Service\Flow\FlowMigrationSummary::class)]
#[CoversClass(\OCA\Dossiq\Service\Kcc\RoutingRuleOrder::class)]
#[CoversClass(\OCA\Dossiq\Service\Routing\RoutingNote::class)]
#[CoversClass(\OCA\Dossiq\Listener\Support\SerialisedObject::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\SignedIn::class)]
#[CoversClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[CoversClass(\OCA\Dossiq\Service\Support\FilledValue::class)]
#[CoversClass(\OCA\Dossiq\Service\Queue\JsonPreference::class)]
#[CoversClass(\OCA\Dossiq\Service\FrozenRecord\CanonicalValue::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\StatusPublicLabels::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
final class StatelessReadersTest extends TestCase {

	/**
	 * A stored value reads as its array: a JSON string decoded, an array kept, anything else empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAStoredValueReadsAsItsArray(): void {
		$reader = new StoredArray();

		$this->assertSame(expected: ['a' => 1], actual: $reader->from(value: '{"a":1}'));
		$this->assertSame(expected: ['b' => 2], actual: $reader->from(value: ['b' => 2]));
		$this->assertSame(expected: [], actual: $reader->from(value: 'not json'));
		$this->assertSame(expected: [], actual: $reader->from(value: 7));
	}//end testAStoredValueReadsAsItsArray()

	/**
	 * A stored list reads as its rows, re-indexed, with anything that is no row left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAStoredListReadsAsItsRows(): void {
		$reader = new RowList();

		$this->assertSame(expected: [['id' => 'a'], ['id' => 'b']], actual: $reader->from(value: '[{"id":"a"},"x",{"id":"b"}]'));
		$this->assertSame(expected: [['id' => 'c']], actual: $reader->from(value: ['k' => ['id' => 'c'], 'l' => 3]));
		$this->assertSame(expected: [], actual: $reader->from(value: null));
	}//end testAStoredListReadsAsItsRows()

	/**
	 * No method of the stateless readers is static, so no caller reaches them statically.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testNoReaderMethodIsStatic(): void {
		$classes = [
			StoredArray::class,
			RowList::class,
			ReferencedUuid::class,
			SchemaMembership::class,
			FlowMigrationSummary::class,
			RoutingRuleOrder::class,
			RoutingNote::class,
			SerialisedObject::class,
			SignedIn::class,
			StandardProtocolPaths::class,
			FilledValue::class,
			JsonPreference::class,
			CanonicalValue::class,
			StatusPublicLabels::class,
			AuthenticationResult::class,
			FilterOutcome::class,
			FilterVerdict::class,
			MailAddress::class,
			InboundMessageRow::class,
			PauseReason::class,
			DisclosurePublicationSummary::class,
			ApprovalGateDeclaration::class,
			ApiPathAliases::class,
			ConfiguredAdapter::class,
			TermKind::class,
			ZgwSearchScope::class,
			ZgwSearchScopes::class,
			TermDefinitionReadings::class,
		];
		foreach ($classes as $class) {
			foreach ((new ReflectionClass(objectOrClass: $class))->getMethods() as $method) {
				$this->assertFalse(condition: $method->isStatic(), message: $class.'::'.$method->getName().' is static');
			}
		}
	}//end testNoReaderMethodIsStatic()
}//end class
