<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Pages;

use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Forms\GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use DNADesign\Elemental\Extensions\ElementalPageExtension;
use Page;
use SilverStripe\Control\Controller;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DataObjectSchema;
use SilverStripe\Versioned\Versioned;

/**
 * Covers the repository holder page, the repository page and the link from a repository to its page.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubRepositoryPagesTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Uses English labels so the expectations do not depend on the site locale. */
    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_US');
    }

    public function testHolderSelectsOnlyActiveRepositoriesOnceConfigured(): void
    {
        GitHubRepository::create(['Name' => 'module-alpha', 'FullName' => 'example/module-alpha'])->write();
        GitHubRepository::create(['Name' => 'module-old', 'FullName' => 'example/module-old', 'Status' => RepositoryStatus::DELETED])->write();

        $holder = GitHubRepositoryHolderPage::create(['Title' => 'Modules']);
        $holder->write();

        $this->assertFalse($holder->getRepositoryFilter()->hasCriteria());
        $this->assertSame(0, $holder->getRepositoryFilter()->getRepositories()->count());

        $holder->FilterName = 'module';
        $this->assertSame(['module-alpha'], $holder->getRepositoryFilter()->getRepositories()->column('Name'));
    }

    public function testHolderConfiguration(): void
    {
        $this->assertSame([GitHubRepositoryPage::class], GitHubRepositoryHolderPage::config()->get('allowed_children'));
        $this->assertContains(GitHubRepositoryPage::class, GitHubRepositoryHolderPage::config()->get('hide_from_cms_tree'));
        $this->assertFalse((bool) GitHubRepositoryPage::config()->get('can_be_root'));
        $this->assertTrue(GitHubRepositoryPage::has_extension(ElementalPageExtension::class));
        if (Page::has_extension(ElementalPageExtension::class)) {
            $this->assertNull(
                DataObject::getSchema()->fieldSpec(GitHubRepositoryPage::class, 'ElementalAreaID', DataObjectSchema::UNINHERITED),
                'If Page has content blocks, the content area stays on the Page table, where Fluent localises it.'
            );
        }
        $this->assertFalse(GitHubRepositoryPage::singleton()->canCreate());
        $this->assertFalse((bool) GitHubRepositoryHolderPage::create()->PublishNewPages, 'New pages are drafts by default.');
    }

    public function testHolderListsItsRepositoryPagesInTheRepositoriesTab(): void
    {
        [$holder, $page] = $this->createHolderWithPage();

        $this->assertSame([$page->ID], $holder->getRepositoryPages()->column('ID'));

        $gridField = $holder->getCMSFields()->dataFieldByName('RepositoryPages');
        $this->assertInstanceOf(GridField::class, $gridField);
        $this->assertInstanceOf(GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage::class, $gridField->getConfig());
        $this->assertNotNull($holder->getCMSFields()->dataFieldByName('FilterName'));
    }

    public function testRepositoriesTabRendersPageRows(): void
    {
        [$holder] = $this->createHolderWithPage();

        Controller::config()->set('url_segment', 'test');
        $form = Form::create(Controller::create(), 'EditForm', $holder->getCMSFields(), FieldList::create());
        $html = (string) $form->Fields()->dataFieldByName('RepositoryPages')->FieldHolder();

        $this->assertStringContainsString('example/alpha', $html);
        $this->assertStringContainsString('Draft', $html);
        $this->assertStringContainsString('font-icon-edit', $html);
    }

    public function testRepositoryPageShowsItsRepository(): void
    {
        [, $page] = $this->createHolderWithPage();

        $this->assertSame('example/alpha', $page->getCMSFields()->dataFieldByName('RepositoryInfo')->getValue());
        $this->assertNull($page->getCMSFields()->fieldByName('Root.Main.RepositoryMissing'));
    }

    public function testPublishStateLabel(): void
    {
        [, $page] = $this->createHolderWithPage();

        $this->assertSame('Draft', GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage::publishStateLabel($page));

        $page->publishSingle();
        $this->assertSame('Published', GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage::publishStateLabel($page));

        $page->Title = 'Changed';
        $page->write();
        $this->assertSame('Modified', GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage::publishStateLabel($page));
    }

    public function testRepositoryLinksToItsPageOnlyOnceItIsVisible(): void
    {
        $repository = GitHubRepository::create(['Name' => 'lonely', 'FullName' => 'example/lonely', 'HtmlUrl' => 'https://github.com/example/lonely']);
        $repository->write();

        $this->assertSame('https://github.com/example/lonely', $repository->Link());
        $this->assertTrue($repository->getIsExternalLink());

        [$holder, $page] = $this->createHolderWithPage();
        $repositoryID = $page->RepositoryID;

        // Each stage gets a freshly loaded repository: a record caches its relations.
        $linkInStage = static fn (string $stage): array => Versioned::withVersionedMode(
            static function () use ($stage, $repositoryID): array {
                Versioned::set_stage($stage);
                $repository = GitHubRepository::get()->byID($repositoryID);
                return [$repository->Link(), $repository->getIsExternalLink()];
            }
        );

        [$link, $external] = $linkInStage(Versioned::DRAFT);
        $this->assertStringStartsWith('/modules/alpha', $link);
        $this->assertFalse($external);

        $this->assertSame(
            ['https://github.com/example/alpha', true],
            $linkInStage(Versioned::LIVE),
            'A draft page is not linked on the website.'
        );

        $holder->publishSingle();
        $page->publishSingle();

        [$link, $external] = $linkInStage(Versioned::LIVE);
        $this->assertStringStartsWith('/modules/alpha', $link);
        $this->assertFalse($external);
    }

    public function testMetaDescriptionFallsBackToRepositoryDescription(): void
    {
        [, $page] = $this->createHolderWithPage();

        $this->assertSame('An example module.', $page->MetaComponents()['description']['attributes']['content']);

        $page->MetaDescription = 'Written by an editor.';
        $this->assertSame('Written by an editor.', $page->MetaComponents()['description']['attributes']['content']);
    }

    /**
     * Creates a holder page with one repository page below it, both as drafts.
     *
     * @return array{0: GitHubRepositoryHolderPage, 1: GitHubRepositoryPage}
     */
    private function createHolderWithPage(): array
    {
        $repository = GitHubRepository::create([
            'Name'        => 'alpha',
            'FullName'    => 'example/alpha',
            'HtmlUrl'     => 'https://github.com/example/alpha',
            'Description' => 'An example module.',
        ]);
        $repository->write();

        $holder = GitHubRepositoryHolderPage::create(['Title' => 'Modules', 'URLSegment' => 'modules']);
        $holder->write();

        $page = GitHubRepositoryPage::create([
            'Title'        => 'Alpha',
            'URLSegment'   => 'alpha',
            'ParentID'     => $holder->ID,
            'RepositoryID' => $repository->ID,
        ]);
        $page->write();

        return [$holder, $page];
    }
}
