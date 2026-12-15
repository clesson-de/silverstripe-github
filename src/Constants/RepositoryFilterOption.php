<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Constants;

/**
 * Filters an editor can offer visitors above a repository list.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Constants
 */
final class RepositoryFilterOption
{
    /**
     * Free-text search over name, title and description.
     */
    public const SEARCH = 'Search';

    /**
     * Filter by programming language.
     */
    public const LANGUAGE = 'Language';

    /**
     * Filter by the languages a module is translated into.
     */
    public const TRANSLATION = 'Translation';

    /**
     * Filter by GitHub account.
     */
    public const ACCOUNT = 'Account';

    /**
     * Returns all filter options as a translatable map.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::SEARCH      => _t(__CLASS__ . '.SEARCH', 'Search'),
            self::LANGUAGE    => _t(__CLASS__ . '.LANGUAGE', 'Programming language'),
            self::TRANSLATION => _t(__CLASS__ . '.TRANSLATION', 'Available languages (translations)'),
            self::ACCOUNT     => _t(__CLASS__ . '.ACCOUNT', 'Account'),
        ];
    }

    /**
     * Returns the translated label for a given value.
     *
     * @param mixed $value
     * @return string
     */
    public static function label(mixed $value): string
    {
        $options = self::options();

        return isset($options[$value]) ? $options[$value] : (string) $value;
    }
}
