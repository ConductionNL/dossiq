<?php

/**
 * Dossiq's part of the zuiddrecht example set fits the register it ships with.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every dossiq object of the zuiddrecht set names a shipped schema, writes only declared keys,
 * and refers only to objects the set itself holds.
 *
 * @spec openspec/specs/example-set/spec.md
 */
class ZuiddrechtFragmentFitsTheRegisterTest extends TestCase
{

    private const SETTINGS = __DIR__.'/../../../lib/Settings/';


    /**
     * The property names of every schema: the register's own plus every register.d addition.
     *
     * @return array<string, array<int, string>>
     */
    private function declaredProperties(): array
    {
        $files    = array_merge([self::SETTINGS.'dossiq_register.json'], glob(self::SETTINGS.'register.d/*.json'));
        $declared = [];
        foreach ($files as $file) {
            $register = json_decode((string) file_get_contents($file), true);
            foreach (($register['components']['schemas'] ?? []) as $slug => $schema) {
                $declared[$slug] = array_values(
                    array_unique(array_merge(($declared[$slug] ?? []), array_keys(($schema['properties'] ?? []))))
                );
            }
        }

        return $declared;
    }//end declaredProperties()


    /**
     * The set's objects, from the main file and every fragment, each with the file it came from.
     *
     * @return array<int, array{file: string, object: array<string, mixed>}>
     */
    private function setObjects(): array
    {
        $files   = array_merge(
            [self::SETTINGS.'example-sets/zuiddrecht.json'],
            glob(self::SETTINGS.'example-sets/zuiddrecht.d/*.json')
        );
        $objects = [];
        foreach ($files as $file) {
            $set = json_decode((string) file_get_contents($file), true);
            self::assertIsArray($set, basename($file).' is valid JSON');
            foreach (($set['objects'] ?? []) as $object) {
                $objects[] = ['file' => basename($file), 'object' => $object];
            }
        }

        return $objects;
    }//end setObjects()


    /**
     * Scenario "The fragment resolves against the shipped register": every dossiq object names a
     * schema the merged register ships, and carries no key that schema does not declare.
     *
     * @return void
     *
     * @spec openspec/specs/example-set/spec.md
     */
    public function testEveryDossiqObjectFitsAShippedSchema(): void
    {
        $declared = $this->declaredProperties();
        $checked  = 0;
        $problems = [];
        foreach ($this->setObjects() as $entry) {
            $object = $entry['object'];
            if (($object['register'] ?? '') !== 'dossiq') {
                continue;
            }

            $where  = $entry['file'].' '.($object['key'] ?? '?');
            $schema = (string) ($object['schema'] ?? '');
            $checked++;
            if (isset($declared[$schema]) === false) {
                $problems[] = $where.' names the schema '.$schema.', which the register does not ship';
                continue;
            }

            $undeclared = array_diff(array_keys(($object['data'] ?? [])), $declared[$schema]);
            if ($undeclared !== []) {
                $problems[] = $where.' writes '.implode(', ', $undeclared).', which '.$schema.' does not declare';
            }
        }

        self::assertSame([], $problems);
        self::assertGreaterThan(500, $checked, 'the set holds its dossiq objects');
    }//end testEveryDossiqObjectFitsAShippedSchema()


    /**
     * Scenario "The fragment resolves against the shipped register": every `{{object:<key>...}}`
     * placeholder names an object the set holds, and no two objects share a key.
     *
     * @return void
     *
     * @spec openspec/specs/example-set/spec.md
     */
    public function testEveryObjectReferenceNamesAnObjectOfTheSet(): void
    {
        $keys     = [];
        $problems = [];
        $objects  = $this->setObjects();
        foreach ($objects as $entry) {
            $key = (string) ($entry['object']['key'] ?? '');
            if (isset($keys[$key]) === true) {
                $problems[] = $entry['file'].' repeats the key '.$key;
            }

            $keys[$key] = true;
        }

        $references = 0;
        foreach ($objects as $entry) {
            preg_match_all('/\{\{object:([^.}]+)/', (string) json_encode($entry['object']), $matches);
            foreach ($matches[1] as $referenced) {
                $references++;
                if (isset($keys[$referenced]) === false) {
                    $problems[] = $entry['file'].' '.($entry['object']['key'] ?? '?').' refers to '.$referenced.', which the set does not hold';
                }
            }
        }

        self::assertSame([], $problems);
        self::assertGreaterThan(100, $references, 'the set refers between its objects');
    }//end testEveryObjectReferenceNamesAnObjectOfTheSet()
}//end class
