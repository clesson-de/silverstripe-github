<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\GitHub\Helpers;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Prepares the README HTML rendered by the GitHub API for display on the website.
 *
 * GitHub returns sanitized HTML, but relative links and images still point to
 * paths inside the repository, the first heading repeats the repository name,
 * and heading anchors carry a "user-content-" prefix that the in-page links do
 * not use. This class fixes all of that.
 *
 * @package Clesson\Silverstripe\GitHub
 * @subpackage Helpers
 */
class ReadmeHtmlCleaner
{
    /** Base URL for links to files in a repository. */
    private const GITHUB_BASE_URL = 'https://github.com';

    /** Base URL for the raw content of files, used for images. */
    private const RAW_BASE_URL = 'https://raw.githubusercontent.com';

    /** Prefix GitHub adds to the ids of headings and footnotes. */
    private const ID_PREFIX = 'user-content-';

    /** README path GitHub uses if the HTML does not name one. */
    private const DEFAULT_README_PATH = 'README.md';

    /** Elements that are removed as a precaution, although GitHub already strips them. */
    private const FORBIDDEN_ELEMENTS = ['script', 'style', 'iframe', 'object', 'embed', 'form'];

    /** Elements whose src attribute points to a file that is loaded directly. */
    private const RAW_SOURCE_ELEMENTS = ['img', 'source', 'video', 'audio'];

    /** Matches URLs that start with a scheme such as https: or mailto:. */
    private const ABSOLUTE_URL_PATTERN = '/^[a-z][a-z0-9+.\-]*:/i';

    /** Id of the element the HTML is wrapped in while it is parsed. */
    private const ROOT_ID = 'github-readme-root';

    /**
     * Returns the path of the README inside the repository, e.g. "README.md" or "docs/README.md".
     *
     * GitHub puts it into the data-path attribute of the outer element.
     *
     * @param string $html HTML as returned by the GitHub API.
     * @return string
     */
    public static function extractPath(string $html): string
    {
        if (preg_match('/\bdata-path="([^"]+)"/', $html, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
        }

        return self::DEFAULT_README_PATH;
    }

    /**
     * Cleans the README HTML.
     *
     * @param string $html HTML as returned by the GitHub API.
     * @param string $fullName The full repository name, e.g. "owner/repo".
     * @param string $ref Tag or branch the README was read from.
     * @return string The cleaned HTML, or an empty string if there is no content.
     */
    public static function clean(string $html, string $fullName, string $ref): string
    {
        if (trim($html) === '') {
            return '';
        }

        $directory = dirname(self::extractPath($html));
        $directory = $directory === '.' ? '' : $directory;

        $document = self::load($html);
        $xpath = new DOMXPath($document);

        $root = $document->getElementById(self::ROOT_ID);
        if (!$root) {
            return '';
        }

        $content = $xpath->query('.//article', $root)->item(0) ?? $root;

        self::removeForbiddenElements($xpath, $content);
        self::removeFirstHeading($xpath, $content);
        self::moveAnchorIds($xpath, $content);
        self::stripIdPrefixes($xpath, $content);
        self::resolveUrls($xpath, $content, $fullName, $ref, $directory);

        $result = '';
        foreach ($content->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * Parses the HTML as UTF-8 into a document, wrapped in an element with a known id.
     *
     * @param string $html
     * @return DOMDocument
     */
    private static function load(string $html): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);

        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
            . '<body><div id="' . self::ROOT_ID . '">' . $html . '</div></body></html>'
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * Removes elements that could run code or change the page.
     *
     * @param DOMXPath $xpath
     * @param DOMNode $content
     * @return void
     */
    private static function removeForbiddenElements(DOMXPath $xpath, DOMNode $content): void
    {
        foreach (self::FORBIDDEN_ELEMENTS as $name) {
            foreach (iterator_to_array($xpath->query('.//' . $name, $content)) as $element) {
                $element->parentNode?->removeChild($element);
            }
        }

        foreach (iterator_to_array($xpath->query('.//@*[starts-with(name(), "on")]', $content)) as $attribute) {
            $attribute->ownerElement?->removeAttributeNode($attribute);
        }
    }

    /**
     * Removes the first h1, which repeats the repository name shown by the page.
     *
     * GitHub wraps headings in a div.markdown-heading together with the anchor
     * link; in that case the wrapper is removed too.
     *
     * @param DOMXPath $xpath
     * @param DOMNode $content
     * @return void
     */
    private static function removeFirstHeading(DOMXPath $xpath, DOMNode $content): void
    {
        $heading = $xpath->query('.//h1', $content)->item(0);
        if (!$heading) {
            return;
        }

        $parent = $heading->parentNode;
        if ($parent instanceof DOMElement && self::hasClass($parent, 'markdown-heading')) {
            $parent->parentNode?->removeChild($parent);
            return;
        }

        $parent?->removeChild($heading);
    }

    /**
     * Moves the id of each permalink anchor to its heading and removes the anchor.
     *
     * GitHub renders a.anchor next to each heading, holding the id the in-page
     * links point to and an icon that needs GitHub's stylesheet.
     *
     * @param DOMXPath $xpath
     * @param DOMNode $content
     * @return void
     */
    private static function moveAnchorIds(DOMXPath $xpath, DOMNode $content): void
    {
        $anchors = $xpath->query('.//a[contains(concat(" ", normalize-space(@class), " "), " anchor ")]', $content);

        foreach (iterator_to_array($anchors) as $anchor) {
            /** @var DOMElement $anchor */
            $heading = $xpath->query('preceding-sibling::*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][1]', $anchor)->item(0);

            if ($heading instanceof DOMElement && !$heading->hasAttribute('id') && $anchor->getAttribute('id') !== '') {
                $heading->setAttribute('id', $anchor->getAttribute('id'));
            }

            $anchor->parentNode?->removeChild($anchor);
        }
    }

    /**
     * Removes the "user-content-" prefix from ids and from links to them.
     *
     * @param DOMXPath $xpath
     * @param DOMNode $content
     * @return void
     */
    private static function stripIdPrefixes(DOMXPath $xpath, DOMNode $content): void
    {
        foreach ($xpath->query('.//*[@id]', $content) as $element) {
            /** @var DOMElement $element */
            $id = $element->getAttribute('id');
            if (str_starts_with($id, self::ID_PREFIX)) {
                $element->setAttribute('id', substr($id, strlen(self::ID_PREFIX)));
            }
        }

        foreach ($xpath->query('.//a[@href]', $content) as $link) {
            /** @var DOMElement $link */
            $href = $link->getAttribute('href');
            if (str_starts_with($href, '#' . self::ID_PREFIX)) {
                $link->setAttribute('href', '#' . substr($href, strlen('#' . self::ID_PREFIX)));
            }
        }
    }

    /**
     * Turns relative links into links to GitHub and relative images into raw file URLs.
     *
     * @param DOMXPath $xpath
     * @param DOMNode $content
     * @param string $fullName
     * @param string $ref
     * @param string $directory Directory of the README inside the repository, empty for the root.
     * @return void
     */
    private static function resolveUrls(DOMXPath $xpath, DOMNode $content, string $fullName, string $ref, string $directory): void
    {
        $blobBase = self::GITHUB_BASE_URL . '/' . $fullName . '/blob/' . $ref . '/';
        $rawBase = self::RAW_BASE_URL . '/' . $fullName . '/' . $ref . '/';

        foreach ($xpath->query('.//a[@href]', $content) as $link) {
            /** @var DOMElement $link */
            $href = $link->getAttribute('href');
            if (self::isRelative($href)) {
                $link->setAttribute('href', $blobBase . self::resolvePath($directory, $href));
            }
        }

        foreach (self::RAW_SOURCE_ELEMENTS as $name) {
            foreach ($xpath->query('.//' . $name . '[@src]', $content) as $element) {
                /** @var DOMElement $element */
                $src = $element->getAttribute('src');
                if (self::isRelative($src)) {
                    $element->setAttribute('src', $rawBase . self::resolvePath($directory, $src));
                }
            }
        }
    }

    /**
     * Whether a URL points to a path inside the repository.
     *
     * @param string $url
     * @return bool
     */
    private static function isRelative(string $url): bool
    {
        return $url !== ''
            && !str_starts_with($url, '#')
            && !str_starts_with($url, '//')
            && !preg_match(self::ABSOLUTE_URL_PATTERN, $url);
    }

    /**
     * Resolves a relative path against the README directory, e.g. ("docs", "../img/a.png") → "img/a.png".
     *
     * A leading slash means the repository root.
     *
     * @param string $directory
     * @param string $path
     * @return string
     */
    public static function resolvePath(string $directory, string $path): string
    {
        $suffix = '';
        if (preg_match('/^([^?#]*)([?#].*)$/', $path, $matches)) {
            $path = $matches[1];
            $suffix = $matches[2];
        }

        $combined = str_starts_with($path, '/') ? $path : $directory . '/' . $path;

        $segments = [];
        foreach (explode('/', $combined) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments) . $suffix;
    }

    /**
     * Whether an element has the given CSS class.
     *
     * @param DOMElement $element
     * @param string $class
     * @return bool
     */
    private static function hasClass(DOMElement $element, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', $element->getAttribute('class')) ?: [], true);
    }
}
