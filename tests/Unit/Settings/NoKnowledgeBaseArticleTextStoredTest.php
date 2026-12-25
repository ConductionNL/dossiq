<?php

/**
 * Guard: no dossiq schema holds the body text of a knowledge-base article.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The knowledge base is read from its own app, so a copy of an article would go stale.
 *
 * @spec openspec/specs/case-knowledge-base/spec.md
 */
class NoKnowledgeBaseArticleTextStoredTest extends TestCase {

	/**
	 * Property names that would hold an article's text.
	 */
	private const ARTICLE_TEXT = '/^(article|kb|knowledgeBase)(Body|Text|Content|Html|Markdown)$/i';

	/**
	 * Every register file the app ships its schemas in.
	 *
	 * @return list<string>
	 */
	private static function files(): array {
		$settings = __DIR__ . '/../../../lib/Settings';

		return array_merge([$settings . '/dossiq_register.json'], (array)glob($settings . '/register.d/*.json'));
	}//end files()

	/**
	 * Collect every property name found under a `properties` key, at any depth.
	 *
	 * @param mixed        $node  The decoded JSON node.
	 * @param list<string> $names The names found so far.
	 *
	 * @return list<string>
	 */
	private static function propertyNames(mixed $node, array $names = []): array {
		if (is_array($node) === false) {
			return $names;
		}

		foreach ($node as $key => $value) {
			if ($key === 'properties' && is_array($value) === true) {
				$names = array_merge($names, array_map(strval(...), array_keys($value)));
			}

			$names = self::propertyNames(node: $value, names: $names);
		}

		return $names;
	}//end propertyNames()

	/**
	 * The scan reads real schemas, so an empty answer below means something.
	 *
	 * @return void
	 */
	public function testTheScanReadsRealProperties(): void {
		$names = [];
		foreach (self::files() as $file) {
			$names = array_merge($names, self::propertyNames(node: json_decode((string)file_get_contents($file), true)));
		}

		$this->assertGreaterThan(100, count($names));
		$this->assertContains('title', $names);
		$this->assertSame(1, preg_match(self::ARTICLE_TEXT, 'articleBody'));
	}//end testTheScanReadsRealProperties()

	/**
	 * No dossiq schema carries a property holding article body text.
	 *
	 * @return void
	 */
	public function testNoSchemaCarriesArticleBodyText(): void {
		$found = [];
		foreach (self::files() as $file) {
			foreach (self::propertyNames(node: json_decode((string)file_get_contents($file), true)) as $name) {
				if (preg_match(self::ARTICLE_TEXT, $name) === 1) {
					$found[] = basename($file) . ': ' . $name;
				}
			}
		}

		$this->assertSame([], $found);
	}//end testNoSchemaCarriesArticleBodyText()
}//end class
