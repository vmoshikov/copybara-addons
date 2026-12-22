<?php
namespace Copybara\Publisher;

class HtmlSanitizer
{
    private static $allowed = [
        'p' => [],
        'br' => [],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        'a' => ['href', 'title', 'rel', 'target'],
        'ul' => [],
        'ol' => [],
        'li' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'blockquote' => [],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [],
        'figcaption' => [],
        'table' => [],
        'thead' => [],
        'tbody' => [],
        'tr' => [],
        'th' => [],
        'td' => [],
        'span' => [],
    ];

    public static function sanitize($html)
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        if (!class_exists('DOMDocument')) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<div id="copybara-root">' . $html . '</div>';
        $doc->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('copybara-root');
        if (!$root) {
            return '';
        }
        self::walk($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function walk(\DOMNode $node)
    {
        $toRemove = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (!isset(self::$allowed[$tag])) {
                    $toRemove[] = $child;
                    continue;
                }
                self::cleanAttributes($child, $tag);
                if ($tag === 'a' && !self::hrefAllowed($child->getAttribute('href'))) {
                    $child->removeAttribute('href');
                }
                if ($tag === 'img' && !self::imgSrcAllowed($child->getAttribute('src'))) {
                    $toRemove[] = $child;
                    continue;
                }
                self::walk($child);
            } elseif ($child instanceof \DOMComment) {
                $toRemove[] = $child;
            }
        }
        foreach ($toRemove as $dead) {
            if ($dead->parentNode) {
                // Keep inner text of disallowed tags.
                if ($dead instanceof \DOMElement) {
                    while ($dead->firstChild) {
                        $dead->parentNode->insertBefore($dead->firstChild, $dead);
                    }
                }
                $dead->parentNode->removeChild($dead);
            }
        }
    }

    private static function cleanAttributes(\DOMElement $el, $tag)
    {
        $allowed = self::$allowed[$tag];
        $remove = [];
        if ($el->hasAttributes()) {
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->name);
                if (!in_array($name, $allowed, true) || strpos($name, 'on') === 0) {
                    $remove[] = $attr->name;
                }
            }
        }
        foreach ($remove as $name) {
            $el->removeAttribute($name);
        }
        if ($tag === 'a' && $el->getAttribute('target') === '_blank') {
            $el->setAttribute('rel', 'noopener noreferrer');
        }
    }

    public static function hrefAllowed($href)
    {
        $href = trim((string) $href);
        if ($href === '') {
            return false;
        }
        $lower = strtolower($href);
        if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'data:') === 0 || strpos($lower, 'vbscript:') === 0) {
            return false;
        }
        if (strpos($lower, 'turbo:') === 0 || strpos($lower, 'yandex-turbo') !== false) {
            return false;
        }
        if ($href[0] === '/' || $href[0] === '#' || $href[0] === '?') {
            return true;
        }
        return (bool) preg_match('#^https?://#i', $href);
    }

    private static function imgSrcAllowed($src)
    {
        $src = trim((string) $src);
        return (bool) preg_match('#^https://#i', $src);
    }
}
