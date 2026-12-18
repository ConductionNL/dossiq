<?php

/**
 * WooRequestPortalFacts tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Portal\CasePortalFacts;
use PHPUnit\Framework\TestCase;

/**
 * Esther van Dam's Woo request reads, under 'Uw verzoek', the facts board
 * rijkshuisstijl/PtCase draws, from what woo-verzoek version 2 and the
 * voorbeeldzaken set ship.
 */
class WooRequestPortalFactsTest extends TestCase {

	private const ROOT = __DIR__.'/../../../lib/Settings';

	/**
	 * A JSON file under lib/Settings.
	 *
	 * @param string $path Relative path.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $path): array {
		$data = json_decode((string)file_get_contents(self::ROOT.'/'.$path), true);
		$this->assertIsArray($data, $path);
		return $data;
	}//end json()

	/**
	 * The property definitions woo-verzoek version 2 ships.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function definitions(): array {
		$fragment = $this->json(path: 'register.d/81-woo-verzoek-version-2.json');
		$found    = [];
		$walk = static function (mixed $node) use (&$walk, &$found): void {
			if (is_array($node) === false) {
				return;
			}

			if (($node['@self']['schema'] ?? null) === 'propertyDefinition') {
				$found[] = $node;
				return;
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		$walk($fragment);
		return $found;
	}//end definitions()

	/**
	 * MVZ-2026-1187's properties in the voorbeeldzaken set, the cast quote resolved.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function esthersProperties(): array {
		$set = $this->json(path: 'example-sets/voorbeeldzaken.json');
		foreach (($set['objects'] ?? []) as $object) {
			if (($object['data']['identifier'] ?? null) === 'MVZ-2026-1187') {
				return array_map(
					static function (array $property): array {
						$property['value'] = str_replace('{{cast:femke.displayName}}', 'Femke de Wit', (string)$property['value']);
						return $property;
					},
					$object['data']['properties']
				);
			}
		}

		$this->fail('MVZ-2026-1187 is not in the voorbeeldzaken set');
	}//end esthersProperties()

	/**
	 * The facts are the board's, in its order, each with an English title.
	 *
	 * @return void
	 */
	public function testEsthersRequestReadsTheBoardsFacts(): void {
		$facts = (new CasePortalFacts())->factsOf(properties: $this->esthersProperties(), definitions: $this->definitions());

		$this->assertSame(
			['Onderwerp', 'Periode van', 'Periode tot', 'Soort documenten', 'Ontvangen via', 'Contact'],
			array_column($facts, 'label')
		);
		$byLabel = array_column($facts, 'value', 'label');
		$this->assertSame("Nota's, adviezen, verslagen van overleg met koepels", $byLabel['Soort documenten']);
		$this->assertSame('MijnOverheid (voorbeeld), met DigiD (demo)', $byLabel['Ontvangen via']);
		$this->assertSame('Femke de Wit, Woo-coördinator', $byLabel['Contact']);
		$english = array_column(array_column($facts, 'labels'), 'en');
		$this->assertSame(['Subject', 'Period from', 'Period to', 'Type of documents', 'Received through', 'Contact'], $english);
	}//end testEsthersRequestReadsTheBoardsFacts()

	/**
	 * The two facts only the handler knows are not asked when a case is created.
	 *
	 * @return void
	 */
	public function testReceivedThroughAndContactAreNotAskedOnCreate(): void {
		$byName = array_column($this->definitions(), null, 'name');
		$this->assertTrue($byName['ontvangenVia']['hideOnCreate'] ?? false);
		$this->assertTrue($byName['contactpersoon']['hideOnCreate'] ?? false);
		$this->assertFalse($byName['soortDocumenten']['hideOnCreate'] ?? false);
	}//end testReceivedThroughAndContactAreNotAskedOnCreate()
}//end class
