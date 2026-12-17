<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Traits;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;

/**
 * Shared behaviour of content elements that show the repository of the
 * GitHubRepositoryPage they are placed on.
 *
 * Use it in a BaseElement subclass. Outside a repository page such an element
 * has no repository and renders nothing; RepositoryElementsExtension keeps
 * editors from adding it to other pages.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Traits
 */
trait RepositoryPageElementTrait
{
    /**
     * Returns the repository of the page the element is placed on.
     *
     * @return GitHubRepository|null Null outside a repository page or if the page has no repository.
     */
    public function getRepository(): ?GitHubRepository
    {
        $page = $this->getPage();

        if (!$page instanceof GitHubRepositoryPage) {
            return null;
        }

        $repository = $page->Repository();

        return $repository->exists() ? $repository : null;
    }

    /**
     * Returns the repository name, or a hint that the element only works on repository pages.
     *
     * @return string
     */
    public function getSummary(): string
    {
        $repository = $this->getRepository();

        return $repository
            ? (string) $repository->FullName
            : _t(self::class . '.ONLY_ON_REPOSITORY_PAGE', 'Shows content only on a GitHub repository page.');
    }
}
