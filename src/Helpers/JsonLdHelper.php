<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Helpers;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use SilverStripe\CMS\Model\SiteTree;

/**
 * Builds schema.org nodes for repositories, repository pages and lists as plain arrays.
 *
 * Used by the optional JSON-LD extensions (clesson-de/silverstripe-json-ld). The helper
 * itself does not depend on that module. Only data that is stored for a repository is
 * output; empty values are left out.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Helpers
 */
class JsonLdHelper
{
    /** schema.org type of a repository. */
    public const string TYPE_SOFTWARE_SOURCE_CODE = 'SoftwareSourceCode';

    /** schema.org type of a list of repositories or repository pages. */
    public const string TYPE_ITEM_LIST = 'ItemList';

    /** schema.org type of one list entry. */
    public const string TYPE_LIST_ITEM = 'ListItem';

    /** Fragment of the @id of a repository node, appended to the URL that presents the repository. */
    public const string REPOSITORY_FRAGMENT = 'repository';

    /** Fragment of the @id of the list of repository pages on a holder page. */
    public const string REPOSITORIES_FRAGMENT = 'repositories';

    /** Prefix of the node id fragment of an element, followed by the element ID. */
    public const string ID_PREFIX = 'element-';

    /**
     * Returns the @id of a repository node, the same on every page.
     *
     * It is based on the URL that presents the repository: its page if one is visible,
     * otherwise its GitHub URL. On the repository page it therefore equals the node id
     * of the page, so the page and a single repository element on it build one node.
     *
     * @param GitHubRepository $repository
     * @return string
     */
    public static function repositoryId(GitHubRepository $repository): string
    {
        return $repository->AbsoluteLink() . '#' . self::REPOSITORY_FRAGMENT;
    }

    /**
     * Returns a SoftwareSourceCode node for the repository, or an empty array if it does not exist.
     *
     * @param GitHubRepository $repository
     * @param string $id Node @id.
     * @param string $url URL of the page that presents the repository.
     * @return array<string, mixed>
     */
    public static function softwareSourceCodeNode(GitHubRepository $repository, string $id, string $url): array
    {
        if (!$repository->exists()) {
            return [];
        }
        return self::withoutEmpty([
            '@type' => self::TYPE_SOFTWARE_SOURCE_CODE,
            '@id' => $id,
            'name' => self::repositoryName($repository),
            'description' => self::repositoryDescription($repository),
            'url' => $url,
            'codeRepository' => (string) $repository->HtmlUrl,
            'programmingLanguage' => (string) $repository->Language,
            'license' => (string) $repository->License,
            'version' => (string) $repository->LatestTag,
            'dateCreated' => self::isoDate($repository, 'GitHubCreatedAt'),
            'dateModified' => self::isoDate($repository, 'GitHubUpdatedAt'),
        ]);
    }

    /**
     * Returns an ItemList node of repositories, each linked to its page or, without one, to GitHub.
     *
     * @param iterable<GitHubRepository> $repositories The repositories in the order they are shown.
     * @param string $id
     * @param string $name
     * @return array<string, mixed>
     */
    public static function repositoryListNode(iterable $repositories, string $id, string $name): array
    {
        $items = [];
        foreach ($repositories as $repository) {
            $items[] = ['name' => self::repositoryName($repository), 'url' => $repository->AbsoluteLink()];
        }
        return self::itemListNode($items, $id, $name);
    }

    /**
     * Returns an ItemList node of pages.
     *
     * @param iterable<SiteTree> $pages The pages in the order they are shown.
     * @param string $id
     * @param string $name
     * @return array<string, mixed>
     */
    public static function pageListNode(iterable $pages, string $id, string $name): array
    {
        $items = [];
        foreach ($pages as $page) {
            $items[] = ['name' => (string) $page->Title, 'url' => (string) $page->AbsoluteLink()];
        }
        return self::itemListNode($items, $id, $name);
    }

    /**
     * Returns the name shown on the website: the promotion title, otherwise the repository name.
     *
     * @param GitHubRepository $repository
     * @return string
     */
    public static function repositoryName(GitHubRepository $repository): string
    {
        return (string) $repository->PromotionTitle ?: (string) $repository->Name;
    }

    /**
     * Returns the description shown on the website as plain text: the promotion description,
     * otherwise the GitHub description.
     *
     * @param GitHubRepository $repository
     * @return string
     */
    public static function repositoryDescription(GitHubRepository $repository): string
    {
        $promotion = trim($repository->dbObject('PromotionDescription')->Plain());
        return $promotion !== '' ? $promotion : trim((string) $repository->Description);
    }

    /**
     * Returns an ItemList node, or an empty array without items.
     *
     * @param array<int, array{name: string, url: string}> $items
     * @param string $id
     * @param string $name
     * @return array<string, mixed>
     */
    private static function itemListNode(array $items, string $id, string $name): array
    {
        if ($items === []) {
            return [];
        }
        $entries = [];
        foreach ($items as $index => $item) {
            $entries[] = self::withoutEmpty(['@type' => self::TYPE_LIST_ITEM, 'position' => $index + 1] + $item);
        }
        return self::withoutEmpty([
            '@type' => self::TYPE_ITEM_LIST,
            '@id' => $id,
            'name' => $name,
            'numberOfItems' => count($entries),
            'itemListElement' => $entries,
        ]);
    }

    /**
     * Returns a date field as ISO 8601, or null if it is empty.
     *
     * @param GitHubRepository $repository
     * @param string $field
     * @return string|null
     */
    private static function isoDate(GitHubRepository $repository, string $field): ?string
    {
        if (!$repository->getField($field)) {
            return null;
        }
        return $repository->dbObject($field)->Rfc3339();
    }

    /**
     * Removes null values and empty strings.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private static function withoutEmpty(array $node): array
    {
        return array_filter($node, static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
