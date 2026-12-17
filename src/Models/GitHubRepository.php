<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Models;

use Clesson\Silverstripe\GitHub\Constants\RepositoryStatus;
use Clesson\Silverstripe\GitHub\Pages\GitHubRepositoryPage;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Image;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HTMLEditor\HTMLEditorField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\i18n\i18n;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Permission;

/**
 * Represents a GitHub repository belonging to an account.
 *
 * @property string $PromotionTitle
 * @property string $PromotionDescription
 * @property int $PromotionImageID
 * @method Image PromotionImage()
 * @property string $Name
 * @property string $FullName
 * @property string $Description
 * @property string $HtmlUrl
 * @property string $Language
 * @property string $Translations
 * @property string $DefaultBranch
 * @property bool $IsFork
 * @property int $StargazersCount
 * @property int $ForksCount
 * @property int $OpenIssuesCount
 * @property string $LatestTag
 * @property bool $HasReadme
 * @property string $ReadmeUrl
 * @property string $ReadmeHTML
 * @property string $PackageName
 * @property string $License
 * @property string $ComposerRequire
 * @property bool $DetailPageSuppressed
 * @property int $DownloadsCount
 * @property string $Status
 * @property string $LastSyncedAt
 * @property string $GitHubCreatedAt
 * @property string $GitHubUpdatedAt
 * @property int $AccountID
 * @method GitHubAccount Account()
 * @method GitHubRepositoryPage DetailPage()
 * @property-read bool $IsExternalLink
 * @property-read string $Title
 * @property-read ArrayList $TranslationList
 * @property-read string $TranslationNames
 * @property-read DBHTMLText $FilterAttributes
 * @property-read ArrayList $RequirementList
 * @property-read string $InstallCommand
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Models
 */
class GitHubRepository extends DataObject
{
    /** Separator between the locales stored in the Translations field. */
    public const TRANSLATIONS_SEPARATOR = ',';

    /** Separator between language names shown to editors and visitors. */
    private const TRANSLATION_NAMES_SEPARATOR = ', ';

    /**
     * @inheritdoc
     */
    private static string $table_name = 'GitHub_Repository';

    /**
     * @inheritdoc
     */
    private static string $default_sort = 'FullName ASC';

    /**
     * @inheritdoc
     */
    private static string $general_search_field = 'Name';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'PromotionTitle'       => 'Varchar(150)',
        'PromotionDescription' => 'HTMLText',
        'Name'             => 'Varchar(100)',
        'FullName'         => 'Varchar(200)',
        'Description'      => 'Text',
        'HtmlUrl'          => 'Varchar(512)',
        'Language'          => 'Varchar(50)',
        'Translations'     => 'Varchar(512)',
        'DefaultBranch'    => 'Varchar(100)',
        'IsFork'           => 'Boolean',
        'StargazersCount'  => 'Int',
        'ForksCount'       => 'Int',
        'OpenIssuesCount'  => 'Int',
        'LatestTag'        => 'Varchar(100)',
        'HasReadme'        => 'Boolean',
        'ReadmeUrl'        => 'Varchar(512)',
        'ReadmeHTML'       => 'HTMLFragment',
        'PackageName'      => 'Varchar(200)',
        'License'          => 'Varchar(100)',
        'ComposerRequire'  => 'Text',
        'DetailPageSuppressed' => 'Boolean',
        'DownloadsCount'   => 'Int',
        'Status'           => 'Varchar(20)',
        'LastSyncedAt'     => 'DBDatetime',
        'GitHubCreatedAt'  => 'DBDatetime',
        'GitHubUpdatedAt'  => 'DBDatetime',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Account'        => GitHubAccount::class,
        'PromotionImage' => Image::class,
    ];

    /**
     * The page that presents the repository on the website, created by the sync.
     *
     * @var array<string, string>
     */
    private static array $belongs_to = [
        'DetailPage' => GitHubRepositoryPage::class . '.Repository',
    ];

    /**
     * @inheritdoc
     */
    private static array $owns = [
        'PromotionImage',
    ];

    /**
     * @inheritdoc
     */
    private static array $casting = [
        'FilterAttributes' => 'HTMLFragment',
    ];

    /**
     * @inheritdoc
     */
    private static array $indexes = [
        'FullNameUnique' => ['type' => 'unique', 'columns' => ['FullName']],
    ];

    /**
     * @inheritdoc
     */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->Status = RepositoryStatus::ACTIVE;
    }

    /**
     * Sets the PromotionTitle from the repository name if left empty.
     *
     * @return void
     */
    protected function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        if (!$this->PromotionTitle && $this->FullName) {
            $slashPos = strpos($this->FullName, '/');
            $this->PromotionTitle = $slashPos !== false
                ? substr($this->FullName, $slashPos + 1)
                : $this->FullName;
        }
    }

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Name'] = _t(__CLASS__ . '.NAME', 'Name');
        $labels['FullName'] = _t(__CLASS__ . '.FULL_NAME', 'Full name');
        $labels['Description'] = _t(__CLASS__ . '.DESCRIPTION', 'Description');
        $labels['HtmlUrl'] = _t(__CLASS__ . '.HTML_URL', 'URL');
        $labels['Language'] = _t(__CLASS__ . '.LANGUAGE', 'Language');
        $labels['Translations'] = _t(__CLASS__ . '.TRANSLATIONS', 'Translations');
        $labels['DefaultBranch'] = _t(__CLASS__ . '.DEFAULT_BRANCH', 'Default branch');
        $labels['IsFork'] = _t(__CLASS__ . '.IS_FORK', 'Fork');
        $labels['StargazersCount'] = _t(__CLASS__ . '.STARGAZERS_COUNT', 'Stars');
        $labels['ForksCount'] = _t(__CLASS__ . '.FORKS_COUNT', 'Forks');
        $labels['OpenIssuesCount'] = _t(__CLASS__ . '.OPEN_ISSUES_COUNT', 'Open issues');
        $labels['LatestTag'] = _t(__CLASS__ . '.LATEST_TAG', 'Latest tag');
        $labels['HasReadme'] = _t(__CLASS__ . '.HAS_README', 'Has README');
        $labels['ReadmeUrl'] = _t(__CLASS__ . '.README_URL', 'README URL');
        $labels['ReadmeHTML'] = _t(__CLASS__ . '.README_HTML', 'README');
        $labels['PackageName'] = _t(__CLASS__ . '.PACKAGE_NAME', 'Package name');
        $labels['License'] = _t(__CLASS__ . '.LICENSE', 'License');
        $labels['ComposerRequire'] = _t(__CLASS__ . '.COMPOSER_REQUIRE', 'Requirements');
        $labels['DownloadsCount'] = _t(__CLASS__ . '.DOWNLOADS_COUNT', 'Downloads');
        $labels['Status'] = _t(__CLASS__ . '.STATUS', 'Status');
        $labels['LastSyncedAt'] = _t(__CLASS__ . '.LAST_SYNCED_AT', 'Last synced');
        $labels['GitHubCreatedAt'] = _t(__CLASS__ . '.GITHUB_CREATED_AT', 'Created on GitHub');
        $labels['GitHubUpdatedAt'] = _t(__CLASS__ . '.GITHUB_UPDATED_AT', 'Updated on GitHub');
        $labels['Account'] = _t(__CLASS__ . '.ACCOUNT', 'Account');
        $labels['DetailPage'] = _t(__CLASS__ . '.DETAIL_PAGE', 'Page');
        $labels['DetailPageSuppressed'] = _t(__CLASS__ . '.DETAIL_PAGE_SUPPRESSED', 'Do not create a repository page');
        $labels['PromotionTitle'] = _t(__CLASS__ . '.PROMOTION_TITLE', 'Title');
        $labels['PromotionDescription'] = _t(__CLASS__ . '.PROMOTION_DESCRIPTION', 'Description');
        $labels['PromotionImage'] = _t(__CLASS__ . '.PROMOTION_IMAGE', 'Image');
        $labels['ID'] = _t('Clesson\Silverstripe\GitHub\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\Silverstripe\GitHub\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\Silverstripe\GitHub\Common.LAST_EDITED', 'Last edited');

        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();

        $fields->removeByName([
            'Name', 'FullName', 'Description', 'HtmlUrl', 'Language', 'Translations',
            'DefaultBranch', 'IsFork', 'StargazersCount',
            'ForksCount', 'OpenIssuesCount', 'LatestTag', 'HasReadme', 'ReadmeUrl',
            'ReadmeHTML', 'PackageName', 'License', 'ComposerRequire',
            'DownloadsCount', 'Status', 'LastSyncedAt',
            'GitHubCreatedAt', 'GitHubUpdatedAt', 'AccountID', 'DetailPage', 'DetailPageSuppressed',
            'PromotionTitle', 'PromotionDescription', 'PromotionImageID',
        ]);

        $this->buildPromotionTab($fields);
        $this->buildMetadataTab($fields);
        $this->buildReadmeTab($fields);

        $fields->fieldByName('Root.Main')
            ->setTitle(_t(__CLASS__ . '.TAB_PROMOTION', 'Promotion'));

        return $fields;
    }

    /**
     * Adds the Promotion fields to Root.Main.
     *
     * @param FieldList $fields
     * @return void
     */
    private function buildPromotionTab(FieldList $fields): void
    {
        /** @var TextField $promotionTitleField */
        $promotionTitleField = TextField::create('PromotionTitle', $this->fieldLabel('PromotionTitle'));

        /** @var UploadField $promotionImageField */
        $promotionImageField = UploadField::create('PromotionImage', $this->fieldLabel('PromotionImage'));
        $promotionImageField->setAllowedFileCategories('image');
        $promotionImageField->setFolderName('github/promotion');

        /** @var HTMLEditorField $promotionDescriptionField */
        $promotionDescriptionField = HTMLEditorField::create('PromotionDescription', $this->fieldLabel('PromotionDescription'));
        $promotionDescriptionField->setEditorConfig('GitHubRepository_PromotionDescription_EditorConfig');

        /** @var CheckboxField $detailPageSuppressedField */
        $detailPageSuppressedField = CheckboxField::create('DetailPageSuppressed', $this->fieldLabel('DetailPageSuppressed'));
        $detailPageSuppressedField->setDescription(_t(
            __CLASS__ . '.DETAIL_PAGE_SUPPRESSED_DESC',
            'Set automatically when the repository page is archived, so the GitHub sync does not create it again. Clear it to get a new page with the next sync.'
        ));

        $fields->addFieldsToTab('Root.Main', [
            $promotionTitleField,
            $promotionImageField,
            $promotionDescriptionField,
            $detailPageSuppressedField,
        ]);
    }

    /**
     * Adds the Metadata tab with all synced readonly fields.
     *
     * @param FieldList $fields
     * @return void
     */
    private function buildMetadataTab(FieldList $fields): void
    {
        /** @var ReadonlyField $fullNameField */
        $fullNameField = ReadonlyField::create('FullName', $this->fieldLabel('FullName'));

        /** @var ReadonlyField $descriptionField */
        $descriptionField = ReadonlyField::create('Description', $this->fieldLabel('Description'));

        /** @var ReadonlyField $htmlUrlField */
        $htmlUrlField = ReadonlyField::create('HtmlUrl', $this->fieldLabel('HtmlUrl'));

        /** @var ReadonlyField $languageField */
        $languageField = ReadonlyField::create('Language', $this->fieldLabel('Language'));

        /** @var ReadonlyField $translationsField */
        $translationsField = ReadonlyField::create('Translations', $this->fieldLabel('Translations'), $this->getTranslationNames());
        $translationsField->setDescription(_t(
            __CLASS__ . '.TRANSLATIONS_DESC',
            'Detected from the files in the lang/ folder of the latest tag.'
        ));

        /** @var ReadonlyField $defaultBranchField */
        $defaultBranchField = ReadonlyField::create('DefaultBranch', $this->fieldLabel('DefaultBranch'));

        /** @var ReadonlyField $latestTagField */
        $latestTagField = ReadonlyField::create('LatestTag', $this->fieldLabel('LatestTag'));

        /** @var ReadonlyField $hasReadmeField */
        $hasReadmeField = ReadonlyField::create('HasReadme', $this->fieldLabel('HasReadme'), $this->HasReadme ? _t(__CLASS__ . '.YES', 'Yes') : _t(__CLASS__ . '.NO', 'No'));

        /** @var ReadonlyField $readmeUrlField */
        $readmeUrlField = ReadonlyField::create('ReadmeUrl', $this->fieldLabel('ReadmeUrl'));

        /** @var ReadonlyField $packageNameField */
        $packageNameField = ReadonlyField::create('PackageName', $this->fieldLabel('PackageName'));

        /** @var ReadonlyField $licenseField */
        $licenseField = ReadonlyField::create('License', $this->fieldLabel('License'));

        /** @var ReadonlyField $composerRequireField */
        $composerRequireField = ReadonlyField::create('ComposerRequire', $this->fieldLabel('ComposerRequire'), $this->getRequirementSummary());
        $composerRequireField->setDescription(_t(
            __CLASS__ . '.COMPOSER_REQUIRE_DESC',
            'Read from the composer.json of the latest tag.'
        ));

        /** @var ReadonlyField $downloadsCountField */
        $downloadsCountField = ReadonlyField::create('DownloadsCount', $this->fieldLabel('DownloadsCount'));

        /** @var ReadonlyField $statusField */
        $statusField = ReadonlyField::create('Status', $this->fieldLabel('Status'), RepositoryStatus::label($this->Status));

        /** @var ReadonlyField $lastSyncedAtField */
        $lastSyncedAtField = ReadonlyField::create('LastSyncedAt', $this->fieldLabel('LastSyncedAt'));

        /** @var ReadonlyField $gitHubCreatedAtField */
        $gitHubCreatedAtField = ReadonlyField::create('GitHubCreatedAt', $this->fieldLabel('GitHubCreatedAt'));

        /** @var ReadonlyField $gitHubUpdatedAtField */
        $gitHubUpdatedAtField = ReadonlyField::create('GitHubUpdatedAt', $this->fieldLabel('GitHubUpdatedAt'));

        $fields->addFieldsToTab('Root.Metadata', [
            $fullNameField,
            $descriptionField,
            $htmlUrlField,
            $languageField,
            $translationsField,
            $defaultBranchField,
            $latestTagField,
            $hasReadmeField,
            $readmeUrlField,
            $packageNameField,
            $licenseField,
            $composerRequireField,
            $downloadsCountField,
            $statusField,
            $lastSyncedAtField,
            $gitHubCreatedAtField,
            $gitHubUpdatedAtField,
        ]);

        $fields->fieldByName('Root.Metadata')
            ->setTitle(_t(__CLASS__ . '.TAB_METADATA', 'Metadata'));
    }

    /**
     * Adds a read-only preview of the synced README.
     *
     * @param FieldList $fields
     * @return void
     */
    private function buildReadmeTab(FieldList $fields): void
    {
        $readme = (string) $this->ReadmeHTML !== ''
            ? '<div class="github-readme-preview" lang="en">' . $this->ReadmeHTML . '</div>'
            : '<p class="message notice">' . htmlspecialchars(
                _t(__CLASS__ . '.README_EMPTY', 'No README has been synced yet.'),
                ENT_QUOTES | ENT_HTML5
            ) . '</p>';

        $fields->addFieldToTab('Root.Readme', LiteralField::create('ReadmePreview', $readme));

        $fields->fieldByName('Root.Readme')
            ->setTitle($this->fieldLabel('ReadmeHTML'));
    }

    /**
     * Returns the packages and version constraints of the composer.json require section.
     *
     * @return array<string, string> Package name => constraint.
     */
    public function getRequirements(): array
    {
        $requirements = json_decode((string) $this->ComposerRequire, true);

        if (!is_array($requirements)) {
            return [];
        }

        return array_map('strval', array_filter($requirements, 'is_scalar'));
    }

    /**
     * Returns the requirements for templates, each with Package and Constraint.
     *
     * @return ArrayList
     */
    public function getRequirementList(): ArrayList
    {
        $list = ArrayList::create();

        foreach ($this->getRequirements() as $package => $constraint) {
            $list->push(ArrayData::create([
                'Package'    => $package,
                'Constraint' => $constraint,
            ]));
        }

        return $list;
    }

    /**
     * Returns the command that installs the package, e.g. "composer require vendor/name".
     *
     * @return string Empty if the repository has no composer.json.
     */
    public function getInstallCommand(): string
    {
        return $this->PackageName ? 'composer require ' . $this->PackageName : '';
    }

    /**
     * Returns the requirements as one line per package for the CMS.
     *
     * @return string
     */
    private function getRequirementSummary(): string
    {
        $lines = [];

        foreach ($this->getRequirements() as $package => $constraint) {
            $lines[] = $package . ' ' . $constraint;
        }

        return implode(', ', $lines);
    }

    /**
     * Returns the locales the module ships translations for, e.g. ["de", "en"].
     *
     * @return array<int, string>
     */
    public function getTranslationLocales(): array
    {
        return array_values(array_filter(
            array_map('trim', explode(self::TRANSLATIONS_SEPARATOR, (string) $this->Translations)),
            static fn (string $locale): bool => $locale !== ''
        ));
    }

    /**
     * Returns the translations for templates, each with Locale, Code (e.g. "DE") and Name.
     *
     * @return ArrayList
     */
    public function getTranslationList(): ArrayList
    {
        $list = ArrayList::create();

        foreach ($this->getTranslationLocales() as $locale) {
            $list->push(ArrayData::create([
                'Locale' => $locale,
                'Code'   => strtoupper(str_replace('_', '-', $locale)),
                'Name'   => $this->translationName($locale),
            ]));
        }

        return $list;
    }

    /**
     * Returns the language names of all translations, e.g. "English, German".
     *
     * @return string
     */
    public function getTranslationNames(): string
    {
        return implode(
            self::TRANSLATION_NAMES_SEPARATOR,
            array_map(fn (string $locale): string => $this->translationName($locale), $this->getTranslationLocales())
        );
    }

    /**
     * Returns the data attributes the visitor filter of a repository list reads.
     *
     * Add them to the element of each tile, e.g. <li $FilterAttributes>, so the
     * filter script can show and hide it.
     *
     * @return DBHTMLText
     */
    public function getFilterAttributes(): DBHTMLText
    {
        $search = implode(' ', array_filter([
            (string) $this->Name,
            (string) $this->PromotionTitle,
            (string) $this->Description,
            strip_tags((string) $this->PromotionDescription),
        ]));

        $attributes = [
            'data-github-repository' => '',
            'data-search'            => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $search))),
            'data-language'          => (string) $this->Language,
            'data-translations'      => implode(' ', $this->getTranslationLocales()),
            'data-account'           => (string) $this->AccountID,
        ];

        $html = [];
        foreach ($attributes as $name => $value) {
            $html[] = $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5) . '"';
        }

        return DBField::create_field('HTMLFragment', implode(' ', $html));
    }

    /**
     * Returns the language name for a locale, or the locale itself if it is unknown.
     *
     * @param string $locale Locale such as "de" or "pt_BR".
     * @return string
     */
    private function translationName(string $locale): string
    {
        $data = i18n::getData();
        $name = str_contains($locale, '_') ? $data->localeName($locale) : $data->languageName($locale);

        return $name ?: $locale;
    }

    /**
     * Returns the URL of the page that presents the repository, or its GitHub URL if there is none.
     *
     * On the website only published pages count, because the live stage
     * contains no drafts.
     *
     * @param string|null $action
     * @return string
     */
    public function Link($action = null): string
    {
        $page = $this->getVisibleDetailPage();

        return $page ? $page->Link($action) : (string) $this->HtmlUrl;
    }

    /**
     * Returns the absolute URL of the repository page, or its GitHub URL if there is none.
     *
     * @param string|null $action
     * @return string
     */
    public function AbsoluteLink($action = null): string
    {
        $page = $this->getVisibleDetailPage();

        return $page ? $page->AbsoluteLink($action) : (string) $this->HtmlUrl;
    }

    /**
     * Whether Link() points to GitHub instead of a page of the website.
     *
     * Templates use it to open GitHub in a new tab, e.g.
     * <a href="$Link"<% if $IsExternalLink %> target="_blank" rel="noopener noreferrer"<% end_if %>>.
     *
     * @return bool
     */
    public function getIsExternalLink(): bool
    {
        return $this->getVisibleDetailPage() === null;
    }

    /**
     * Returns the repository page of the current stage, or null if there is none.
     *
     * @return GitHubRepositoryPage|null
     */
    private function getVisibleDetailPage(): ?GitHubRepositoryPage
    {
        if (!$this->isInDB()) {
            return null;
        }

        $page = $this->DetailPage();

        return $page && $page->exists() ? $page : null;
    }

    /**
     * Returns the display title.
     *
     * @return string
     */
    public function getTitle(): string
    {
        return (string) $this->FullName ?: (string) $this->Name ?: _t(__CLASS__ . '.UNTITLED', 'New repository');
    }

    /**
     * Repositories are created by the sync task only.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only administrators may edit repositories.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only administrators may delete repositories.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /**
     * Only administrators may view repositories.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }
}

