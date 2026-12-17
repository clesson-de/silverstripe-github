<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Services;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\Model\Locale;
use TractorCow\Fluent\State\FluentState;

/**
 * Creates and unpublishes repository pages below every GitHubRepositoryHolderPage.
 *
 * For each holder page it creates a page for every selected repository that
 * has none yet, and unpublishes pages whose repository is no longer selected.
 * Existing pages are never rewritten, so what editors add stays. Pages an
 * editor archived are not created again (GitHubRepository::DetailPageSuppressed).
 *
 * With Fluent, new pages are created in the default locale, get their default
 * elements there and are then localised into all other locales, which copies
 * the content area. Publishing and unpublishing happen in every locale.
 *
 * Usage: GitHubRepositoryPageSyncService::create()->run() returns the log lines.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Services
 */
class GitHubRepositoryPageSyncService
{
    use Injectable;

    /**
     * Log lines collected during a run.
     *
     * @var array<int, string>
     */
    private array $logLines = [];

    /**
     * Synchronises the repository pages of all holder pages.
     *
     * Works in the draft stage: Elemental creates content areas only there,
     * and new pages are drafts unless their holder publishes them.
     *
     * @return array<int, string> Log lines.
     */
    public function run(): array
    {
        $this->logLines = [];

        Versioned::withVersionedMode(function (): void {
            Versioned::set_stage(Versioned::DRAFT);

            $holders = $this->inLocale($this->getDefaultLocale(), static function (): array {
                return GitHubRepositoryHolderPage::get()->sort(['Sort' => 'ASC', 'ID' => 'ASC'])->toArray();
            });

            if ($holders === []) {
                $this->log('No repository holder pages.');
                return;
            }

            foreach ($holders as $holder) {
                $this->syncHolder($holder);
            }
        });

        return $this->logLines;
    }

    /**
     * Creates the missing pages of one holder and unpublishes those no longer selected.
     *
     * @param GitHubRepositoryHolderPage $holder
     * @return void
     */
    private function syncHolder(GitHubRepositoryHolderPage $holder): void
    {
        $this->log('Holder page "' . $holder->Title . '" (#' . $holder->ID . ')');

        $filter = $holder->getRepositoryFilter();
        if (!$filter->hasCriteria()) {
            $this->log('  No filter set, skipped.');
            return;
        }

        $selected = [];
        foreach ($filter->getRepositories() as $repository) {
            $selected[(int) $repository->ID] = $repository;
        }

        foreach ($selected as $repository) {
            $this->ensurePage($holder, $repository);
        }

        foreach (GitHubRepositoryPage::get()->filter('ParentID', $holder->ID) as $page) {
            if (!isset($selected[(int) $page->RepositoryID])) {
                $this->unpublish($page);
            }
        }
    }

    /**
     * Creates a page for the repository below the holder unless it already has one or must not get one.
     *
     * @param GitHubRepositoryHolderPage $holder
     * @param GitHubRepository $repository
     * @return void
     */
    private function ensurePage(GitHubRepositoryHolderPage $holder, GitHubRepository $repository): void
    {
        if ($repository->DetailPageSuppressed) {
            $this->log('  [Skipped] ' . $repository->FullName . ': its page was archived.');
            return;
        }

        $existing = $this->findPage($repository);
        if ($existing) {
            if ((int) $existing->ParentID !== (int) $holder->ID) {
                $this->log('  [Skipped] ' . $repository->FullName . ': already has a page below another page (#' . $existing->ParentID . ').');
            }
            return;
        }

        [$page, $published] = $this->createPage($holder, $repository);

        if ($holder->PublishNewPages && !$published) {
            $this->log('  The holder page is not published, so the new page stays a draft.');
        }

        $this->log('  [' . ($published ? 'Created and published' : 'Created as draft') . '] ' . $repository->FullName . ' → ' . $page->URLSegment);
    }

    /**
     * Returns the page of a repository in the draft stage, or in the live stage if it was removed from draft only.
     *
     * @param GitHubRepository $repository
     * @return GitHubRepositoryPage|null
     */
    private function findPage(GitHubRepository $repository): ?GitHubRepositoryPage
    {
        foreach ([Versioned::DRAFT, Versioned::LIVE] as $stage) {
            /** @var GitHubRepositoryPage|null $page */
            $page = Versioned::get_by_stage(GitHubRepositoryPage::class, $stage)
                ->filter('RepositoryID', $repository->ID)
                ->first();

            if ($page) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Creates the page with its default elements, localises it into all locales and publishes it if the holder asks for it.
     *
     * The page is created in the default locale. Writing it in another locale
     * localises it, and Fluent copies the content area with its elements.
     * Each locale is published right after it was written.
     *
     * @param GitHubRepositoryHolderPage $holder
     * @param GitHubRepository $repository
     * @return array{0: GitHubRepositoryPage, 1: bool} The page and whether it was published in at least one locale.
     */
    private function createPage(GitHubRepositoryHolderPage $holder, GitHubRepository $repository): array
    {
        $page = null;
        $published = false;

        foreach ($this->getLocalesOrNone() as $locale) {
            $isFirst = $page === null;

            $page = $this->inLocale($locale, function () use ($holder, $repository, $page, $isFirst, &$published): GitHubRepositoryPage {
                if ($isFirst) {
                    $localisedPage = GitHubRepositoryPage::create();
                    $localisedPage->Title = (string) ($repository->PromotionTitle ?: $repository->Name);
                    $localisedPage->URLSegment = $localisedPage->generateURLSegment((string) $repository->Name);
                    $localisedPage->ParentID = $holder->ID;
                    $localisedPage->RepositoryID = $repository->ID;
                    $localisedPage->write();
                    $localisedPage->addDefaultElements();
                } else {
                    $localisedPage = GitHubRepositoryPage::get()->byID($page->ID);
                    $localisedPage->write();
                }

                if ($holder->PublishNewPages && $this->publish($holder, $localisedPage)) {
                    $published = true;
                }

                return $localisedPage;
            });
        }

        return [$page, $published];
    }

    /**
     * Publishes the page in the current locale if its holder is published there.
     *
     * @param GitHubRepositoryHolderPage $holder
     * @param GitHubRepositoryPage $page Page loaded in the current locale.
     * @return bool Whether the page was published.
     */
    private function publish(GitHubRepositoryHolderPage $holder, GitHubRepositoryPage $page): bool
    {
        // A page below an unpublished holder would have no working URL.
        if (!GitHubRepositoryHolderPage::get()->byID($holder->ID)?->isPublished()) {
            return false;
        }

        return $page->publishRecursive();
    }

    /**
     * Unpublishes a page in every locale it is published in; the draft stays for the editors.
     *
     * @param GitHubRepositoryPage $page
     * @return void
     */
    private function unpublish(GitHubRepositoryPage $page): void
    {
        $unpublished = false;

        foreach ($this->getLocalesOrNone() as $locale) {
            $unpublished = $this->inLocale($locale, static function () use ($page): bool {
                $localisedPage = GitHubRepositoryPage::get()->byID($page->ID);

                if (!$localisedPage?->isPublished()) {
                    return false;
                }

                return $localisedPage->doUnpublish();
            }) || $unpublished;
        }

        if ($unpublished) {
            $this->log('  [Unpublished] ' . $page->Title . ': the repository is no longer selected.');
        }
    }

    /**
     * Returns the codes of all Fluent locales, or an empty list without Fluent.
     *
     * @return array<int, string>
     */
    private function getLocales(): array
    {
        if (!$this->isFluentActive()) {
            return [];
        }

        $locales = Locale::getLocales()->column('Locale');
        $default = $this->getDefaultLocale();

        // The default locale comes first: pages are created there and the other locales copy from it.
        return in_array($default, $locales, true)
            ? array_values(array_unique(array_merge([$default], $locales)))
            : $locales;
    }

    /**
     * Returns all locales, or a single null entry without Fluent, for loops that must run at least once.
     *
     * @return array<int, string|null>
     */
    private function getLocalesOrNone(): array
    {
        return $this->getLocales() ?: [null];
    }

    /**
     * Returns the code of the default Fluent locale, or null without Fluent.
     *
     * @return string|null
     */
    private function getDefaultLocale(): ?string
    {
        if (!$this->isFluentActive()) {
            return null;
        }

        return Locale::getDefault()?->Locale;
    }

    /**
     * Whether Fluent is installed, localises pages and has locales.
     *
     * @return bool
     */
    private function isFluentActive(): bool
    {
        return class_exists(Locale::class)
            && GitHubRepositoryPage::singleton()->hasExtension('TractorCow\Fluent\Extension\FluentSiteTreeExtension')
            && Locale::getCached()->count() > 0;
    }

    /**
     * Runs the callback with the given Fluent locale, or as is without a locale.
     *
     * @template T
     * @param string|null $locale
     * @param callable(): T $callback
     * @return T
     */
    private function inLocale(?string $locale, callable $callback): mixed
    {
        if ($locale === null) {
            return $callback();
        }

        return FluentState::singleton()->withState(static function (FluentState $state) use ($locale, $callback): mixed {
            $state->setLocale($locale);
            return $callback();
        });
    }

    /**
     * Adds a line to the log.
     *
     * @param string $message
     * @return void
     */
    private function log(string $message): void
    {
        $this->logLines[] = $message;
    }
}
