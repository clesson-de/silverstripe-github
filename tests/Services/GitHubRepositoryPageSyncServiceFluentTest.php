<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Services;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use Clesson\Silverstripe\GitHub\Services\GitHubRepositoryPageSyncService;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\Model\Locale;
use TractorCow\Fluent\State\FluentState;

/**
 * Covers the page sync on a site with Fluent and two locales.
 *
 * Skipped if Fluent is not installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubRepositoryPageSyncServiceFluentTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Locale codes of the test site, the first one is the default. */
    private const LOCALES = ['en_US' => 'en', 'de_DE' => 'de'];

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(Locale::class)) {
            $this->markTestSkipped('Fluent is not installed.');
        }

        $isDefault = true;
        foreach (self::LOCALES as $code => $segment) {
            Locale::create(['Locale' => $code, 'Title' => $code, 'URLSegment' => $segment, 'IsGlobalDefault' => $isDefault])->write();
            $isDefault = false;
        }
        Locale::clearCached();

        Versioned::set_stage(Versioned::DRAFT);
    }

    protected function tearDown(): void
    {
        if (class_exists(Locale::class)) {
            Locale::clearCached();
        }

        parent::tearDown();
    }

    public function testNewPagesAreLocalisedWithTheirOwnElementsAndPublishedInEveryLocale(): void
    {
        $repository = GitHubRepository::create(['Name' => 'module-alpha', 'FullName' => 'example/module-alpha']);
        $repository->write();

        $holder = $this->inLocale('en_US', static function (): GitHubRepositoryHolderPage {
            $holder = GitHubRepositoryHolderPage::create(['Title' => 'Modules', 'FilterName' => 'module', 'PublishNewPages' => true]);
            $holder->write();
            $holder->publishSingle();
            return $holder;
        });
        $this->inLocale('de_DE', static function () use ($holder): void {
            $german = GitHubRepositoryHolderPage::get()->byID($holder->ID);
            $german->Title = 'Module';
            $german->write();
            $german->publishSingle();
        });

        GitHubRepositoryPageSyncService::create()->run();

        $areaIDs = [];
        foreach (array_keys(self::LOCALES) as $locale) {
            $areaIDs[$locale] = $this->inLocale($locale, function () use ($locale): int {
                /** @var GitHubRepositoryPage $page */
                $page = GitHubRepositoryPage::get()->first();
                $this->assertNotNull($page, 'Page exists in ' . $locale);
                $this->assertTrue($page->isDraftedInLocale(), 'Page is localised in ' . $locale);
                $this->assertTrue($page->isPublishedInLocale(), 'Page is published in ' . $locale);
                $this->assertSame(2, $page->ElementalArea()->Elements()->count(), 'Elements in ' . $locale);

                return (int) $page->ElementalAreaID;
            });
        }

        $this->assertNotSame($areaIDs['en_US'], $areaIDs['de_DE'], 'Each locale has its own content area.');

        // Unpublishing reaches every locale.
        $repository->Status = 'deleted';
        $repository->write();
        GitHubRepositoryPageSyncService::create()->run();

        foreach (array_keys(self::LOCALES) as $locale) {
            $this->inLocale($locale, function () use ($locale): void {
                $this->assertFalse(GitHubRepositoryPage::get()->first()->isPublishedInLocale(), 'Unpublished in ' . $locale);
            });
        }
    }

    /**
     * Runs the callback in the given locale.
     *
     * @template T
     * @param string $locale
     * @param callable(): T $callback
     * @return T
     */
    private function inLocale(string $locale, callable $callback): mixed
    {
        return FluentState::singleton()->withState(static function (FluentState $state) use ($locale, $callback): mixed {
            $state->setLocale($locale);
            return $callback();
        });
    }
}
