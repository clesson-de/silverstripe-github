<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Extensions;

use Clesson\JsonLd\Models\JsonLdContext;
use Clesson\Silverstripe\GitHub\Helpers\JsonLdHelper;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Extension;

/**
 * Adds an ItemList node with the repository pages below the holder page.
 *
 * Only pages of the current stage that the visitor may view are listed, so on the
 * website drafts and unpublished pages are left out. Only registered if
 * clesson-de/silverstripe-json-ld is installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Extensions
 * @extends Extension<GitHubRepositoryHolderPage>
 */
class GitHubRepositoryHolderPageJsonLdExtension extends Extension
{
    /**
     * Adds the list node.
     *
     * @param array<int, mixed> $nodes
     * @param JsonLdContext $context
     * @return void
     */
    protected function updateJsonLd(array &$nodes, JsonLdContext $context): void
    {
        $holder = $this->getOwner();
        $pages = array_filter(
            $holder->getRepositoryPages()->toArray(),
            static fn (SiteTree $page): bool => $page->canView()
        );
        $nodes[] = JsonLdHelper::pageListNode(
            $pages,
            $context->nodeId(JsonLdHelper::REPOSITORIES_FRAGMENT),
            (string) $holder->Title
        );
    }
}
