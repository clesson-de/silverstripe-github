<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Extensions;

use Clesson\JsonLd\Models\JsonLdContext;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositorySingleElement;
use Clesson\Silverstripe\GitHub\Helpers\JsonLdHelper;
use SilverStripe\Core\Extension;

/**
 * Adds an ItemList node with the repositories the list element shows.
 *
 * The single repository element inherits this extension from the list element; it
 * gets its own node from GitHubRepositorySingleElementJsonLdExtension instead. Only
 * registered if clesson-de/silverstripe-json-ld is installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Extensions
 * @extends Extension<GitHubRepositoryListElement>
 */
class GitHubRepositoryListElementJsonLdExtension extends Extension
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
        $element = $this->getOwner();
        if ($element instanceof GitHubRepositorySingleElement) {
            return;
        }
        $nodes[] = JsonLdHelper::repositoryListNode(
            $element->getFilteredRepositories(),
            $context->nodeId(JsonLdHelper::ID_PREFIX . $element->ID),
            (string) $element->Title
        );
    }
}
