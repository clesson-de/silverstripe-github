<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Elements;

use Clesson\Silverstripe\GitHub\Traits\RepositoryPageElementTrait;
use DNADesign\Elemental\Models\BaseElement;

/**
 * Content element that shows the key facts of the repository of a GitHubRepositoryPage:
 * title, description, latest version, install command, requirements, license,
 * stars, forks, translations and a link to GitHub.
 *
 * @property-read \Clesson\Silverstripe\GitHub\Models\GitHubRepository|null $Repository
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Elements
 */
class GitHubRepositoryHeaderElement extends BaseElement
{
    use RepositoryPageElementTrait;

    /**
     * @var string
     */
    private static string $singular_name = 'GitHub repository header';

    /**
     * @var string
     */
    private static string $plural_name = 'GitHub repository headers';

    /**
     * @var string
     */
    private static string $class_description = 'Shows version, install command, requirements and key figures of the repository of this page.';

    /**
     * @var bool
     */
    private static bool $inline_editable = true;

    /**
     * Returns the element type label shown in the CMS.
     *
     * @return string
     */
    public function getType(): string
    {
        return _t(__CLASS__ . '.TYPE', 'GitHub repository header');
    }
}
