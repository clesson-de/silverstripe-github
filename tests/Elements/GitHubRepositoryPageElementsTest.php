<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Elements;

use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryReadmeElement;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\View\SSViewer;

/**
 * Covers the elements that show the repository of a repository page.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubRepositoryPageElementsTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Uses English labels and the module templates so the expectations do not depend on the site. */
    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_US');
        SSViewer::set_themes([SSViewer::DEFAULT_THEME]);
    }

    public function testNewPageGetsDefaultElementsOnce(): void
    {
        $page = $this->createRepositoryPage();

        $this->assertSame(2, $page->addDefaultElements());
        $this->assertSame(
            [GitHubRepositoryHeaderElement::class, GitHubRepositoryReadmeElement::class],
            $page->ElementalArea()->Elements()->sort('Sort')->column('ClassName')
        );

        $this->assertSame(0, $page->addDefaultElements(), 'A page that already has elements is left alone.');
        $this->assertSame(2, $page->ElementalArea()->Elements()->count());
    }

    public function testElementsShowTheRepositoryOfTheirPage(): void
    {
        $page = $this->createRepositoryPage();
        $page->addDefaultElements();

        /** @var GitHubRepositoryHeaderElement $header */
        $header = $page->ElementalArea()->Elements()->filter('ClassName', GitHubRepositoryHeaderElement::class)->first();
        $this->assertSame('example/alpha', $header->getRepository()?->FullName);
        $this->assertSame('example/alpha', $header->getSummary());

        $html = (string) $header->forTemplate();
        $this->assertStringContainsString('composer require example/alpha', $html);
        $this->assertStringContainsString('<code>silverstripe/framework</code> ^6.0', $html);
        $this->assertStringContainsString('1.2.0', $html);
        $this->assertStringContainsString('href="https://github.com/example/alpha"', $html);

        /** @var GitHubRepositoryReadmeElement $readme */
        $readme = $page->ElementalArea()->Elements()->filter('ClassName', GitHubRepositoryReadmeElement::class)->first();
        $html = (string) $readme->forTemplate();
        $this->assertStringContainsString('lang="en"', $html);
        $this->assertStringContainsString('<p>Read me [sitetree_link,id=1] please.</p>', $html, 'Shortcodes in a README are shown, not run.');
        $this->assertStringNotContainsString('only available in English', $html);
    }

    public function testReadmeTellsVisitorsOfOtherLanguagesThatItIsInEnglish(): void
    {
        $readme = GitHubRepositoryReadmeElement::create();

        i18n::set_locale('de_DE');
        $this->assertTrue($readme->getShowLanguageNotice());

        i18n::set_locale('en_GB');
        $this->assertFalse($readme->getShowLanguageNotice());
    }

    public function testElementsOutsideRepositoryPagesRenderNothing(): void
    {
        $header = GitHubRepositoryHeaderElement::create();
        $readme = GitHubRepositoryReadmeElement::create();

        $this->assertNull($header->getRepository());
        $this->assertSame('Shows content only on a GitHub repository page.', $header->getSummary());
        $this->assertStringNotContainsString('github-repository-header', (string) $header->forTemplate());
        $this->assertStringNotContainsString('github-repository-readme', (string) $readme->forTemplate());
    }

    public function testElementsAreOfferedOnlyOnRepositoryPages(): void
    {
        $repositoryPageTypes = GitHubRepositoryPage::singleton()->getElementalTypes();
        $this->assertArrayHasKey(GitHubRepositoryHeaderElement::class, $repositoryPageTypes);
        $this->assertArrayHasKey(GitHubRepositoryReadmeElement::class, $repositoryPageTypes);

        $holderTypes = GitHubRepositoryHolderPage::singleton()->getElementalTypes();
        $this->assertArrayNotHasKey(GitHubRepositoryHeaderElement::class, $holderTypes);
        $this->assertArrayNotHasKey(GitHubRepositoryReadmeElement::class, $holderTypes);
        $this->assertNotEmpty(array_filter(
            array_keys($holderTypes),
            static fn (string $class): bool => is_a($class, BaseElement::class, true)
        ), 'Other elements stay available.');
    }

    /**
     * Creates a repository page with a fully synced repository below a holder page.
     *
     * @return GitHubRepositoryPage
     */
    private function createRepositoryPage(): GitHubRepositoryPage
    {
        $repository = GitHubRepository::create([
            'Name'            => 'alpha',
            'FullName'        => 'example/alpha',
            'HtmlUrl'         => 'https://github.com/example/alpha',
            'LatestTag'       => '1.2.0',
            'PackageName'     => 'example/alpha',
            'ComposerRequire' => '{"silverstripe/framework":"^6.0"}',
            'ReadmeHTML'      => '<p>Read me [sitetree_link,id=1] please.</p>',
        ]);
        $repository->write();

        $holder = GitHubRepositoryHolderPage::create(['Title' => 'Modules']);
        $holder->write();

        $page = GitHubRepositoryPage::create([
            'Title'        => 'Alpha',
            'ParentID'     => $holder->ID,
            'RepositoryID' => $repository->ID,
        ]);
        $page->write();

        return $page;
    }
}
