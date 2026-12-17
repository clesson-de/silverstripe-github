<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Pages;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use Page;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;

/**
 * Page that presents one GitHub repository on the website.
 *
 * The synced data stays on the GitHubRepository; the page only links to it and
 * holds what editors add in the CMS, such as content elements. The sync creates
 * these pages below a GitHubRepositoryHolderPage and never rewrites them.
 *
 * @property int $RepositoryID
 * @method GitHubRepository Repository()
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Pages
 */
class GitHubRepositoryPage extends Page
{
    /**
     * @inheritdoc
     */
    private static string $table_name = 'GitHub_RepositoryPage';

    /**
     * @inheritdoc
     */
    private static string $singular_name = 'GitHub repository page';

    /**
     * @inheritdoc
     */
    private static string $plural_name = 'GitHub repository pages';

    /**
     * @inheritdoc
     */
    private static string $class_description = 'Presents a GitHub repository. Created by the GitHub sync below a repository holder page.';

    /**
     * @inheritdoc
     */
    private static string $icon_class = 'font-icon-code';

    /**
     * @inheritdoc
     */
    private static bool $can_be_root = false;

    /**
     * @inheritdoc
     */
    private static array $allowed_children = [];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Repository' => GitHubRepository::class,
    ];

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Repository'] = _t(__CLASS__ . '.REPOSITORY', 'Repository');

        return $labels;
    }

    /**
     * Shows which repository the page presents, read-only.
     *
     * @return FieldList
     */
    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields): void {
            $fields->removeByName('RepositoryID');

            $repository = $this->Repository();

            /** @var ReadonlyField $repositoryField */
            $repositoryField = ReadonlyField::create(
                'RepositoryInfo',
                $this->fieldLabel('Repository'),
                $repository->exists() ? $repository->FullName : ''
            );
            $repositoryField->setDescription(_t(
                __CLASS__ . '.REPOSITORY_DESC',
                'The data of the repository is updated by the GitHub sync. Add your own content with the content blocks.'
            ));

            $fields->addFieldToTab('Root.Main', $repositoryField, 'Title');

            if (!$repository->exists()) {
                $fields->addFieldToTab('Root.Main', LiteralField::create(
                    'RepositoryMissing',
                    '<p class="alert alert-warning">' . htmlspecialchars(_t(
                        __CLASS__ . '.REPOSITORY_MISSING',
                        'This page is not linked to a repository.'
                    ), ENT_QUOTES | ENT_HTML5) . '</p>'
                ), 'RepositoryInfo');
            }
        });

        return parent::getCMSFields();
    }

    /**
     * Uses the repository description as meta description if editors left it empty.
     *
     * @return array
     */
    public function MetaComponents(): array
    {
        $tags = parent::MetaComponents();

        $description = (string) $this->Repository()->Description;

        if (!isset($tags['description']) && $description !== '') {
            $tags['description'] = [
                'attributes' => [
                    'name'    => 'description',
                    'content' => $description,
                ],
            ];
        }

        return $tags;
    }

    /**
     * Pages are created by the GitHub sync, not by editors.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return false;
    }
}
