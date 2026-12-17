<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Elements;

use Clesson\Silverstripe\GitHub\Traits\RepositoryPageElementTrait;
use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\i18n\i18n;

/**
 * Content element that shows the README of the repository of a GitHubRepositoryPage.
 *
 * The README is written in English. On pages in other languages the element
 * says so above the text.
 *
 * @property-read \Clesson\Silverstripe\GitHub\Models\GitHubRepository|null $Repository
 * @property-read bool $ShowLanguageNotice
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Elements
 */
class GitHubRepositoryReadmeElement extends BaseElement
{
    use RepositoryPageElementTrait;

    /** Language the READMEs are written in. */
    public const README_LANGUAGE = 'en';

    /**
     * @var string
     */
    private static string $singular_name = 'GitHub repository README';

    /**
     * @var string
     */
    private static string $plural_name = 'GitHub repository READMEs';

    /**
     * @var string
     */
    private static string $class_description = 'Shows the README of the repository of this page.';

    /**
     * @var bool
     */
    private static bool $inline_editable = true;

    /**
     * Whether the page language differs from the README language, so visitors are told it is in English.
     *
     * @return bool
     */
    public function getShowLanguageNotice(): bool
    {
        return i18n::getData()->langFromLocale(i18n::get_locale()) !== self::README_LANGUAGE;
    }

    /**
     * Returns the element type label shown in the CMS.
     *
     * @return string
     */
    public function getType(): string
    {
        return _t(__CLASS__ . '.TYPE', 'GitHub repository README');
    }
}
