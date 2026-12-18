# Silverstripe GitHub Module

Promotes GitHub repositories on your website. Repository metadata (name, description, language, translations, stars, forks, latest tag, etc.) is automatically synchronized from the GitHub API — so editors can focus on customizing the presentation with promotion titles, descriptions, and images without manual data entry.

## Features

- **Automatic metadata sync** — a BuildTask (`GitHubSyncTask`) keeps repository information up to date automatically.
- **Promotion fields** — editors can enhance each repository with a custom title, rich-text description, and image for frontend display.
- **Repository pages** — a holder page selects repositories with filters; each one gets a page of its own that editors can extend with content blocks.
- **Elemental content element** — the `GitHubRepositoryListElement` renders a filtered, sorted, and limited list of repositories on any page.
- **README and Composer data** — the sync stores each repository's README as HTML and reads package name, license and requirements from its `composer.json`.
- **Translation detection** — the sync reads the `lang/` folder of each repository and stores which languages a module is translated into.
- **Visitor filters** — editors choose per element which filters appear above the tiles: search, programming language, translations and account.
- **Multi-account support** — sync and promote repositories from multiple GitHub accounts.
- **Sync log** — every sync run is logged for transparency and debugging.
- **Structured data** — optional schema.org JSON-LD for repository pages, holder pages and the repository elements (with clesson-de/silverstripe-json-ld).
- **Six languages** — the CMS interface and frontend texts are translated into English, German, French, Italian, Dutch and Spanish.

## Requirements

- PHP 8.3+
- Silverstripe Framework ^6.0
- Silverstripe Admin ^3.0
- DNADesign Elemental ^6.2 or ^7.0
- Guzzle HTTP ^7.0

Silverstripe Fluent is optional. When installed, repository promotion titles, descriptions, and images can be localized separately for each language.

clesson-de/silverstripe-json-ld is optional, see [Structured data (JSON-LD)](#structured-data-json-ld).

## Supported versions

- SilverStripe 6
- PHP 8.3 or later

## Installation

```bash
composer require clesson-de/silverstripe-github
composer vendor-expose
```

Then run:

```
/dev/build?flush=all
```

## Configuration

The module uses a `SingleRecordAdmin` accessible via **GitHub** in the CMS menu. All configuration is done through the CMS interface.

### GitHub API Token

The sync service requires a personal access token to authenticate with the GitHub API. Configure it in the CMS under **GitHub → Administration → API Token**.

Without a token, API requests are limited to 60 per hour. With a token, the limit increases to 5,000 per hour.

## Usage

### Sync Task

Run the sync manually via CLI:

```bash
vendor/bin/sake tasks:Clesson-Silverstripe-GitHub-Tasks-GitHubSyncTask
```

Or trigger it from the CMS at `/dev/tasks/Clesson-Silverstripe-GitHub-Tasks-GitHubSyncTask`.

The task syncs all repositories for every active account and updates their metadata. Repositories that no longer exist on GitHub are marked with status `deleted`. Editors don't need to enter metadata manually — they can focus on adding promotional content.

> **Note:** Only **public** repositories are synced. Private repositories are automatically skipped during synchronization.

### Translations

For every repository the sync lists the files in its `lang/` folder at the latest tag (or the default branch if there is no tag yet) and stores the locales in `GitHubRepository.Translations`, e.g. `de,en,es,fr,it,nl`. Only files named like a locale with the extension `.yml` count (`de.yml`, `pt_BR.yml`, `sr@latin.yml`); other files such as `_manifest_exclude` are ignored. A repository without a `lang/` folder gets an empty value; if the request fails, the stored value is kept. This costs one additional API request per repository.

In templates, `$TranslationList` provides `Locale`, `Code` (e.g. `DE`, `PT-BR`) and `Name` (the language name in the current locale), and `$TranslationNames` returns all names as one string.

### README and Composer data

The sync reads both files at the latest tag (or the default branch if there is no tag yet). Repositories without the file get empty values; if a request fails, the stored values are kept. This costs two additional API requests per repository.

- **README** — fetched from the GitHub API already rendered as HTML and stored in `GitHubRepository.ReadmeHTML`. Before it is stored, the first `<h1>` (it repeats the repository name), the heading permalink icons and, as a precaution, scripts and event handlers are removed. Relative links are turned into links to the file on GitHub and relative images into `raw.githubusercontent.com` URLs, both at the same tag. In-page links such as `#installation` keep working. The field is stored without shortcode processing, so code samples in the README are shown as they are. Editors see a preview in the **README** tab of a repository.
- **Composer data** — `PackageName`, `License` (several licenses separated by commas) and `ComposerRequire` (the `require` section as JSON).

In templates, `$InstallCommand` returns e.g. `composer require vendor/module`, and `$RequirementList` provides `Package` and `Constraint`. The README is written in English, so wrap it in an element with `lang="en"` on pages in other languages:

```ss
<div class="github-readme" lang="en">$ReadmeHTML</div>
```

## CMS Structure

The **GitHub** admin section contains three tabs:

| Tab | Description |
|---|---|
| **Repositories** | Overview of all synced repositories. Editors can open each repository to add promotion content. |
| **Synchronization** | Manage GitHub accounts and view sync logs. |
| **Administration** | Module settings. |

## Elemental Content Element

The `GitHubRepositoryListElement` can be added to any page with an Elemental area. It provides:

- **Filter by account** — select one or more GitHub accounts.
- **Filter by language** — select one or more programming languages.
- **Filter by name** — partial match on repository name.
- **Sort field and direction** — choose how repositories are ordered.
- **Limit** — maximum number of repositories to display.
- **Filters for visitors** — search, programming language, available languages (translations) and account, each enabled separately.

If no filters are configured, the element renders nothing. Repositories that were deleted on GitHub (status `deleted`) are never listed.

### Filters for visitors

The filters the editor enables appear above the tiles and filter them in the browser without a page reload. A selection filter only appears if the listed repositories contain at least two different values; the search only appears with at least two repositories. The filters work on the repositories the element lists, i.e. after the limit. Without JavaScript the filter bar stays hidden and all tiles are shown.

The filter bar is the include `Clesson\Silverstripe\GitHub\Includes\GitHubRepositoryFilter`, which also loads `client/dist/js/repository-filter.js`. If your theme overrides `GitHubRepositoryListElement.ss`, add three things:

```ss
<div data-github-repository-list>
    <% include Clesson\Silverstripe\GitHub\Includes\GitHubRepositoryFilter %>
    <% loop $FilteredRepositories %>
        <div $FilterAttributes> … </div>
    <% end_loop %>
</div>
```

- `data-github-repository-list` on an element that contains both the filter and the tiles,
- the include where the filter bar should appear,
- `$FilterAttributes` on the outer element of each tile.

The module ships no CSS for the filter bar; style the classes `github-repository-filter`, `__field`, `__label`, `__input`, `__select` and `__empty` in your theme. Run `composer vendor-expose` after installing or updating so the script is published.

## Repository pages

Each repository can be presented on a page of its own. Create a **GitHub repository holder page** in the site tree and choose in its **Repositories** tab which repositories get a page: by account, programming language and/or name, as in the list element. Without any of these the holder selects nothing. Repositories that were deleted on GitHub are never selected.

- **GitHubRepositoryHolderPage** — holds the filters and the option **Publish new pages immediately** (off by default: new pages are drafts). Its repository pages are hidden in the CMS site tree and listed in the Repositories tab instead; the edit button opens the regular page editor.
- **GitHubRepositoryPage** — linked to one repository (`$Repository` in templates). The synced data stays on the repository, the page only holds what editors add, so syncing never overwrites their content. Editors cannot create these pages; the sync does (see below). If the site's `Page` class has no content blocks, the module adds `ElementalPageExtension` to repository pages. If the meta description is empty, the repository description is used.

On the website repository pages are ordinary child pages, so menus that follow the page tree (`$Children`), the sitemap and the search include them. Neither page type ships a layout template; they use the site's `Page` layout. For an overview on the holder page, add a repository list element to it.

`GitHubRepository::Link()` returns the URL of the repository page, or the GitHub URL if there is no page in the current stage; on the live site that means drafts are not linked. Use `$IsExternalLink` to open GitHub in a new tab:

```ss
<a href="$Link"<% if $IsExternalLink %> target="_blank" rel="noopener noreferrer"<% end_if %>>$Name</a>
```

The templates of both elements already do this; update theme overrides that still link to `$HtmlUrl`.

### Page sync

At the end of every sync run (`GitHubSyncTask`), `GitHubRepositoryPageSyncService` goes through all holder pages, ordered as in the site tree:

- **New pages** — every selected repository without a page gets one below the holder, titled with the promotion title (or the name), with the URL segment taken from the name and the default elements. It stays a draft unless the holder has **Publish new pages immediately** checked and is published itself.
- **Existing pages** are never rewritten: titles, content blocks and other changes by editors stay. A repository has at most one page; if it matches several holders, the first one keeps it.
- **Unpublishing** — pages whose repository is no longer selected (filters changed, repository deleted on GitHub) are unpublished, not deleted. If the repository is selected again, the draft is there, and editors decide whether to publish it.
- **Archived pages** — archiving a repository page checks **Do not create a repository page** on the repository, so the sync does not create it again. Clear the checkbox in **GitHub → Repositories** to get a new page with the next run. Archiving a holder page archives its repository pages too, so their repositories are then also excluded.
- **Fluent** — new pages are created in the default locale and then localised into every locale; each locale gets its own copy of the content area with the default elements. Publishing and unpublishing happen in every locale.

The sync works in the draft stage, because Elemental creates content areas only there. Each run writes what it did to the sync log.

### Elements for repository pages

Two content elements show the repository of the page they are placed on. They are offered only on repository pages (`RepositoryElementsExtension` removes them from the element types of other pages) and render nothing elsewhere.

- **GitHubRepositoryHeaderElement** — description, latest version, license, programming language, translations, stars, forks, the `composer require` command, the requirements and a link to GitHub.
- **GitHubRepositoryReadmeElement** — the README in an element with `lang="en"`. On pages in other languages it says that the documentation is only available in English.

`GitHubRepositoryPage::addDefaultElements()` puts the elements listed in the `default_elements` config on a page that has none yet; the sync calls it once for each new page, so editors can rearrange or remove the elements afterwards. Change the list in your project config:

```yaml
Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage:
  default_elements:
    - Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement
    - Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryReadmeElement
```

Config arrays are merged, so to drop a default element, replace the list in a `_config.php` with `Config::modify()->set(...)`.

## Structured data (JSON-LD)

If [clesson-de/silverstripe-json-ld](https://github.com/clesson-de/silverstripe-json-ld) is installed, the pages and elements add schema.org nodes to its JSON-LD block. Without that module nothing changes; the extensions are only registered if it is present.

| Page / element | Node |
|---|---|
| `GitHubRepositoryPage` | `SoftwareSourceCode` of its repository, `@id` = page URL + `#repository`, `url` = page URL |
| `GitHubRepositorySingleElement` | `SoftwareSourceCode` of the shown repository, `@id` = URL of its repository page (or GitHub URL) + `#repository`, so on the repository page it merges with the page node |
| `GitHubRepositoryListElement` | `ItemList` of the shown repositories (`ListItem` with position, name and the repository page URL, or the GitHub URL without a page) |
| `GitHubRepositoryHolderPage` | `ItemList` of its repository pages the visitor can view (name = page title) |
| Header and README elements | Nothing; the repository page already describes the repository |

`SoftwareSourceCode` contains `name` (promotion title, otherwise name), `description` (promotion description as plain text, otherwise the GitHub description), `codeRepository`, `programmingLanguage`, `license`, `version` (latest tag), `dateCreated` and `dateModified`. Empty values are left out. The lists contain only what the element or page shows, so deleted repositories and unpublished pages are never included. To leave out a node, remove the extension in your project config or exclude the page type in the JSON-LD module.

## Module Structure

```
silverstripe-github/
├── _config/
│   ├── config.yml
│   └── extensions.yml
├── _config.php
├── client/dist/js/      # repository-filter.js (visitor filters)
├── composer.json
├── lang/
│   └── en.yml, de.yml, fr.yml, it.yml, nl.yml, es.yml
├── src/
│   ├── Admins/          # GitHubAdmin (SingleRecordAdmin)
│   ├── Constants/       # RepositoryStatus, RepositorySortField, RepositoryFilterOption, SortDirection
│   ├── Elements/        # List, single, header and README elements
│   ├── Extensions/      # RepositoryElementsExtension, optional JSON-LD extensions
│   ├── Forms/           # GridFieldConfig classes
│   ├── Helpers/         # ReadmeHtmlCleaner, JsonLdHelper
│   ├── Models/          # GitHubConfig, GitHubAccount, GitHubRepository, GitHubSyncLog
│   ├── Pages/           # GitHubRepositoryHolderPage, GitHubRepositoryPage
│   ├── Services/        # GitHubSyncService, GitHubRepositoryPageSyncService, RepositoryFilter
│   ├── Tasks/           # GitHubSyncTask
│   └── Traits/          # RepositoryPageElementTrait
├── templates/
│   └── Clesson/
├── LICENSE
└── README.md
```

## Tests

Standalone in the module directory (in-memory SQLite):

```bash
composer install
vendor/bin/phpunit
```

`require-dev` installs `tests/stubs/project` as a small module that provides `Page` and `PageController` with content blocks, like a typical project. The Fluent tests are skipped unless Fluent is installed.

Or from the consuming Silverstripe application's root:

```bash
vendor/bin/phpunit --bootstrap vendor/silverstripe/framework/tests/bootstrap.php vendor/clesson-de/silverstripe-github/tests
```

## License

BSD 3-Clause. See [LICENSE](LICENSE) for details.
