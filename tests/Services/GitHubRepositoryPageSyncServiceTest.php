<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Services;

use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use Clesson\Silverstripe\GitHub\Services\GitHubRepositoryPageSyncService;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Versioned\Versioned;

/**
 * Covers creating, keeping and unpublishing repository pages during the sync.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubRepositoryPageSyncServiceTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        Versioned::set_stage(Versioned::DRAFT);
    }

    public function testCreatesDraftPagesWithDefaultElementsForSelectedRepositories(): void
    {
        $alpha = $this->createRepository('module-alpha');
        $this->createRepository('other');
        $this->createRepository('module-old', RepositoryStatus::DELETED);
        $holder = $this->createHolder('module');

        $log = $this->runSync();

        $pages = GitHubRepositoryPage::get()->filter('ParentID', $holder->ID);
        $this->assertSame([$alpha->ID], $pages->column('RepositoryID'));

        /** @var GitHubRepositoryPage $page */
        $page = $pages->first();
        $this->assertSame('module-alpha', $page->Title);
        $this->assertSame('module-alpha', $page->URLSegment);
        $this->assertFalse($page->isPublished(), 'New pages are drafts by default.');
        $this->assertSame(2, $page->ElementalArea()->Elements()->count());
        $this->assertStringContainsString('[Created as draft] example/module-alpha', implode("\n", $log));
    }

    public function testSecondRunKeepsEditorChanges(): void
    {
        $this->createRepository('module-alpha');
        $this->createHolder('module');
        $this->runSync();

        /** @var GitHubRepositoryPage $page */
        $page = GitHubRepositoryPage::get()->first();
        $page->Title = 'Edited by an editor';
        $page->write();
        $page->ElementalArea()->Elements()->filter('ClassName', GitHubRepositoryHeaderElement::class)->first()->delete();

        $this->runSync();

        $this->assertSame(1, GitHubRepositoryPage::get()->count());
        $page = GitHubRepositoryPage::get()->first();
        $this->assertSame('Edited by an editor', $page->Title);
        $this->assertSame(1, $page->ElementalArea()->Elements()->count());
    }

    public function testPublishesNewPagesOnlyBelowAPublishedHolder(): void
    {
        $this->createRepository('module-alpha');
        $holder = $this->createHolder('module', true);

        $log = $this->runSync();
        $this->assertFalse(GitHubRepositoryPage::get()->first()->isPublished());
        $this->assertStringContainsString('holder page is not published', implode("\n", $log));

        GitHubRepositoryPage::get()->first()->doArchive();
        GitHubRepository::get()->first()->update(['DetailPageSuppressed' => false])->write();
        $holder->publishSingle();

        $log = $this->runSync();
        /** @var GitHubRepositoryPage $page */
        $page = GitHubRepositoryPage::get()->first();
        $this->assertTrue($page->isPublished());
        $this->assertTrue($page->ElementalArea()->isPublished(), 'The elements are published with the page.');
        $this->assertStringContainsString('[Created and published]', implode("\n", $log));
    }

    public function testUnpublishesPagesWhoseRepositoryIsNoLongerSelected(): void
    {
        $repository = $this->createRepository('module-alpha');
        $holder = $this->createHolder('module', true);
        $holder->publishSingle();
        $this->runSync();
        $this->assertTrue(GitHubRepositoryPage::get()->first()->isPublished());

        $repository->Status = RepositoryStatus::DELETED;
        $repository->write();
        $log = $this->runSync();

        /** @var GitHubRepositoryPage $page */
        $page = GitHubRepositoryPage::get()->first();
        $this->assertNotNull($page, 'The draft stays for the editors.');
        $this->assertFalse($page->isPublished());
        $this->assertStringContainsString('[Unpublished]', implode("\n", $log));

        $repository->Status = RepositoryStatus::ACTIVE;
        $repository->write();
        $this->runSync();
        $this->assertSame(1, GitHubRepositoryPage::get()->count(), 'A returning repository gets no second page.');
        $this->assertFalse(GitHubRepositoryPage::get()->first()->isPublished(), 'Editors decide whether to publish it again.');
    }

    public function testArchivedPagesAreNotCreatedAgain(): void
    {
        $repository = $this->createRepository('module-alpha');
        $this->createHolder('module');
        $this->runSync();

        GitHubRepositoryPage::get()->first()->doArchive();
        $this->assertTrue((bool) GitHubRepository::get()->byID($repository->ID)->DetailPageSuppressed);

        $log = $this->runSync();
        $this->assertSame(0, GitHubRepositoryPage::get()->count());
        $this->assertStringContainsString('[Skipped] example/module-alpha: its page was archived.', implode("\n", $log));

        GitHubRepository::get()->byID($repository->ID)->update(['DetailPageSuppressed' => false])->write();
        $this->runSync();
        $this->assertSame(1, GitHubRepositoryPage::get()->count(), 'Clearing the flag brings the page back.');
    }

    public function testRepositoryGetsOnlyOnePageAcrossHolders(): void
    {
        $this->createRepository('module-alpha');
        $first = $this->createHolder('module');
        $second = $this->createHolder('alpha');

        $log = $this->runSync();

        $this->assertSame([$first->ID], GitHubRepositoryPage::get()->column('ParentID'));
        $this->assertStringContainsString('already has a page below another page (#' . $first->ID . ')', implode("\n", $log));
        $this->assertSame(0, GitHubRepositoryPage::get()->filter('ParentID', $second->ID)->count());
    }

    public function testHolderWithoutFilterCreatesNothing(): void
    {
        $this->createRepository('module-alpha');
        GitHubRepositoryHolderPage::create(['Title' => 'Empty'])->write();

        $log = $this->runSync();

        $this->assertSame(0, GitHubRepositoryPage::get()->count());
        $this->assertStringContainsString('No filter set, skipped.', implode("\n", $log));
    }

    /**
     * Runs the page sync and returns its log lines.
     *
     * @return array<int, string>
     */
    private function runSync(): array
    {
        return GitHubRepositoryPageSyncService::create()->run();
    }

    /**
     * Creates a synced repository.
     *
     * @param string $name
     * @param string $status
     * @return GitHubRepository
     */
    private function createRepository(string $name, string $status = RepositoryStatus::ACTIVE): GitHubRepository
    {
        $repository = GitHubRepository::create([
            'Name'     => $name,
            'FullName' => 'example/' . $name,
            'HtmlUrl'  => 'https://github.com/example/' . $name,
            'Status'   => $status,
        ]);
        $repository->write();

        return $repository;
    }

    /**
     * Creates a holder page that selects repositories by name.
     *
     * @param string $filterName
     * @param bool $publishNewPages
     * @return GitHubRepositoryHolderPage
     */
    private function createHolder(string $filterName, bool $publishNewPages = false): GitHubRepositoryHolderPage
    {
        $holder = GitHubRepositoryHolderPage::create([
            'Title'           => 'Holder ' . $filterName,
            'FilterName'      => $filterName,
            'PublishNewPages' => $publishNewPages,
        ]);
        $holder->write();

        return $holder;
    }
}
