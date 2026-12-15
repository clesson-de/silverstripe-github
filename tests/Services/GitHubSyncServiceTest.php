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
}
