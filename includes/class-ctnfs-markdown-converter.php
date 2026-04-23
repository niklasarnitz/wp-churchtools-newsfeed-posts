<?php

if (! defined('ABSPATH')) {
    exit;
}

final class CTNFS_Markdown_Converter
{
    public function convert(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $body = $document->getElementsByTagName('body')->item(0);
        if (! $body instanceof DOMElement) {
            return wp_strip_all_tags($html);
        }

        $markdown = trim($this->render_children($body));
        $markdown = preg_replace("/\n{3,}/", "\n\n", $markdown);

        return trim((string) $markdown);
    }

    private function render_children(DOMNode $node): string
    {
        $content = '';

        foreach ($node->childNodes as $child) {
            $content .= $this->render_node($child);
        }

        return $content;
    }

    private function render_node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/[ \t]+/', ' ', $node->wholeText) ?? '';
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        switch ($tag) {
            case 'p':
            case 'div':
                return trim($this->render_children($node)) . "\n\n";

            case 'br':
                return "  \n";

            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $level = (int) substr($tag, 1);
                return str_repeat('#', $level) . ' ' . trim($this->render_children($node)) . "\n\n";

            case 'strong':
            case 'b':
                return '**' . trim($this->render_children($node)) . '**';

            case 'em':
            case 'i':
                return '*' . trim($this->render_children($node)) . '*';

            case 'code':
                return '`' . trim($this->render_children($node)) . '`';

            case 'pre':
                return "```\n" . trim($node->textContent) . "\n```\n\n";

            case 'blockquote':
                $lines = preg_split("/\r\n|\n|\r/", trim($this->render_children($node))) ?: [];
                $lines = array_map(static fn(string $line): string => $line === '' ? '>' : '> ' . $line, $lines);
                return implode("\n", $lines) . "\n\n";

            case 'ul':
                return $this->render_list($node, false) . "\n";

            case 'ol':
                return $this->render_list($node, true) . "\n";

            case 'li':
                return trim($this->render_children($node));

            case 'a':
                $label = trim($this->render_children($node));
                $href = trim((string) $node->getAttribute('href'));
                if ($href === '') {
                    return $label;
                }
                if ($label === '') {
                    $label = $href;
                }
                return '[' . $label . '](' . $href . ')';

            case 'img':
                // Images are synced via imageIds and should not be embedded in markdown content.
                return '';

            default:
                return $this->render_children($node);
        }
    }

    private function render_list(DOMElement $list, bool $ordered): string
    {
        $items = [];
        $index = 1;

        foreach ($list->childNodes as $child) {
            if (! $child instanceof DOMElement || strtolower($child->tagName) !== 'li') {
                continue;
            }

            $prefix = $ordered ? $index . '. ' : '- ';
            $text = trim($this->render_children($child));
            $text = preg_replace("/\n{2,}/", "\n", $text);
            $items[] = $prefix . str_replace("\n", "\n  ", (string) $text);
            $index++;
        }

        return implode("\n", $items);
    }
}
