<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Services;

use Clesson\Silverstripe\GitHub\Constants\RepositorySortField;
use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Constants\SortDirection;
use Clesson\Silverstripe\GitHub\Models\GitHubAccount;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Services\RepositoryFilter;
use SilverStripe\Dev\SapphireTest;

/**
 * Covers selecting repositories by account, language, name and status.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class RepositoryFilterTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** ID of the first test account. */
    private int $firstAccountID = 0;

    /** ID of the second test account. */
    private int $secondAccountID = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->firstAccountID = GitHubAccount::create(['Username' => 'first'])->write();
        $this->secondAccountID = GitHubAccount::create(['Username' => 'second'])->write();

        $repositories = [
            ['Name' => 'silverstripe-alpha', 'Language' => 'PHP', 'AccountID' => $this->firstAccountID, 'GitHubCreatedAt' => '2024-01-01 00:00:00'],
            ['Name' => 'silverstripe-beta', 'Language' => 'JavaScript', 'AccountID' => $this->firstAccountID, 'GitHubCreatedAt' => '2026-01-01 00:00:00'],
            ['Name' => 'gamma', 'Language' => 'PHP', 'AccountID' => $this->secondAccountID, 'GitHubCreatedAt' => '2025-01-01 00:00:00'],
            ['Name' => 'silverstripe-old', 'Language' => 'PHP', 'AccountID' => $this->secondAccountID, 'Status' => RepositoryStatus::DELETED],
        ];

        foreach ($repositories as $data) {
            GitHubRepository::create($data + ['FullName' => 'example/' . $data['Name']])->write();
        }
    }

    public function testSelectsNothingWithoutCriteria(): void
    {
        $filter = RepositoryFilter::create()->setStatuses([RepositoryStatus::ACTIVE])->setLimit(10);

        $this->assertFalse($filter->hasCriteria());
        $this->assertSame(0, $filter->getRepositories()->count());
    }

    public function testCombinesCriteria(): void
    {
        $names = RepositoryFilter::create()
            ->setAccountIDs([$this->firstAccountID])
            ->setLanguages(['PHP'])
            ->getRepositories()
            ->column('Name');

        $this->assertSame(['silverstripe-alpha'], $names);
    }

    public function testFiltersByNameAndStatus(): void
    {
        $filter = RepositoryFilter::create()->setName('silverstripe');

        $this->assertSame(
            ['silverstripe-alpha', 'silverstripe-beta', 'silverstripe-old'],
            $filter->getRepositories()->column('Name')
        );

        $this->assertSame(
            ['silverstripe-alpha', 'silverstripe-beta'],
            $filter->setStatuses([RepositoryStatus::ACTIVE])->getRepositories()->column('Name')
        );
    }

    public function testSortsAndLimits(): void
    {
        $names = RepositoryFilter::create()
            ->setLanguages(['PHP', 'JavaScript'])
            ->setStatuses([RepositoryStatus::ACTIVE])
            ->setSort(RepositorySortField::GITHUB_CREATED_AT, SortDirection::DESC)
            ->setLimit(2)
            ->getRepositories()
            ->column('Name');

        $this->assertSame(['silverstripe-beta', 'gamma'], $names);
    }

    public function testUnknownSortFallsBackToName(): void
    {
        $names = RepositoryFilter::create()
            ->setAccountIDs([$this->secondAccountID])
            ->setSort('Unknown; DROP TABLE', 'sideways')
            ->getRepositories()
            ->column('Name');

        $this->assertSame(['gamma', 'silverstripe-old'], $names);
    }

    public function testAvailableLanguages(): void
    {
        $this->assertSame(
            ['JavaScript' => 'JavaScript', 'PHP' => 'PHP'],
            RepositoryFilter::availableLanguages()
        );
    }

    public function testParseList(): void
    {
        $this->assertSame(['PHP', 'Go'], RepositoryFilter::parseList('["PHP"," Go "]'));
        $this->assertSame(['PHP', 'Go'], RepositoryFilter::parseList('PHP, Go,'));
        $this->assertSame([], RepositoryFilter::parseList(''));
        $this->assertSame([], RepositoryFilter::parseList(null));
    }
}
