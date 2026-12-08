<?php

namespace App\Support;

use App\Filament\Resources\StceciliasPages\BlogImageBlock;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class StceciliasEditorContent
{
    public static function normalize(?string $html, bool $withMigratedBlogImages = false): ?string
    {
        if (blank($html)) {
            return $html;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($withMigratedBlogImages) {
            static::convertMigratedBlogFigures($document);
        }

        $blockTags = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'table', 'hr', 'pre'];
        $containers = iterator_to_array($document->getElementsByTagName('div'));
        foreach (array_reverse($containers) as $container) {
            if ($container->getAttribute('data-type') === 'customBlock') {
                continue;
            }

            $hasBlockChildren = false;
            foreach ($container->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->tagName, $blockTags, true)) {
                    $hasBlockChildren = true;

                    break;
                }
            }

            if (! $hasBlockChildren) {
                $paragraph = $document->createElement('p');
                while ($container->firstChild) {
                    $paragraph->appendChild($container->firstChild);
                }
                $container->parentNode->replaceChild($paragraph, $container);

                continue;
            }

            while ($container->firstChild) {
                $container->parentNode->insertBefore($container->firstChild, $container);
            }
            $container->parentNode->removeChild($container);
        }

        $body = $document->getElementsByTagName('body')->item(0);
        $paragraph = null;
        foreach (iterator_to_array($body->childNodes) as $node) {
            if ($node instanceof DOMElement && (in_array($node->tagName, $blockTags, true) || $node->getAttribute('data-type') === 'customBlock')) {
                $paragraph = null;

                continue;
            }

            if ($paragraph === null) {
                if (trim($node->textContent) === '' && ! ($node instanceof DOMElement)) {
                    $body->removeChild($node);

                    continue;
                }
                $paragraph = $document->createElement('p');
                $body->insertBefore($paragraph, $node);
            }
            $paragraph->appendChild($node);
        }

        return implode('', array_map(fn (DOMNode $node): string => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    private static function convertMigratedBlogFigures(DOMDocument $document): void
    {
        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//figure[not(ancestor::figure)]')) as $group) {
            $images = [];
            $figures = $xpath->query('descendant-or-self::figure[img]', $group);

            foreach ($figures as $figure) {
                $image = $xpath->query('./img', $figure)->item(0);
                $source = $image->getAttribute('src');

                if (! str_starts_with($source, '/storage/stcecilias/migration/')) {
                    continue 2;
                }

                $images[] = [
                    'path' => substr($source, strlen('/storage/')),
                    'alt' => $image->getAttribute('alt'),
                    'caption' => trim($xpath->query('./figcaption', $figure)->item(0)?->textContent ?? ''),
                ];
            }

            if ($images === []) {
                continue;
            }

            $block = $document->createElement('div');
            $block->setAttribute('data-type', 'customBlock');
            $block->setAttribute('data-id', BlogImageBlock::getId());
            $block->setAttribute('data-config', json_encode(['images' => $images], JSON_THROW_ON_ERROR));
            $group->parentNode->replaceChild($block, $group);
        }
    }
}
