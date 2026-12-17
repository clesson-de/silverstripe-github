<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Tests\Helpers;

use Clesson\Silverstripe\GitHub\Helpers\ReadmeHtmlCleaner;
use SilverStripe\Dev\SapphireTest;

/**
 * Covers preparing the README HTML rendered by GitHub for the website.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Tests
 */
class ReadmeHtmlCleanerTest extends SapphireTest
{
    /** README HTML in the shape the GitHub API returns it. */
    private const README = '<div id="readme" class="md" data-path="docs/README.md"><article class="markdown-body entry-content container-lg" itemprop="text">'
        . '<div class="markdown-heading" dir="auto"><h1 class="heading-element" dir="auto">My module</h1><a id="user-content-my-module" class="anchor" aria-label="Permalink: My module" href="#my-module"><svg class="octicon"><path d="m0 0"></path></svg></a></div>'
        . '<p dir="auto">Grüße, see <a href="#usage">usage</a>, the <a href="guide.md#setup">guide</a>, the <a href="/LICENSE">license</a> and <a href="https://example.com">example</a>.</p>'
        . '<p><img src="../images/screenshot.png" alt="Screenshot"><img src="https://example.com/badge.svg" alt="Badge"></p>'
        . '<div class="markdown-heading" dir="auto"><h2 class="heading-element" dir="auto">Usage</h2><a id="user-content-usage" class="anchor" aria-label="Permalink: Usage" href="#usage"></a></div>'
        . '<p>Footnote<sup><a href="#user-content-fn-1" id="user-content-fnref-1">1</a></sup></p>'
        . '<script>alert(1)</script><p onclick="alert(1)">Text</p>'
        . '</article></div>';

    public function testExtractPath(): void
    {
        $this->assertSame('docs/README.md', ReadmeHtmlCleaner::extractPath(self::README));
        $this->assertSame('README.md', ReadmeHtmlCleaner::extractPath('<p>No wrapper</p>'));
    }

    public function testRemovesWrapperFirstHeadingAndAnchors(): void
    {
        $html = ReadmeHtmlCleaner::clean(self::README, 'owner/repo', '1.2.0');

        $this->assertStringNotContainsString('<article', $html);
        $this->assertStringNotContainsString('<h1', $html);
        $this->assertStringNotContainsString('class="anchor"', $html);
        $this->assertStringNotContainsString('<svg', $html);
        $this->assertStringContainsString('Grüße', $html);
    }

    public function testInPageLinksMatchHeadingIds(): void
    {
        $html = ReadmeHtmlCleaner::clean(self::README, 'owner/repo', '1.2.0');

        $this->assertStringContainsString('id="usage"', $html);
        $this->assertStringContainsString('href="#usage"', $html);
        $this->assertStringContainsString('href="#fn-1"', $html);
        $this->assertStringContainsString('id="fnref-1"', $html);
        $this->assertStringNotContainsString('user-content-', $html);
    }

    public function testResolvesRelativeUrls(): void
    {
        $html = ReadmeHtmlCleaner::clean(self::README, 'owner/repo', '1.2.0');

        $this->assertStringContainsString('href="https://github.com/owner/repo/blob/1.2.0/docs/guide.md#setup"', $html);
        $this->assertStringContainsString('href="https://github.com/owner/repo/blob/1.2.0/LICENSE"', $html);
        $this->assertStringContainsString('src="https://raw.githubusercontent.com/owner/repo/1.2.0/images/screenshot.png"', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('src="https://example.com/badge.svg"', $html);
    }

    public function testRemovesScriptsAndEventHandlers(): void
    {
        $html = ReadmeHtmlCleaner::clean(self::README, 'owner/repo', '1.2.0');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
    }

    public function testEmptyHtml(): void
    {
        $this->assertSame('', ReadmeHtmlCleaner::clean('  ', 'owner/repo', 'main'));
    }

    public function testResolvePath(): void
    {
        $this->assertSame('img/a.png#x', ReadmeHtmlCleaner::resolvePath('docs', '../img/a.png#x'));
        $this->assertSame('LICENSE', ReadmeHtmlCleaner::resolvePath('docs', '/LICENSE'));
        $this->assertSame('docs/en/index.md?plain=1', ReadmeHtmlCleaner::resolvePath('', './docs/en/index.md?plain=1'));
    }
}
