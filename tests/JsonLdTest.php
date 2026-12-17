<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests;

use Clesson\JsonLd\Services\JsonLdCollector;
use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositorySingleElement;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Versioned\Versioned;

/**
 * Checks the optional schema.org nodes of the pages and elements (clesson-de/silverstripe-json-ld).
 *
 * Skipped if the JSON-LD module is not installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class JsonLdTest extends SapphireTest
{
    /** @var bool */
    protected $usesDatabase = true;

    /** Skip without the JSON-LD module; work in the draft stage as an administrator. */
    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(JsonLdCollector::class)) {
            $this->markTestSkipped('clesson-de/silverstripe-json-ld is not installed.');
        }
        Versioned::set_stage(Versioned::DRAFT);
        $this->logInWithPermission('ADMIN');
    }

    /** A repository page becomes a SoftwareSourceCode node with the data shown on the website. */
    public function testRepositoryPage(): void
    {
        $page = $this->repositoryPage($this->holder(), $this->repository('alpha', [
            'PromotionTitle'       => 'Alpha module',
            'PromotionDescription' => '<p>Builds <strong>things</strong>.</p>',
            'Description'          => 'GitHub description',
            'Language'             => 'PHP',
            'License'              => 'BSD-3-Clause',
            'LatestTag'            => '1.2.0',
            'GitHubCreatedAt'      => '2025-01-02 03:04:05',
            'GitHubUpdatedAt'      => '2026-05-06 07:08:09',
        ]));

        $node = $this->onlyNode($page);

        self::assertSame('SoftwareSourceCode', $node['@type']);
        self::assertSame($page->AbsoluteLink() . '#repository', $node['@id']);
        self::assertSame($page->AbsoluteLink(), $node['url']);
        self::assertSame('Alpha module', $node['name']);
        self::assertSame('Builds things.', $node['description']);
        self::assertSame('https://github.com/example/alpha', $node['codeRepository']);
        self::assertSame('PHP', $node['programmingLanguage']);
        self::assertSame('BSD-3-Clause', $node['license']);
        self::assertSame('1.2.0', $node['version']);
        self::assertMatchesRegularExpression('/^2025-01-02T03:04:05/', $node['dateCreated']);
        self::assertMatchesRegularExpression('/^2026-05-06T07:08:09/', $node['dateModified']);
    }

    /** Empty fields are left out; the GitHub description replaces a missing promotion description. */
    public function testEmptyFieldsAreLeftOut(): void
    {
        $page = $this->repositoryPage($this->holder(), $this->repository('alpha', ['Description' => 'From GitHub']));

        $node = $this->onlyNode($page);

        self::assertSame('From GitHub', $node['description']);
        self::assertSame('alpha', $node['name'], 'The sync sets the promotion title from the name.');
        foreach (['programmingLanguage', 'license', 'version', 'dateCreated', 'dateModified'] as $property) {
            self::assertArrayNotHasKey($property, $node);
        }
    }

    /** A page without a repository produces no JSON-LD. */
    public function testRepositoryPageWithoutRepository(): void
    {
        $page = GitHubRepositoryPage::create(['Title' => 'Orphan', 'ParentID' => $this->holder()->ID]);
        $page->write();

        self::assertTrue(JsonLdCollector::singleton()->collect($page)->isEmpty());
    }

    /** A single element for the repository of its own page merges into the node of the page. */
    public function testSingleElementMergesWithRepositoryPage(): void
    {
        $page = $this->repositoryPage($this->holder(), $this->repository('alpha', ['License' => 'MIT']));
        $this->add($page, GitHubRepositorySingleElement::create(['FilterName' => 'alpha']));

        $node = $this->onlyNode($page);

        self::assertSame($page->AbsoluteLink() . '#repository', $node['@id']);
        self::assertSame('MIT', $node['license']);
    }

    /** On another page a single element links to the repository page and adds no list. */
    public function testSingleElementOnAnotherPage(): void
    {
        $holder = $this->holder();
        $repositoryPage = $this->repositoryPage($holder, $this->repository('alpha'));
        $other = $this->holder('Other');
        $this->add($other, GitHubRepositorySingleElement::create(['FilterName' => 'alpha']));

        $node = $this->onlyNode($other);

        self::assertSame('SoftwareSourceCode', $node['@type']);
        self::assertSame($repositoryPage->AbsoluteLink() . '#repository', $node['@id']);
        self::assertSame($repositoryPage->AbsoluteLink(), $node['url']);
    }

    /** A list element becomes an ItemList of the active repositories it shows. */
    public function testListElement(): void
    {
        $holder = $this->holder();
        $withPage = $this->repositoryPage($holder, $this->repository('alpha'));
        $this->repository('beta', ['PromotionTitle' => 'Beta module']);
        $this->repository('gamma', ['Status' => RepositoryStatus::DELETED]);
        $other = $this->holder('Other');
        $element = GitHubRepositoryListElement::create(['Title' => 'Modules', 'FilterName' => 'a']);
        $this->add($other, $element);

        $node = $this->onlyNode($other);

        self::assertSame('ItemList', $node['@type']);
        self::assertStringEndsWith('#element-' . $element->ID, $node['@id']);
        self::assertSame('Modules', $node['name']);
        self::assertSame(2, $node['numberOfItems']);
        self::assertSame([1, 2], array_column($node['itemListElement'], 'position'));
        self::assertSame(['alpha', 'Beta module'], array_column($node['itemListElement'], 'name'));
        self::assertSame(
            [$withPage->AbsoluteLink(), 'https://github.com/example/beta'],
            array_column($node['itemListElement'], 'url')
        );
    }

    /** A holder page becomes an ItemList of its repository pages. */
    public function testHolderPage(): void
    {
        $holder = $this->holder();
        $alpha = $this->repositoryPage($holder, $this->repository('alpha'));
        $beta = $this->repositoryPage($holder, $this->repository('beta'));

        $node = $this->onlyNode($holder);

        self::assertSame('ItemList', $node['@type']);
        self::assertSame($holder->AbsoluteLink() . '#repositories', $node['@id']);
        self::assertSame('Modules', $node['name']);
        self::assertSame(['Alpha', 'Beta'], array_column($node['itemListElement'], 'name'));
        self::assertSame(
            [$alpha->AbsoluteLink(), $beta->AbsoluteLink()],
            array_column($node['itemListElement'], 'url')
        );
    }

    /** A holder page without repository pages produces no JSON-LD. */
    public function testEmptyHolderPage(): void
    {
        self::assertTrue(JsonLdCollector::singleton()->collect($this->holder())->isEmpty());
    }

    /**
     * Write a repository.
     *
     * @param string $name
     * @param array<string, mixed> $data
     * @return GitHubRepository
     */
    private function repository(string $name, array $data = []): GitHubRepository
    {
        $repository = GitHubRepository::create($data + [
            'Name'     => $name,
            'FullName' => 'example/' . $name,
            'HtmlUrl'  => 'https://github.com/example/' . $name,
        ]);
        $repository->write();
        return $repository;
    }

    /** Write a holder page. */
    private function holder(string $title = 'Modules'): GitHubRepositoryHolderPage
    {
        $holder = GitHubRepositoryHolderPage::create(['Title' => $title]);
        $holder->write();
        return $holder;
    }

    /** Write a repository page below the holder, titled like the repository name. */
    private function repositoryPage(GitHubRepositoryHolderPage $holder, GitHubRepository $repository): GitHubRepositoryPage
    {
        $page = GitHubRepositoryPage::create([
            'Title'        => ucfirst((string) $repository->Name),
            'ParentID'     => $holder->ID,
            'RepositoryID' => $repository->ID,
        ]);
        $page->write();
        return $page;
    }

    /** Add an element to the content area of the page. */
    private function add(SiteTree $page, BaseElement $element): void
    {
        $element->ParentID = $page->ElementalAreaID;
        $element->write();
    }

    /** Return the only node of the page graph. */
    private function onlyNode(SiteTree $page): array
    {
        $nodes = JsonLdCollector::singleton()->collect($page)->getNodes();
        self::assertCount(1, $nodes);
        return $nodes[0];
    }
}
