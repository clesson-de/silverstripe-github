<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Pages;

use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Forms\GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage;
use Clesson\Silverstripe\GitHub\Models\GitHubAccount;
use Clesson\Silverstripe\GitHub\Services\RepositoryFilter;
use Page;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\ListboxField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\ManyManyList;

/**
 * Page below which the GitHub sync creates a page for each selected repository.
 *
 * Editors choose the repositories with the same filters as the repository list
 * element. The repository pages are hidden in the CMS site tree and managed in
 * the Repositories tab of this page; on the website they are ordinary child
 * pages and therefore appear in menus, the sitemap and the search.
 *
 * @property string $FilterName
 * @property string $FilterLanguages
 * @property bool $PublishNewPages
 * @method ManyManyList|GitHubAccount[] FilterAccounts()
 * @property-read DataList $RepositoryPages
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Pages
 */
class GitHubRepositoryHolderPage extends Page
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'GitHub_RepositoryHolderPage';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'GitHub repository holder page';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'GitHub repository holder pages';

    /**
     * @inheritdoc
     */
    private static string $class_description = 'Lists GitHub repositories, each on a page of its own that the GitHub sync creates.';

    /**
     * @inheritdoc
     */
    private static string $icon_class = 'font-icon-p-list';

    /**
     * @inheritdoc
     */
    private static array $allowed_children = [
        GitHubRepositoryPage::class,
    ];

    /**
     * Repository pages are managed in the Repositories tab instead of the site tree.
     *
     * @var array<int, string>
     */
    private static array $hide_from_cms_tree = [
        GitHubRepositoryPage::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $db = [
        'FilterName'      => 'Varchar(100)',
        'FilterLanguages' => 'Text',
        'PublishNewPages' => 'Boolean',
    ];

    /**
     * @inheritdoc
     */
    private static array $many_many = [
        'FilterAccounts' => GitHubAccount::class,
    ];

    /**
     * @inheritdoc
     */
    private static array $defaults = [
        'PublishNewPages' => false,
    ];

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['FilterName'] = _t(__CLASS__ . '.FILTER_NAME', 'Filter by name');
        $labels['FilterLanguages'] = _t(__CLASS__ . '.FILTER_LANGUAGES', 'Filter by language');
        $labels['FilterAccounts'] = _t(__CLASS__ . '.FILTER_ACCOUNTS', 'Filter by account');
        $labels['PublishNewPages'] = _t(__CLASS__ . '.PUBLISH_NEW_PAGES', 'Publish new pages immediately');
        $labels['RepositoryPages'] = _t(__CLASS__ . '.REPOSITORY_PAGES', 'Repository pages');

        return $labels;
    }

    /**
     * Adds the Repositories tab with the filters and the list of repository pages.
     *
     * @return FieldList
     */
    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields): void {
            $fields->removeByName(['FilterName', 'FilterLanguages', 'FilterAccounts', 'PublishNewPages']);

            $fields->addFieldsToTab('Root.Repositories', $this->buildRepositoryFields());

            $fields->fieldByName('Root.Repositories')
                ->setTitle(_t(__CLASS__ . '.TAB_REPOSITORIES', 'Repositories'));
        });

        return parent::getCMSFields();
    }

    /**
     * Returns the filter that selects the repositories this page creates pages for.
     *
     * Repositories that were deleted on GitHub are never selected.
     *
     * @return RepositoryFilter
     */
    public function getRepositoryFilter(): RepositoryFilter
    {
        return RepositoryFilter::create()
            ->setAccountIDs($this->isInDB() ? $this->FilterAccounts()->column('ID') : [])
            ->setLanguages(RepositoryFilter::parseList($this->FilterLanguages))
            ->setName((string) $this->FilterName)
            ->setStatuses([RepositoryStatus::ACTIVE]);
    }

    /**
     * Returns the repository pages below this page in the current stage, e.g. for an overview on the website.
     *
     * @return DataList
     */
    public function getRepositoryPages(): DataList
    {
        return GitHubRepositoryPage::get()->filter('ParentID', $this->ID);
    }

    /**
     * Builds the fields of the Repositories tab.
     *
     * @return array<int, \SilverStripe\Forms\FormField>
     */
    private function buildRepositoryFields(): array
    {
        $fields = [];

        if (!$this->getRepositoryFilter()->hasCriteria()) {
            $fields[] = LiteralField::create(
                'NoFilterNotice',
                '<p class="alert alert-info">' . htmlspecialchars(_t(
                    __CLASS__ . '.NO_FILTER_NOTICE',
                    'Choose at least one account, language or name. Until then the GitHub sync creates no repository pages.'
                ), ENT_QUOTES | ENT_HTML5) . '</p>'
            );
        }

        /** @var ListboxField $filterAccountsField */
        $filterAccountsField = ListboxField::create(
            'FilterAccounts',
            $this->fieldLabel('FilterAccounts'),
            GitHubAccount::get()->map('ID', 'Username')->toArray()
        );

        /** @var ListboxField $filterLanguagesField */
        $filterLanguagesField = ListboxField::create(
            'FilterLanguages',
            $this->fieldLabel('FilterLanguages'),
            RepositoryFilter::availableLanguages()
        );

        /** @var TextField $filterNameField */
        $filterNameField = TextField::create('FilterName', $this->fieldLabel('FilterName'));
        $filterNameField->setDescription(_t(
            __CLASS__ . '.FILTER_NAME_DESC',
            'Only repositories whose name contains this text.'
        ));

        /** @var CheckboxField $publishNewPagesField */
        $publishNewPagesField = CheckboxField::create('PublishNewPages', $this->fieldLabel('PublishNewPages'));
        $publishNewPagesField->setDescription(_t(
            __CLASS__ . '.PUBLISH_NEW_PAGES_DESC',
            'Otherwise the sync creates new pages as drafts, so you can complete them before publishing.'
        ));

        array_push($fields, $filterAccountsField, $filterLanguagesField, $filterNameField, $publishNewPagesField);

        if ($this->isInDB()) {
            $fields[] = GridField::create(
                'RepositoryPages',
                $this->fieldLabel('RepositoryPages'),
                $this->getRepositoryPages(),
                GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage::create()
            );
        }

        return $fields;
    }
}
