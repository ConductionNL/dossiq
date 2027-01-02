<?php

/**
 * The properties of a case its case type shows the resident.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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

namespace OCA\Dossiq\Portal;

/**
 * Turns a case's properties into the facts its resident reads (`portalFacts`).
 *
 * A property counts when its definition says `portalVisible: true`. The fact
 * reads under the definition's title (`title.nl`, else the first title, else
 * `definition`, else the name), carries the other languages' titles in
 * `labels`, its value as text (an enum value in its label) and a
 * render the portal formats it by: `date` for a date, `number` for a number,
 * else `text`. The facts follow the definitions' `order`. Pure: the caller
 * reads the definitions.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
 */
final class CasePortalFacts {
	/**
	 * The field on the case.
	 */
	public const FIELD = 'portalFacts';

	/**
	 * The flag on a property definition.
	 */
	public const FLAG = 'portalVisible';

	/**
	 * The most facts a case carries (the schema's maxItems).
	 */
	public const MAX = 20;

	/**
	 * The facts of a case.
	 *
	 * @param array<int, mixed>   $properties  The case's `properties` ({propertyDefinition, name, value}).
	 * @param array<int, array>   $definitions The case type's property definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
	 */
	public function factsOf(array $properties, array $definitions): array {
		$shown = $this->shownDefinitions(definitions: $definitions);

		$values = $this->valuesByName(properties: $properties);
		$facts  = [];
		foreach ($shown as $definition) {
			$name  = trim((string)$definition['name']);
			$value = ($values[$name] ?? null);
			if ($value === null) {
				continue;
			}

			$facts[] = $this->factOf(definition: $definition, value: $value);
			if (count($facts) >= self::MAX) {
				break;
			}
		}

		return $facts;
	}//end factsOf()

	/**
	 * The definitions flagged for the portal that have a name, in their declared order.
	 *
	 * @param array<int, mixed> $definitions The property definitions.
	 *
	 * @return array<int, array<string, mixed>> The shown definitions.
	 */
	private function shownDefinitions(array $definitions): array {
		$shown = array_values(array_filter($definitions, [self::class, 'isShown']));

		usort(
			$shown,
			static fn (array $a, array $b): int => ((int)($a['order'] ?? PHP_INT_MAX) <=> (int)($b['order'] ?? PHP_INT_MAX))
		);

		return $shown;
	}//end shownDefinitions()

	/**
	 * Whether a definition is flagged for the portal and has a name.
	 *
	 * @param mixed $definition One property definition.
	 *
	 * @return bool True when the portal shows it.
	 */
	private static function isShown(mixed $definition): bool {
		return is_array($definition) === true
			&& ($definition[self::FLAG] ?? false) === true
			&& trim((string)($definition['name'] ?? '')) !== '';
	}//end isShown()

	/**
	 * The plain, non-empty values of the case's properties by name.
	 *
	 * @param array<int, mixed> $properties The case's properties.
	 *
	 * @return array<string, string|int|float|bool>
	 */
	private function valuesByName(array $properties): array {
		$values = [];
		foreach ($properties as $property) {
			if (is_array($property) === false) {
				continue;
			}

			$name  = trim((string)($property['name'] ?? ''));
			$value = ($property['value'] ?? null);
			if ($name === '' || is_scalar($value) === false || trim((string)$value) === '') {
				continue;
			}

			if (is_string($value) === true) {
				$value = trim($value);
			}

			$values[$name] = $value;
		}

		return $values;
	}//end valuesByName()

	/**
	 * One fact.
	 *
	 * @param array<string, mixed>   $definition The property's definition.
	 * @param string|int|float|bool $value      Its value on the case.
	 *
	 * @return array<string, mixed>
	 */
	private function factOf(array $definition, string|int|float|bool $value): array {
		$titles = self::titlesOf(definition: $definition);
		$fact   = [
			'label'  => trim(self::labelOf(definition: $definition, titles: $titles)),
			'value'  => self::valueText(definition: $definition, value: $value),
			'render' => $this->renderOf(definition: $definition),
		];
		$labels = array_map('trim', $titles);
		unset($labels['nl']);
		if ($labels !== []) {
			$fact['labels'] = $labels;
		}

		return $fact;
	}//end factOf()

	/**
	 * The non-empty titles of a property by language.
	 *
	 * @param array<string, mixed> $definition The property's definition.
	 *
	 * @return array<string, mixed> The titles.
	 */
	private static function titlesOf(array $definition): array {
		return array_filter(
			self::listOf(value: ($definition['title'] ?? null)),
			static fn (mixed $title): bool => is_string($title) === true && trim($title) !== ''
		);
	}//end titlesOf()

	/**
	 * The label a fact carries: the Dutch title, else any title, else its definition, else its name.
	 *
	 * @param array<string, mixed> $definition The property's definition.
	 * @param array<string, mixed> $titles     Its non-empty titles by language.
	 *
	 * @return string The label, untrimmed.
	 */
	private static function labelOf(array $definition, array $titles): string {
		$label = ($titles['nl'] ?? null);
		if ($label === null && $titles !== []) {
			$label = reset($titles);
		}

		if ($label === null) {
			$label = trim((string)($definition['definition'] ?? ''));
		}

		if ($label === '') {
			$label = $definition['name'];
		}

		return (string)$label;
	}//end labelOf()

	/**
	 * A value as text, whatever the property's type: an enum value by its label, a boolean as true or false.
	 *
	 * The schema stores one type, and the render says how the portal reads it.
	 *
	 * @param array<string, mixed>  $definition The property's definition.
	 * @param string|int|float|bool $value      Its value on the case.
	 *
	 * @return string The text.
	 */
	private static function valueText(array $definition, string|int|float|bool $value): string {
		$enumLabels = self::listOf(value: ($definition['enumLabels'] ?? null));
		if (is_string($value) === true && is_string($enumLabels[$value] ?? null) === true) {
			$value = $enumLabels[$value];
		}

		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		return (string)$value;
	}//end valueText()

	/**
	 * An array value, or an empty array for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 */
	private static function listOf(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end listOf()

	/**
	 * How the portal formats the value.
	 *
	 * @param array<string, mixed> $definition The property's definition.
	 *
	 * @return string
	 */
	private function renderOf(array $definition): string {
		return match ((string)($definition['propertyType'] ?? '')) {
			'date' => 'date',
			'number', 'integer' => 'number',
			default => 'text',
		};
	}//end renderOf()
}//end class
