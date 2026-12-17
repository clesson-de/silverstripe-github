<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Pages;

use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement;
use Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryReadmeElement;
use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use DNADesign\Elemental\Models\BaseElement;
use Page;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Versioned\Versioned;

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
     * Content elements, in this order, that addDefaultElements() puts on a new page.
     *
     * @var array<int, string>
     */
    private static array $default_elements = [
        GitHubRepositoryHeaderElement::class,
        GitHubRepositoryReadmeElement::class,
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
        $fields = parent::getCMSFields();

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

        return $fields;
    }

    /**
     * Adds the configured default elements to the page's content area.
     *
     * The GitHub sync calls this once when it creates the page; afterwards the
     * elements belong to the editors. Does nothing if the page has no content
     * area or already contains elements. Works in the draft stage, because
     * Elemental creates content areas only there; the elements are published
     * together with the page.
     *
     * @return int Number of elements added.
     */
    public function addDefaultElements(): int
    {
        if (!$this->hasMethod('ElementalArea')) {
            return 0;
        }

        return Versioned::withVersionedMode(function (): int {
            Versioned::set_stage(Versioned::DRAFT);

            if (!$this->ElementalAreaID) {
                // Writing in the draft stage makes Elemental create the content area.
                $this->write();
            }

            $area = $this->ElementalArea();
            if (!$area->exists() || $area->Elements()->exists()) {
                return 0;
            }

            $added = 0;
            foreach ((array) $this->config()->get('default_elements') as $elementClass) {
                if (!is_a($elementClass, BaseElement::class, true)) {
                    continue;
                }

                /** @var BaseElement $element */
                $element = $elementClass::create();
                $element->ParentID = $area->ID;
                $element->Sort = ++$added;
                $element->write();
            }

            return $added;
        });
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
     * Remembers that an editor removed the page, so the GitHub sync does not create it again.
     *
     * @return void
     */
    public function onAfterArchive(): void
    {
        $repository = $this->Repository();

        if ($repository->exists() && !$repository->DetailPageSuppressed) {
            $repository->DetailPageSuppressed = true;
            $repository->write();
        }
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
