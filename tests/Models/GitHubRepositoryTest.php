<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Models;

use Clesson\Silverstripe\GitHub\Models\GitHubRepository;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;

/**
 * Covers the translation helpers and filter attributes of a repository.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class GitHubRepositoryTest extends SapphireTest
{
    /** Uses English language names so the expectations do not depend on the site locale. */
    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('en_US');
    }

    public function testTranslationHelpers(): void
    {
        $repository = GitHubRepository::create(['Translations' => 'de,en,pt_BR']);

        $this->assertSame(['de', 'en', 'pt_BR'], $repository->getTranslationLocales());
        $this->assertSame(['DE', 'EN', 'PT-BR'], $repository->getTranslationList()->column('Code'));
        $this->assertSame('German, English, Portuguese (Brazil)', $repository->getTranslationNames());
    }

    public function testNoTranslations(): void
    {
        $repository = GitHubRepository::create();

        $this->assertSame([], $repository->getTranslationLocales());
        $this->assertSame(0, $repository->getTranslationList()->count());
        $this->assertSame('', $repository->getTranslationNames());
    }

    public function testFilterAttributesAreEscaped(): void
    {
        $repository = GitHubRepository::create([
            'Name'         => 'Alpha',
            'Description'  => 'Says "hi" & <b>more</b>',
            'Language'     => 'PHP',
            'Translations' => 'de,en',
            'AccountID'    => 7,
        ]);

        $html = (string) $repository->getFilterAttributes()->getValue();

        $this->assertStringContainsString('data-github-repository=""', $html);
        $this->assertStringContainsString('data-language="PHP"', $html);
        $this->assertStringContainsString('data-translations="de en"', $html);
        $this->assertStringContainsString('data-account="7"', $html);
        $this->assertStringContainsString('data-search="alpha says &quot;hi&quot; &amp; &lt;b&gt;more&lt;/b&gt;"', $html);
    }

    public function testComposerHelpers(): void
    {
        $repository = GitHubRepository::create([
            'PackageName'     => 'vendor/module',
            'ComposerRequire' => '{"php":"^8.3","silverstripe/framework":"^6.0"}',
        ]);

        $this->assertSame('composer require vendor/module', $repository->getInstallCommand());
        $this->assertSame(['php' => '^8.3', 'silverstripe/framework' => '^6.0'], $repository->getRequirements());
        $this->assertSame(['php', 'silverstripe/framework'], $repository->getRequirementList()->column('Package'));
    }

    public function testComposerHelpersWithoutComposerJson(): void
    {
        $repository = GitHubRepository::create();

        $this->assertSame('', $repository->getInstallCommand());
        $this->assertSame([], $repository->getRequirements());
        $this->assertSame(0, $repository->getRequirementList()->count());
    }
}
