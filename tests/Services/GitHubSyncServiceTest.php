<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Services;

use Clesson\Silverstripe\GitHub\Services\GitHubSyncService;
use SilverStripe\Dev\SapphireTest;

/**
 * Covers deriving translations from a GitHub contents listing.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubSyncServiceTest extends SapphireTest
{
    public function testExtractLocalesKeepsOnlyTranslationFiles(): void
    {
        $entries = [
            ['type' => 'file', 'name' => 'en.yml'],
            ['type' => 'file', 'name' => 'de.yml'],
            ['type' => 'file', 'name' => 'pt_BR.yml'],
            ['type' => 'file', 'name' => 'sr@latin.yml'],
            ['type' => 'file', 'name' => '_manifest_exclude'],
            ['type' => 'file', 'name' => 'README.md'],
            ['type' => 'file', 'name' => 'notes.yaml'],
            ['type' => 'dir', 'name' => 'fr.yml'],
        ];

        $this->assertSame(
            ['de', 'en', 'pt_BR', 'sr@latin'],
            GitHubSyncService::extractLocales($entries)
        );
    }

    public function testExtractLocalesOfEmptyListing(): void
    {
        $this->assertSame([], GitHubSyncService::extractLocales([]));
    }

    public function testParseComposerJson(): void
    {
        $json = (string) json_encode([
            'name'    => 'vendor/module',
            'license' => ['MIT', 'BSD-3-Clause'],
            'require' => [
                'php'                    => '^8.3',
                'silverstripe/framework' => '^6.0',
                'invalid'                => ['^1'],
            ],
        ]);

        $this->assertSame([
            'name'    => 'vendor/module',
            'license' => 'MIT, BSD-3-Clause',
            'require' => [
                'php'                    => '^8.3',
                'silverstripe/framework' => '^6.0',
            ],
        ], GitHubSyncService::parseComposerJson($json));
    }

    public function testParseComposerJsonWithoutOptionalKeys(): void
    {
        $this->assertSame(
            ['name' => '', 'license' => '', 'require' => []],
            GitHubSyncService::parseComposerJson('{}')
        );
    }

    public function testParseInvalidComposerJson(): void
    {
        $this->assertNull(GitHubSyncService::parseComposerJson('not json'));
    }
}
