<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Extensions;

use Clesson\JsonLd\Models\JsonLdContext;
use Clesson\Silverstripe\GitHub\Helpers\JsonLdHelper;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use SilverStripe\Core\Extension;

/**
 * Adds a SoftwareSourceCode node for the repository the page presents.
 *
 * Only registered if clesson-de/silverstripe-json-ld is installed.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Extensions
 * @extends Extension<GitHubRepositoryPage>
 */
class GitHubRepositoryPageJsonLdExtension extends Extension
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
        $nodes[] = JsonLdHelper::softwareSourceCodeNode(
            $this->getOwner()->Repository(),
            $context->nodeId(JsonLdHelper::REPOSITORY_FRAGMENT),
            $context->getPageUrl()
        );
    }
}
