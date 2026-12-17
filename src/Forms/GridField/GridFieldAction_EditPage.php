<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Forms\GridField;

use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridField_ColumnProvider;
use SilverStripe\ORM\DataObject;

/**
 * GridField component that opens a page in the regular page editor of the CMS.
 *
 * Pages need the page editor for content blocks, publishing and versions,
 * which the GridField detail form does not provide.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Forms
 */
class GridFieldAction_EditPage implements GridField_ColumnProvider
{
    use Injectable;

    /** Name of the column this component renders. */
    private const COLUMN = 'EditPage';

    /**
     * Adds the column to the GridField.
     *
     * @param GridField $gridField
     * @param array $columns
     * @return void
     */
    public function augmentColumns($gridField, &$columns): void
    {
        if (!in_array(self::COLUMN, $columns, true)) {
            $columns[] = self::COLUMN;
        }
    }

    /**
     * Returns the column metadata; the column has no title.
     *
     * @param GridField $gridField
     * @param string $columnName
     * @return array
     */
    public function getColumnMetadata($gridField, $columnName): array
    {
        return $columnName === self::COLUMN ? ['title' => ''] : [];
    }

    /**
     * Returns the columns handled by this component.
     *
     * @param GridField $gridField
     * @return array
     */
    public function getColumnsHandled($gridField): array
    {
        return [self::COLUMN];
    }

    /**
     * Returns column HTML attributes.
     *
     * @param GridField $gridField
     * @param DataObject $record
     * @param string $columnName
     * @return array
     */
    public function getColumnAttributes($gridField, $record, $columnName): array
    {
        return ['class' => 'grid-field__col-compact'];
    }

    /**
     * Renders a link to the page editor if the current user may edit the page.
     *
     * @param GridField $gridField
     * @param DataObject $record
     * @param string $columnName
     * @return string
     */
    public function getColumnContent($gridField, $record, $columnName): string
    {
        if (!$record instanceof SiteTree || !$record->canEdit()) {
            return '';
        }

        $title = htmlspecialchars(_t(__CLASS__ . '.EDIT', 'Edit page'), ENT_QUOTES | ENT_HTML5);

        return sprintf(
            '<a class="grid-field__icon-action font-icon-edit btn btn--icon-md btn--no-text" href="%s" title="%s" aria-label="%s"></a>',
            htmlspecialchars((string) $record->getCMSEditLink(), ENT_QUOTES | ENT_HTML5),
            $title,
            $title
        );
    }
}
