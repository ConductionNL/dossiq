<?php

/**
 * Every MCP tool dossiq declares builds, and names itself the way the registry expects.
 *
 * OpenRegister reads the #[McpTool] attribute of each method and instantiates it:
 * a declaration with a wrong argument name or type only fails there, at runtime,
 * when an agent lists the tools. This test builds every declaration here first.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/mcp-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mcp;

use OCA\Dossiq\Service\Mcp\AppointmentTools;
use OCA\Dossiq\Service\Mcp\CaseTools;
use OCA\Dossiq\Service\Mcp\DecisionDocumentTools;
use OCA\Dossiq\Service\Mcp\IntakeTools;
use OCA\Dossiq\Service\Mcp\ReportingTools;
use OCA\Dossiq\Service\Mcp\TaskTools;
use OCA\Dossiq\Service\Mcp\TermTools;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Mcp\AppointmentTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\CaseTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\DecisionDocumentTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\IntakeTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\ReportingTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\TaskTools::class)]
#[CoversClass(\OCA\Dossiq\Service\Mcp\TermTools::class)]
class McpToolDeclarationsTest extends TestCase {

	/**
	 * The classes that declare tools.
	 *
	 * @var array<int, class-string>
	 */
	private const TOOL_CLASSES = [
		AppointmentTools::class,
		CaseTools::class,
		DecisionDocumentTools::class,
		IntakeTools::class,
		ReportingTools::class,
		TaskTools::class,
		TermTools::class,
	];

	/**
	 * Every declaration, built as OpenRegister builds it, by `Class::method`.
	 *
	 * @return array<string, McpTool>
	 */
	private function declarations(): array {
		$tools = [];
		foreach (self::TOOL_CLASSES as $class) {
			foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				foreach ($method->getAttributes(McpTool::class) as $attribute) {
					$tools[$class . '::' . $method->getName()] = $attribute->newInstance();
				}
			}
		}

		return $tools;
	}//end declarations()

	/**
	 * Every tool builds, is named after its method, and says what it does.
	 *
	 * @return void
	 */
	public function testEveryToolIsNamedAfterItsMethodAndDescribed(): void {
		$tools = $this->declarations();
		self::assertNotSame([], $tools);

		foreach ($tools as $where => $tool) {
			self::assertSame(substr($where, (strrpos($where, '::') + 2)), $tool->name, $where . ' is named after its method');
			self::assertNotSame('', trim((string)$tool->description), $where . ' says what it does');
		}
	}//end testEveryToolIsNamedAfterItsMethodAndDescribed()

	/**
	 * Tool names are unique: the registry keys tools by name, so a second one would hide the first.
	 *
	 * @return void
	 */
	public function testToolNamesAreUnique(): void {
		$names = array_map(static fn (McpTool $tool): string => (string)$tool->name, array_values($this->declarations()));

		self::assertSame($names, array_values(array_unique($names)));
	}//end testToolNamesAreUnique()

	/**
	 * A read-scoped tool is marked read-only, and one that creates or changes is not.
	 *
	 * @return void
	 */
	public function testTheScopeAndTheReadOnlyHintAgree(): void {
		foreach ($this->declarations() as $where => $tool) {
			self::assertContains($tool->scope, ['read', 'create', 'update', 'delete'], $where . ' has a scope the registry knows');
			self::assertSame($tool->scope === 'read', $tool->readOnlyHint === true, $where . ' marks read-only exactly when it only reads');
		}
	}//end testTheScopeAndTheReadOnlyHintAgree()
}//end class
