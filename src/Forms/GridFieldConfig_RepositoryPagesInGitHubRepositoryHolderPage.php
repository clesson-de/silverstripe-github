<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Forms;

use Clesson\Silverstripe\GitHub\Forms\GridField\GridFieldAction_EditPage;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldPageCount;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * GridField configuration for the repository pages in the Repositories tab of a holder page.
 *
 * Pages are created by the GitHub sync, so there is no add button; the edit
 * button opens the regular page editor.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Forms
 */
class GridFieldConfig_RepositoryPagesInGitHubRepositoryHolderPage extends GridFieldConfig
{
    /**
     * @param int|null $itemsPerPage
     */
    public function __construct($itemsPerPage = null)
    {
        parent::__construct();

        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($dataColumns = GridFieldDataColumns::create());
        $this->addComponent(GridFieldAction_EditPage::create());
        $this->addComponent(GridFieldPageCount::create('toolbar-header-right'));
        $this->addComponent(GridFieldPaginator::create($itemsPerPage));

        $dataColumns->setDisplayFields([
            'Title' => [
                'title' => _t(SiteTree::class . '.PAGETITLE', 'Page name'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('Varchar', $record->Title);
                },
            ],
            'Repository' => [
                'title' => _t(GitHubRepositoryPage::class . '.REPOSITORY', 'Repository'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('Varchar', $record->Repository()->FullName);
                },
            ],
            'PublishState' => [
                'title' => _t(__CLASS__ . '.PUBLISH_STATE', 'State'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('Varchar', self::publishStateLabel($record));
                },
            ],
            'LastSyncedAt' => [
                'title' => _t(GitHubRepository::class . '.LAST_SYNCED_AT', 'Last synced'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('DBDatetime', $record->Repository()->LastSyncedAt);
                },
            ],
            'Created' => [
                'title' => _t('Clesson\Silverstripe\GitHub\Common.CREATED', 'Created'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('DBDatetime', $record->Created);
                },
            ],
            'LastEdited' => [
                'title' => _t('Clesson\Silverstripe\GitHub\Common.LAST_EDITED', 'Last edited'),
                'callback' => static function ($record): DBField {
                    return DBField::create_field('DBDatetime', $record->LastEdited);
                },
            ],
        ]);

        $this->extend('updateConfig');
    }

    /**
     * Returns whether a page is a draft, published or published with unpublished changes.
     *
     * @param SiteTree $page
     * @return string
     */
    public static function publishStateLabel(SiteTree $page): string
    {
        if (!$page->isPublished()) {
            return _t(__CLASS__ . '.STATE_DRAFT', 'Draft');
        }

        if ($page->isModifiedOnDraft()) {
            return _t(__CLASS__ . '.STATE_MODIFIED', 'Modified');
        }

        return _t(__CLASS__ . '.STATE_PUBLISHED', 'Published');
    }
}
