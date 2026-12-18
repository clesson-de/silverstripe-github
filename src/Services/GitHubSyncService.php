<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Services;

use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Helpers\ReadmeHtmlCleaner;
use Clesson\Silverstripe\GitHub\Models\GitHubAccount;
use Clesson\Silverstripe\GitHub\Models\GitHubConfig;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Models\GitHubSyncLog;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Service for syncing GitHub repositories from the GitHub API.
 *
 * Iterates over all active accounts, fetches their public repositories,
 * and creates or updates GitHubRepository records accordingly.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Services
 */
class GitHubSyncService
{
    use Injectable;

    /** Base URL of the GitHub REST API. */
    private const API_BASE_URL = 'https://api.github.com';

    /** Repositories requested per page, the maximum GitHub allows. */
    private const PER_PAGE = 100;

    /** Media type that makes the API return the README rendered as HTML. */
    private const MEDIA_TYPE_HTML = 'application/vnd.github.html+json';

    /** Media type that makes the API return the raw content of a file. */
    private const MEDIA_TYPE_RAW = 'application/vnd.github.raw+json';

    /** File that describes a Composer package. */
    private const COMPOSER_FILE = 'composer.json';

    /** Separator between several licenses of one package. */
    private const LICENSE_SEPARATOR = ', ';

    /** Directory in a module repository that holds the translation files. */
    private const LANG_DIRECTORY = 'lang';

    /** Matches translation file names such as de.yml, pt_BR.yml or sr@latin.yml and captures the locale. */
    private const TRANSLATION_FILE_PATTERN = '/^([a-z]{2,3}(?:_[A-Za-z]{2,4})?(?:@[a-z]+)?)\.yml$/';

    /** HTTP status code GitHub returns when a path does not exist. */
    private const HTTP_NOT_FOUND = 404;

    /** HTTP status code of a successful request. */
    private const HTTP_OK = 200;

    /**
     * Log lines collected during a single sync run.
     *
     * @var array<int, string>
     */
    private array $logLines = [];

    /**
     * Runs the sync for all active accounts.
     *
     * @param OutputInterface|null $output Optional CLI output.
     * @return bool True on success, false if any account failed.
     */
    public function run(?OutputInterface $output = null): bool
    {
        $this->logLines = [];

        $config = GitHubConfig::currentRecord();

        if (!$config->ApiToken) {
            $this->log('WARNING: No API token configured. API requests will be rate-limited to 60/hour. Set the token in Administration > API Token.', $output);
        }

        $accounts = GitHubAccount::get()->filter('Active', true);

        if ($accounts->count() === 0) {
            $this->log('No active accounts found.', $output);
            $this->writeLog();
            return true;
        }

        $success = true;

        foreach ($accounts as $account) {
            try {
                $this->syncAccount($account, $output);
            } catch (\Throwable $e) {
                $this->log('Error syncing account "' . $account->Username . '": ' . $e->getMessage(), $output);
                $success = false;
            }
        }

        $success = $this->syncPages($output) && $success;

        $this->writeLog();

        return $success;
    }

    /**
     * Syncs all repositories for a single account.
     *
     * @param GitHubAccount $account
     * @param OutputInterface|null $output
     * @return void
     */
    private function syncAccount(GitHubAccount $account, ?OutputInterface $output): void
    {
        $this->log('Syncing account: ' . $account->Username, $output);

        $repos = $this->fetchRepositories($account->Username);
        $this->log('  Found ' . count($repos) . ' repositories from API.', $output);

        if (count($repos) === 0) {
            $this->log('  Skipping deletion check — API returned no repositories.', $output);
            return;
        }

        $foundFullNames = [];

        foreach ($repos as $repoData) {

            $fullName = (string) ($repoData['full_name'] ?? '');
            $foundFullNames[] = $fullName;
            $action = $this->upsertRepository($account, $repoData);
            $this->log('  [' . $action . '] ' . $fullName, $output);
        }

        $this->markDeletedRepositories($account, $foundFullNames, $output);
    }

    /**
     * Creates and unpublishes the repository pages below the holder pages, see GitHubRepositoryPageSyncService.
     *
     * @param OutputInterface|null $output
     * @return bool False if the page sync failed.
     */
    private function syncPages(?OutputInterface $output): bool
    {
        $this->log('Syncing repository pages', $output);

        try {
            foreach (GitHubRepositoryPageSyncService::create()->run() as $line) {
                $this->log('  ' . $line, $output);
            }
        } catch (\Throwable $e) {
            $this->log('Error syncing repository pages: ' . $e->getMessage(), $output);
            Injector::inst()->get(LoggerInterface::class)->error(
                'GitHub repository page sync failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
            return false;
        }

        return true;
    }

    /**
     * Fetches all repositories for a GitHub username (paginated).
     *
     * @param string $username
     * @return array<int, array<string, mixed>>
     */
    private function fetchRepositories(string $username): array
    {
        $client = $this->getClient();

        $allRepos = [];
        $page = 1;

        do {
            try {
                $response = $client->get('/users/' . urlencode($username) . '/repos', [
                    'query' => [
                        'per_page' => self::PER_PAGE,
                        'page'     => $page,
                        'type'     => 'public',
                    ],
                ]);
            } catch (GuzzleException $e) {
                Injector::inst()->get(LoggerInterface::class)->error(
                    'GitHub API request failed: ' . $e->getMessage()
                );
                break;
            }

            $body = (string) $response->getBody();
            $repos = json_decode($body, true);

            if (!is_array($repos) || count($repos) === 0) {
                break;
            }

            $allRepos = array_merge($allRepos, $repos);
            $page++;
        } while (count($repos) === self::PER_PAGE);

        return $allRepos;
    }

    /**
     * Creates or updates a GitHubRepository record from API data.
     *
     * @param GitHubAccount $account
     * @param array<string, mixed> $data
     * @return string The action performed: 'Added', 'Updated', or 'Reactivated'.
     */
    private function upsertRepository(GitHubAccount $account, array $data): string
    {
        $fullName = (string) ($data['full_name'] ?? '');

        /** @var GitHubRepository|null $repo */
        $repo = GitHubRepository::get()->filter('FullName', $fullName)->first();

        $action = 'Updated';

        if (!$repo) {
            $repo = GitHubRepository::create();
            $repo->AccountID = $account->ID;
            $action = 'Added';
        } elseif ($repo->Status === RepositoryStatus::DELETED) {
            $action = 'Reactivated';
        }

        $repo->Name            = (string) ($data['name'] ?? '');
        $repo->FullName        = $fullName;
        $repo->Description     = (string) ($data['description'] ?? '');
        $repo->HtmlUrl         = (string) ($data['html_url'] ?? '');
        $repo->Language        = (string) ($data['language'] ?? '');
        $repo->DefaultBranch   = (string) ($data['default_branch'] ?? '');
        $repo->IsFork          = (bool) ($data['fork'] ?? false);
        $repo->StargazersCount = (int) ($data['stargazers_count'] ?? 0);
        $repo->ForksCount      = (int) ($data['forks_count'] ?? 0);
        $repo->OpenIssuesCount = (int) ($data['open_issues_count'] ?? 0);
        $repo->Status          = RepositoryStatus::ACTIVE;
        $repo->LastSyncedAt    = DBDatetime::now()->Rfc2822();
        $repo->LatestTag       = $this->fetchLatestTag((string) ($data['full_name'] ?? ''));

        // Read files at the latest tag so the released state is shown, or at the default branch if there is no tag yet.
        $ref = $repo->LatestTag ?: (string) ($data['default_branch'] ?? '');

        $translations = $this->fetchTranslations($fullName, $ref);
        if ($translations !== null) {
            $repo->Translations = implode(GitHubRepository::TRANSLATIONS_SEPARATOR, $translations);
        }

        $this->syncReadme($repo, $ref);
        $this->syncComposerData($repo, $ref);

        $repo->DownloadsCount = $this->fetchDownloadsCount((string) ($data['full_name'] ?? ''));

        if (!empty($data['created_at'])) {
            $repo->GitHubCreatedAt = date('Y-m-d H:i:s', strtotime($data['created_at']));
        }

        if (!empty($data['updated_at'])) {
            $repo->GitHubUpdatedAt = date('Y-m-d H:i:s', strtotime($data['updated_at']));
        }

        $repo->write();

        return $action;
    }

    /**
     * Marks repositories that were not found in the API response as deleted (soft delete).
     *
     * @param GitHubAccount $account
     * @param array<int, string> $foundFullNames
     * @param OutputInterface|null $output
     * @return void
     */
    private function markDeletedRepositories(GitHubAccount $account, array $foundFullNames, ?OutputInterface $output): void
    {
        $existing = GitHubRepository::get()->filter([
            'AccountID' => $account->ID,
            'Status'    => RepositoryStatus::ACTIVE,
        ]);

        foreach ($existing as $repo) {
            if (!in_array($repo->FullName, $foundFullNames, true)) {
                $repo->Status = RepositoryStatus::DELETED;
                $repo->LastSyncedAt = DBDatetime::now()->Rfc2822();
                $repo->write();
                $this->log('  [Deleted] ' . $repo->FullName, $output);
            }
        }
    }

    /**
     * Appends a line to the log buffer and optionally writes to CLI output.
     *
     * @param string $message
     * @param OutputInterface|null $output
     * @return void
     */
    private function log(string $message, ?OutputInterface $output): void
    {
        $this->logLines[] = $message;

        if ($output) {
            $output->writeln($message);
        }
    }

    /**
     * Returns a configured Guzzle HTTP client for the GitHub API.
     *
     * Uses the API token stored in GitHubConfig for authentication.
     * Without a token the API is limited to 60 requests per hour.
     *
     * @return Client
     */
    private function getClient(): Client
    {
        $headers = [
            'Accept'     => 'application/vnd.github.v3+json',
            'User-Agent' => 'SilverStripe-GitHub-Sync/1.0',
        ];

        $token = GitHubConfig::currentRecord()->ApiToken;

        if ($token) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return new Client([
            'base_uri' => self::API_BASE_URL,
            'headers'  => $headers,
        ]);
    }

    /**
     * Fetches the latest tag name for a repository.
     *
     * @param string $fullName The full repository name (e.g. "owner/repo").
     * @return string The tag name or empty string if no tags exist.
     */
    private function fetchLatestTag(string $fullName): string
    {
        if ($fullName === '') {
            return '';
        }

        $client = $this->getClient();

        try {
            $response = $client->get('/repos/' . $fullName . '/tags', [
                'query' => ['per_page' => 1],
            ]);

            $body = (string) $response->getBody();
            $tags = json_decode($body, true);

            if (is_array($tags) && !empty($tags[0]['name'])) {
                return (string) $tags[0]['name'];
            }
        } catch (GuzzleException $e) {
            // Silently ignore — tag fetching is non-critical
        }

        return '';
    }

    /**
     * Fetches the locales a module ships translations for.
     *
     * Lists the files in the repository's lang/ directory at the given ref
     * (the latest tag, so the released state is shown, or the default branch
     * if there is no tag yet) and derives the locales from the file names.
     *
     * @param string $fullName The full repository name (e.g. "owner/repo").
     * @param string $ref Tag or branch to read the directory from.
     * @return array<int, string>|null Sorted locales, an empty array if the
     *     repository has no lang/ directory, or null if the request failed and
     *     the stored value should be kept.
     */
    private function fetchTranslations(string $fullName, string $ref): ?array
    {
        if ($fullName === '' || $ref === '') {
            return null;
        }

        try {
            $response = $this->getClient()->get('/repos/' . $fullName . '/contents/' . self::LANG_DIRECTORY, [
                'query'       => ['ref' => $ref],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            Injector::inst()->get(LoggerInterface::class)->warning(
                'GitHub translations request failed for ' . $fullName . ': ' . $e->getMessage()
            );
            return null;
        }

        if ($response->getStatusCode() === self::HTTP_NOT_FOUND) {
            return [];
        }

        if ($response->getStatusCode() !== self::HTTP_OK) {
            return null;
        }

        $entries = json_decode((string) $response->getBody(), true);

        return is_array($entries) ? self::extractLocales($entries) : null;
    }

    /**
     * Derives the sorted locales from the entries of a GitHub contents listing.
     *
     * Only files named like a locale with the extension .yml count; other
     * files (e.g. _manifest_exclude) and directories are ignored.
     *
     * @param array<int, array<string, mixed>> $entries Entries as returned by the contents API.
     * @return array<int, string>
     */
    public static function extractLocales(array $entries): array
    {
        $locales = [];

        foreach ($entries as $entry) {
            if (($entry['type'] ?? '') !== 'file') {
                continue;
            }

            if (preg_match(self::TRANSLATION_FILE_PATTERN, (string) ($entry['name'] ?? ''), $matches)) {
                $locales[] = $matches[1];
            }
        }

        $locales = array_values(array_unique($locales));
        sort($locales);

        return $locales;
    }

    /**
     * Stores the README of a repository as cleaned HTML, together with its URL on GitHub.
     *
     * If the repository has no README, the fields are cleared; if the request
     * fails, the stored values are kept.
     *
     * @param GitHubRepository $repo
     * @param string $ref Tag or branch to read the README from.
     * @return void
     */
    private function syncReadme(GitHubRepository $repo, string $ref): void
    {
        $html = $this->fetchFile($repo->FullName, '/readme', $ref, self::MEDIA_TYPE_HTML);

        if ($html === null) {
            return;
        }

        if ($html === '') {
            $repo->HasReadme = false;
            $repo->ReadmeUrl = '';
            $repo->ReadmeHTML = '';
            return;
        }

        $repo->HasReadme = true;
        $repo->ReadmeUrl = $repo->HtmlUrl . '/blob/' . $ref . '/' . ReadmeHtmlCleaner::extractPath($html);
        $repo->ReadmeHTML = ReadmeHtmlCleaner::clean($html, $repo->FullName, $ref);
    }

    /**
     * Stores package name, license and requirements from the composer.json of a repository.
     *
     * If the repository has no valid composer.json, the fields are cleared; if
     * the request fails, the stored values are kept.
     *
     * @param GitHubRepository $repo
     * @param string $ref Tag or branch to read the file from.
     * @return void
     */
    private function syncComposerData(GitHubRepository $repo, string $ref): void
    {
        $json = $this->fetchFile($repo->FullName, '/contents/' . self::COMPOSER_FILE, $ref, self::MEDIA_TYPE_RAW);

        if ($json === null) {
            return;
        }

        $composer = self::parseComposerJson($json);

        $repo->PackageName = $composer['name'] ?? '';
        $repo->License = $composer['license'] ?? '';
        $repo->ComposerRequire = !empty($composer['require'])
            ? (string) json_encode($composer['require'], JSON_UNESCAPED_SLASHES)
            : '';
    }

    /**
     * Reads the package name, license and require section from the content of a composer.json.
     *
     * @param string $json Content of the file.
     * @return array{name: string, license: string, require: array<string, string>}|null
     *     The values, or null if the content is not a valid composer.json.
     */
    public static function parseComposerJson(string $json): ?array
    {
        $data = json_decode($json, true);

        if (!is_array($data)) {
            return null;
        }

        $license = $data['license'] ?? '';
        if (is_array($license)) {
            $license = implode(self::LICENSE_SEPARATOR, array_filter($license, 'is_string'));
        }

        $require = [];
        foreach ((array) ($data['require'] ?? []) as $package => $constraint) {
            if (is_string($package) && is_string($constraint)) {
                $require[$package] = $constraint;
            }
        }

        return [
            'name'    => is_string($data['name'] ?? null) ? $data['name'] : '',
            'license' => is_string($license) ? $license : '',
            'require' => $require,
        ];
    }

    /**
     * Fetches a file of a repository through the API in the given media type.
     *
     * @param string $fullName The full repository name (e.g. "owner/repo").
     * @param string $path API path below the repository, e.g. "/readme" or "/contents/composer.json".
     * @param string $ref Tag or branch to read the file from.
     * @param string $mediaType Accept header value.
     * @return string|null The content, an empty string if the file does not
     *     exist, or null if the request failed and stored values should be kept.
     */
    private function fetchFile(string $fullName, string $path, string $ref, string $mediaType): ?string
    {
        if ($fullName === '' || $ref === '') {
            return null;
        }

        try {
            $response = $this->getClient()->get('/repos/' . $fullName . $path, [
                'query'       => ['ref' => $ref],
                'headers'     => ['Accept' => $mediaType],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            Injector::inst()->get(LoggerInterface::class)->warning(
                'GitHub request ' . $path . ' failed for ' . $fullName . ': ' . $e->getMessage()
            );
            return null;
        }

        if ($response->getStatusCode() === self::HTTP_NOT_FOUND) {
            return '';
        }

        if ($response->getStatusCode() !== self::HTTP_OK) {
            return null;
        }

        return (string) $response->getBody();
    }

    /**
     * Fetches the total download count across all release assets.
     *
     * @param string $fullName The full repository name (e.g. "owner/repo").
     * @return int
     */
    private function fetchDownloadsCount(string $fullName): int
    {
        if ($fullName === '') {
            return 0;
        }

        $client = $this->getClient();
        $total = 0;
        $page = 1;

        do {
            try {
                $response = $client->get('/repos/' . $fullName . '/releases', [
                    'query' => [
                        'per_page' => self::PER_PAGE,
                        'page'     => $page,
                    ],
                ]);
            } catch (GuzzleException $e) {
                break;
            }

            $releases = json_decode((string) $response->getBody(), true);

            if (!is_array($releases) || count($releases) === 0) {
                break;
            }

            foreach ($releases as $release) {
                foreach (($release['assets'] ?? []) as $asset) {
                    $total += (int) ($asset['download_count'] ?? 0);
                }
            }

            $page++;
        } while (count($releases) === self::PER_PAGE);

        return $total;
    }

    /**
     * Writes the collected log lines to a GitHubSyncLog record.
     *
     * @return void
     */
    private function writeLog(): void
    {
        $config = GitHubConfig::currentRecord();

        $log = GitHubSyncLog::create();
        $log->Log = implode("\n", $this->logLines);
        $log->ConfigID = $config->ID;
        $log->write();
    }
}

