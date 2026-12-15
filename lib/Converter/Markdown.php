<?php
namespace OCA\Grauphel\Converter;

use \DOMDocument;
use \XMLReader;

/**
 * Bidirectional converter between Tomboy inner note XML and simple Markdown.
 */
class Markdown extends Base
{
    /**
     * Convert Tomboy inner note XML to clean Markdown text.
     *
     * @param string $xmlContent Inner Tomboy note XML
     *
     * @return string Markdown text
     */
    public function fromTomboyXml($xmlContent)
    {
        if (strpos($xmlContent, '</link:internal><link:internal>') !== false) {
            $xmlContent = $this->fixNastyLinks($xmlContent);
        }

        $md = '';
        $reader = new XMLReader();
        $reader->xml(
            '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<content xmlns:size="size" xmlns:link="link">'
            . $xmlContent
            . '</content>'
        );

        $listDepth = 0;
        $inListItem = false;

        while ($reader->read()) {
            switch ($reader->nodeType) {
                case XMLReader::ELEMENT:
                    switch ($reader->name) {
                        case 'bold':
                            $md .= '*';
                            break;
                        case 'italic':
                            $md .= '_';
                            break;
                        case 'strikethrough':
                            $md .= '~';
                            break;
                        case 'highlight':
                            $md .= '==';
                            break;
                        case 'monospace':
                            $md .= '`';
                            break;
                        case 'list':
                            if ($md !== '' && substr($md, -1) !== "\n") {
                                $md .= "\n";
                            }
                            $listDepth++;
                            break;
                        case 'list-item':
                            if ($md !== '' && substr($md, -1) !== "\n") {
                                $md .= "\n";
                            }
                            $inListItem = true;
                            $indent = str_repeat('  ', max(0, $listDepth - 1));
                            $md .= $indent . '- ';
                            break;
                    }
                    break;

                case XMLReader::END_ELEMENT:
                    switch ($reader->name) {
                        case 'bold':
                            $md .= '*';
                            break;
                        case 'italic':
                            $md .= '_';
                            break;
                        case 'strikethrough':
                            $md .= '~';
                            break;
                        case 'highlight':
                            $md .= '==';
                            break;
                        case 'monospace':
                            $md .= '`';
                            break;
                        case 'list':
                            $listDepth = max(0, $listDepth - 1);
                            if ($listDepth === 0 && substr($md, -1) !== "\n") {
                                $md .= "\n";
                            }
                            break;
                        case 'list-item':
                            $inListItem = false;
                            if (substr($md, -1) !== "\n") {
                                $md .= "\n";
                            }
                            break;
                    }
                    break;

                case XMLReader::TEXT:
                case XMLReader::SIGNIFICANT_WHITESPACE:
                    $text = $reader->value;
                    if ($inListItem) {
                        $text = rtrim($text, "\r\n");
                    }
                    $md .= $text;
                    break;
            }
        }

        return $md;
    }

    /**
     * Convert Markdown text to Tomboy inner XML and auto-link note titles.
     *
     * @param string $markdown      Plain-text / Markdown buffer (Line 1 = title)
     * @param array  $allNoteTitles Plain-text titles of all user notes
     *
     * @return array ['title' => string (HTML-escaped), 'xml' => string (Tomboy inner XML)]
     * @throws Exception If generated XML is invalid
     */
    public function toTomboyXml($markdown, array $allNoteTitles = array())
    {
        $markdown = str_replace("\r\n", "\n", (string) $markdown);
        $lines = explode("\n", $markdown);

        $rawTitle = trim($lines[0]);
        if ($rawTitle === '') {
            $rawTitle = 'Untitled Note';
            $lines[0] = $rawTitle;
        }

        // Exclude self title from auto-linking
        $linkTitles = array();
        foreach ($allNoteTitles as $t) {
            $t = trim((string) $t);
            if ($t !== '' && mb_strtolower($t, 'UTF-8') !== mb_strtolower($rawTitle, 'UTF-8')) {
                $linkTitles[] = $t;
            }
        }
        // Longest titles first so multi-word titles match before substrings
        usort($linkTitles, function ($a, $b) {
            return mb_strlen($b, 'UTF-8') - mb_strlen($a, 'UTF-8');
        });
        $linkTitles = array_values(array_unique($linkTitles));

        $xmlLines = array();
        $inList = false;

        $xmlLines = array();
        $listStack = array(); // stack of indent widths

        foreach ($lines as $idx => $line) {
            if ($idx === 0) {
                $xmlLines[] = $this->escapeXml($rawTitle);
                continue;
            }

            if (preg_match('/^(\s*)-\s+(.*)$/', $line, $m)) {
                $indent = strlen($m[1]);
                $itemXml = $this->convertInline($m[2], $linkTitles);

                if (empty($listStack)) {
                    $xmlLines[] = '<list>';
                    $listStack[] = $indent;
                    $xmlLines[] = '<list-item dir="ltr">' . $itemXml;
                } elseif ($indent > end($listStack)) {
                    // Open nested <list> inside previous open <list-item>
                    $xmlLines[] = '<list>';
                    $listStack[] = $indent;
                    $xmlLines[] = '<list-item dir="ltr">' . $itemXml;
                } else {
                    // Close previous <list-item> and any deeper nested <list>s
                    $xmlLines[] = '</list-item>';
                    while (count($listStack) > 1 && $indent < end($listStack)) {
                        array_pop($listStack);
                        $xmlLines[] = '</list></list-item>';
                    }
                    $xmlLines[] = '<list-item dir="ltr">' . $itemXml;
                }
            } else {
                while (!empty($listStack)) {
                    array_pop($listStack);
                    $xmlLines[] = '</list-item></list>';
                }
                $xmlLines[] = $this->convertInline($line, $linkTitles);
            }
        }

        while (!empty($listStack)) {
            array_pop($listStack);
            $xmlLines[] = '</list-item></list>';
        }

        $xml = '';
        $count = count($xmlLines);
        for ($i = 0; $i < $count; $i++) {
            $curr = $xmlLines[$i];
            $xml .= $curr;
            if ($i < $count - 1) {
                $next = $xmlLines[$i + 1];
                $currIsOpenList = ($curr === '<list>' || strpos($curr, '<list-item ') === 0 || $curr === '</list-item>');
                $nextIsCloseList = ($next === '</list-item>' || $next === '</list-item></list>' || $next === '</list></list-item>');
                if (!$currIsOpenList && !$nextIsCloseList) {
                    $xml .= "\n";
                }
            }
        }

        $wrapped = '<?xml version="1.0" encoding="utf-8"?>'
            . '<content xmlns:size="size" xmlns:link="link">'
            . $xml
            . '</content>';

        $prev = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $valid = $doc->loadXML($wrapped);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$valid) {
            throw new Exception('Generated Tomboy XML failed validation.');
        }

        return array(
            'title' => htmlspecialchars($rawTitle, ENT_QUOTES | ENT_XML1, 'UTF-8'),
            'xml'   => $xml,
        );
    }

    protected function convertInline($text, array $linkTitles)
    {
        if ($text === '') {
            return '';
        }

        $pattern = '/(`[^`\n]+`|==[^=\n]+==|\*[^\*\n]+\*|_[^_\n]+_|~[^~\n]+~)/u';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        $out = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '`' && substr($part, -1) === '`' && strlen($part) > 2) {
                $out .= '<monospace>' . $this->escapeXml(substr($part, 1, -1)) . '</monospace>';
            } elseif (substr($part, 0, 2) === '==' && substr($part, -2) === '==' && strlen($part) > 4) {
                $out .= '<highlight>' . $this->convertInline(substr($part, 2, -2), $linkTitles) . '</highlight>';
            } elseif ($part[0] === '*' && substr($part, -1) === '*' && strlen($part) > 2) {
                $out .= '<bold>' . $this->convertInline(substr($part, 1, -1), $linkTitles) . '</bold>';
            } elseif ($part[0] === '_' && substr($part, -1) === '_' && strlen($part) > 2) {
                $out .= '<italic>' . $this->convertInline(substr($part, 1, -1), $linkTitles) . '</italic>';
            } elseif ($part[0] === '~' && substr($part, -1) === '~' && strlen($part) > 2) {
                $out .= '<strikethrough>' . $this->convertInline(substr($part, 1, -1), $linkTitles) . '</strikethrough>';
            } else {
                $out .= $this->autoLinkPlainText($part, $linkTitles);
            }
        }

        return $out;
    }

    protected function autoLinkPlainText($plainText, array $linkTitles)
    {
        if ($plainText === '' || empty($linkTitles)) {
            return $this->escapeXml($plainText);
        }

        $escapedPatterns = array();
        $canonicalMap = array();
        foreach ($linkTitles as $title) {
            $escapedPatterns[] = preg_quote($title, '/');
            $canonicalMap[mb_strtolower($title, 'UTF-8')] = $title;
        }

        $regex = '/(?<![\p{L}\p{N}_])(' . implode('|', $escapedPatterns) . ')(?![\p{L}\p{N}_])/iu';
        $segments = preg_split($regex, $plainText, -1, PREG_SPLIT_DELIM_CAPTURE);

        $out = '';
        foreach ($segments as $idx => $seg) {
            if ($seg === '') {
                continue;
            }
            if ($idx % 2 === 1) {
                $key = mb_strtolower($seg, 'UTF-8');
                $canonical = isset($canonicalMap[$key]) ? $canonicalMap[$key] : $seg;
                $out .= '<link:internal>' . $this->escapeXml($canonical) . '</link:internal>';
            } else {
                $out .= $this->escapeXml($seg);
            }
        }

        return $out;
    }

    protected function escapeXml($str)
    {
        return htmlspecialchars($str, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
