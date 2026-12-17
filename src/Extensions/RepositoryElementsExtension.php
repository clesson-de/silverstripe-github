<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Extensions;

use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryReadmeElement;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use SilverStripe\Core\Extension;

/**
 * Offers the repository page elements only on GitHubRepositoryPage.
 *
 * They show the repository of the page they are placed on, so on any other
 * page they would stay empty.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Extensions
 */
class RepositoryElementsExtension extends Extension
{
    /**
     * Elements that need a repository page.
     *
     * @var array<int, string>
     */
    private const REPOSITORY_PAGE_ELEMENTS = [
        GitHubRepositoryHeaderElement::class,
        GitHubRepositoryReadmeElement::class,
    ];

    /**
     * Removes the repository page elements from the element types of other pages.
     *
     * Called by Elemental's ElementalAreasExtension::getElementalTypes().
     *
     * @param string $class Class of the page the types are for.
     * @param array<string, string> $list Element class => type label.
     * @return void
     */
    public function updateAvailableTypesForClass(string $class, array &$list): void
    {
        if (is_a($class, GitHubRepositoryPage::class, true)) {
            return;
        }

        foreach (self::REPOSITORY_PAGE_ELEMENTS as $elementClass) {
            unset($list[$elementClass]);
        }
    }
}
