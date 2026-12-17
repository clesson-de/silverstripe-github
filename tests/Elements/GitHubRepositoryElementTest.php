<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Elements;

use Clesson\Silverstripe\GitHub\Constants\RepositoryFilterOption;
use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositorySingleElement;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\View\SSViewer;

class GitHubRepositoryElementTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testListElementFieldsAndFiltering(): void
    {
        GitHubRepository::create(['Name' => 'alpha', 'FullName' => 'example/alpha'])->write();
        GitHubRepository::create(['Name' => 'beta', 'FullName' => 'example/beta'])->write();

        $element = GitHubRepositoryListElement::create();
        $this->assertInstanceOf(BaseElement::class, $element);
        $this->assertSame(0, $element->getFilteredRepositories()->count());
        $this->assertNotNull($element->getCMSFields()->dataFieldByName('FilterName'));

        $element->FilterName = 'alpha';
        $this->assertSame(1, $element->getFilteredRepositories()->count());
        $this->assertSame('example/alpha', $element->getFilteredRepositories()->first()->FullName);
    }

    public function testListElementHidesDeletedRepositories(): void
    {
        GitHubRepository::create(['Name' => 'alpha', 'FullName' => 'example/alpha'])->write();
        GitHubRepository::create(['Name' => 'alpha-old', 'FullName' => 'example/alpha-old', 'Status' => RepositoryStatus::DELETED])->write();

        $element = GitHubRepositoryListElement::create();
        $element->FilterName = 'alpha';

        $this->assertSame(['alpha'], $element->getFilteredRepositories()->column('Name'));
    }

    public function testSingleElementUsesOneResult(): void
    {
        GitHubRepository::create(['Name' => 'alpha', 'FullName' => 'example/alpha'])->write();
        GitHubRepository::create(['Name' => 'alpine', 'FullName' => 'example/alpine'])->write();

        $element = GitHubRepositorySingleElement::create();
        $element->FilterName = 'al';
        $this->assertSame(1, $element->Limit);
        $this->assertNull($element->getCMSFields()->dataFieldByName('Limit'));
        $this->assertSame(1, $element->getFilteredRepositories()->count());
        $this->assertSame('example/alpha', $element->getFilteredRepository()->FullName);
        $this->assertSame('example/alpha', $element->getSummary());
    }

    public function testFrontendFiltersFollowEditorSelection(): void
    {
        i18n::set_locale('en_US');
        GitHubRepository::create(['Name' => 'alpha', 'FullName' => 'example/alpha', 'Language' => 'PHP', 'Translations' => 'de,en'])->write();
        GitHubRepository::create(['Name' => 'beta', 'FullName' => 'example/beta', 'Language' => 'PHP', 'Translations' => 'en,fr'])->write();

        $element = GitHubRepositoryListElement::create();
        $element->FilterName = 'a';
        $this->assertFalse($element->getHasFrontendFilters());

        $element->FrontendFilters = json_encode([RepositoryFilterOption::TRANSLATION, RepositoryFilterOption::LANGUAGE]);

        $this->assertSame(
            [RepositoryFilterOption::LANGUAGE, RepositoryFilterOption::TRANSLATION],
            $element->getEnabledFrontendFilters()
        );
        $this->assertTrue($element->getShowTranslationFilter());
        $this->assertSame(['en', 'fr', 'de'], $element->getTranslationFilterOptions()->column('Value'), 'Sorted by language name.');
        $this->assertFalse($element->getShowLanguageFilter(), 'A single programming language offers nothing to choose.');
        $this->assertFalse($element->getShowSearchFilter());
        $this->assertTrue($element->getHasFrontendFilters());
    }

    public function testListTemplateRendersFilterAndTileAttributes(): void
    {
        i18n::set_locale('en_US');
        SSViewer::set_themes([SSViewer::DEFAULT_THEME]);
        GitHubRepository::create(['Name' => 'alpha', 'FullName' => 'example/alpha', 'Language' => 'PHP', 'Translations' => 'de,en'])->write();
        GitHubRepository::create(['Name' => 'beta', 'FullName' => 'example/beta', 'Language' => 'JavaScript', 'Translations' => 'en'])->write();

        $element = GitHubRepositoryListElement::create();
        $element->FilterName = 'a';
        $element->FrontendFilters = json_encode([RepositoryFilterOption::SEARCH, RepositoryFilterOption::TRANSLATION]);

        $html = (string) $element->renderWith(GitHubRepositoryListElement::class);

        $this->assertStringContainsString('data-github-repository-list', $html);
        $this->assertStringContainsString('data-github-repository-filter', $html);
        $this->assertStringContainsString('name="search"', $html);
        $this->assertStringContainsString('<option value="de">German</option>', $html);
        $this->assertStringNotContainsString('name="language"', $html, 'The language filter was not enabled.');
        $this->assertSame(2, substr_count($html, 'data-github-repository="" data-search='));
        $this->assertStringContainsString('data-translations="de en"', $html);
        $this->assertStringContainsString('title="German, English"', $html);
        $this->assertStringContainsString('DE · EN', $html);
        $this->assertStringContainsString('target="_blank"', $html, 'Without a repository page the tile links to GitHub.');
    }
}
