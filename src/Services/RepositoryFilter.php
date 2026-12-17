<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Services;

use Clesson\Silverstripe\GitHub\Constants\RepositorySortField;
use Clesson\Silverstripe\GitHub\Constants\SortDirection;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataList;

/**
 * Selects GitHub repositories by account, programming language and name.
 *
 * Shared by everything that lets editors choose repositories through filters,
 * such as the repository list element. Without any criterion the filter
 * selects nothing, so an unconfigured filter never lists every repository.
 *
 * Usage:
 *
 *     RepositoryFilter::create()
 *         ->setAccountIDs([1, 2])
 *         ->setName('silverstripe')
 *         ->setSort(RepositorySortField::NAME, SortDirection::ASC)
 *         ->getRepositories();
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Services
 */
class RepositoryFilter
{
    use Injectable;

    /** Separator of the comma-separated format of stored multi-value fields. */
    private const LIST_SEPARATOR = ',';

    /**
     * IDs of the accounts whose repositories are selected; empty for any account.
     *
     * @var array<int, int>
     */
    private array $accountIDs = [];

    /**
     * Programming languages that are selected; empty for any language.
     *
     * @var array<int, string>
     */
    private array $languages = [];

    /** Text the repository name must contain; empty for any name. */
    private string $name = '';

    /**
     * Statuses that are selected, see RepositoryStatus; empty for any status.
     *
     * @var array<int, string>
     */
    private array $statuses = [];

    /** Field to sort by, see RepositorySortField. */
    private string $sortField = RepositorySortField::NAME;

    /** Sort direction, see SortDirection. */
    private string $sortDirection = SortDirection::ASC;

    /** Maximum number of repositories; 0 for no limit. */
    private int $limit = 0;

    /**
     * Selects only repositories of these accounts.
     *
     * @param array<int, int|string> $accountIDs
     * @return $this
     */
    public function setAccountIDs(array $accountIDs): static
    {
        $this->accountIDs = array_values(array_filter(array_map('intval', $accountIDs)));
        return $this;
    }

    /**
     * Selects only repositories in these programming languages.
     *
     * @param array<int, string> $languages
     * @return $this
     */
    public function setLanguages(array $languages): static
    {
        $this->languages = array_values(array_filter(array_map('trim', $languages), 'strlen'));
        return $this;
    }

    /**
     * Selects only repositories whose name contains this text.
     *
     * @param string $name
     * @return $this
     */
    public function setName(string $name): static
    {
        $this->name = trim($name);
        return $this;
    }

    /**
     * Selects only repositories with one of these statuses.
     *
     * This narrows the selection but is not a criterion of its own: a filter
     * with only statuses still selects nothing.
     *
     * @param array<int, string> $statuses RepositoryStatus constants.
     * @return $this
     */
    public function setStatuses(array $statuses): static
    {
        $this->statuses = array_values($statuses);
        return $this;
    }

    /**
     * Sets the order; unknown values fall back to name, ascending.
     *
     * @param string|null $field RepositorySortField constant.
     * @param string|null $direction SortDirection constant.
     * @return $this
     */
    public function setSort(?string $field, ?string $direction): static
    {
        $this->sortField = array_key_exists((string) $field, RepositorySortField::options())
            ? (string) $field
            : RepositorySortField::NAME;

        $this->sortDirection = array_key_exists((string) $direction, SortDirection::options())
            ? (string) $direction
            : SortDirection::ASC;

        return $this;
    }

    /**
     * Limits the number of repositories.
     *
     * @param int $limit 0 or less for no limit.
     * @return $this
     */
    public function setLimit(int $limit): static
    {
        $this->limit = max(0, $limit);
        return $this;
    }

    /**
     * Whether at least one criterion (account, language or name) is set.
     *
     * @return bool
     */
    public function hasCriteria(): bool
    {
        return $this->accountIDs !== [] || $this->languages !== [] || $this->name !== '';
    }

    /**
     * Returns the selected repositories, or an empty list if no criterion is set.
     *
     * @return DataList
     */
    public function getRepositories(): DataList
    {
        if (!$this->hasCriteria()) {
            return GitHubRepository::get()->filter('ID', 0);
        }

        $list = GitHubRepository::get();

        if ($this->accountIDs !== []) {
            $list = $list->filter('AccountID', $this->accountIDs);
        }

        if ($this->languages !== []) {
            $list = $list->filter('Language', $this->languages);
        }

        if ($this->name !== '') {
            $list = $list->filter('Name:PartialMatch', $this->name);
        }

        if ($this->statuses !== []) {
            $list = $list->filter('Status', $this->statuses);
        }

        $list = $list->sort($this->sortField, $this->sortDirection);

        if ($this->limit > 0) {
            $list = $list->limit($this->limit);
        }

        return $list;
    }

    /**
     * Returns all programming languages of the synced repositories, for selection fields.
     *
     * @return array<string, string> Language => language, sorted.
     */
    public static function availableLanguages(): array
    {
        $languages = GitHubRepository::get()
            ->exclude('Language', ['', null])
            ->columnUnique('Language');

        sort($languages);

        return array_combine($languages, $languages) ?: [];
    }

    /**
     * Parses a stored multi-value field (JSON array or comma-separated) into a list of strings.
     *
     * @param string|null $value
     * @return array<int, string>
     */
    public static function parseList(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        $items = is_array($decoded) ? $decoded : explode(self::LIST_SEPARATOR, $value);

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => trim((string) $item),
            $items
        )));
    }
}
