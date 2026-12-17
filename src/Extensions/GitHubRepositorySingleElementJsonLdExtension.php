<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Extensions;

use Clesson\JsonLd\Models\JsonLdContext;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositorySingleElement;
use Clesson\Silverstripe\GitHub\Helpers\JsonLdHelper;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use SilverStripe\Core\Extension;

/**
 * Adds a SoftwareSourceCode node for the repository the single repository element shows.
 *
 * The node id is the same on every page (see JsonLdHelper::repositoryId()), so on the
 * repository's own page it merges with the node of the page. Only registered if
 * clesson-de/silverstripe-json-ld is installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Extensions
 * @extends Extension<GitHubRepositorySingleElement>
 */
class GitHubRepositorySingleElementJsonLdExtension extends Extension
{
    /**
     * Adds the repository node.
     *
     * @param array<int, mixed> $nodes
     * @param JsonLdContext $context
     * @return void
     */
    protected function updateJsonLd(array &$nodes, JsonLdContext $context): void
    {
        $repository = $this->getOwner()->getFilteredRepository();
        if (!$repository instanceof GitHubRepository) {
            return;
        }
        $nodes[] = JsonLdHelper::softwareSourceCodeNode(
            $repository,
            JsonLdHelper::repositoryId($repository),
            $repository->AbsoluteLink()
        );
    }
}
