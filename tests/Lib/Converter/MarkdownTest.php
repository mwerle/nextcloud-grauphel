<?php
require_once __DIR__ . '/../../../lib/Converter/Base.php';
require_once __DIR__ . '/../../../lib/Converter/Exception.php';
require_once __DIR__ . '/../../../lib/Converter/Markdown.php';

class Lib_Converter_MarkdownTest extends \PHPUnit\Framework\TestCase
{
    public function testFromTomboyXml()
    {
        $xml = "My Title\n\n"
            . "Normal <bold>bold</bold> <italic>italic</italic> "
            . "<strikethrough>strike</strikethrough> <highlight>hi</highlight> "
            . "<monospace>code</monospace> <link:internal>Other Note</link:internal>\n"
            . "<list><list-item dir=\"ltr\">one</list-item>"
            . "<list-item dir=\"ltr\">two<list><list-item dir=\"ltr\">sub</list-item></list></list-item></list>";

        $converter = new \OCA\Grauphel\Converter\Markdown();
        $expected = "My Title\n\n"
            . "Normal *bold* _italic_ ~strike~ ==hi== `code` Other Note\n"
            . "- one\n"
            . "- two\n"
            . "  - sub\n";

        $this->assertEquals($expected, $converter->fromTomboyXml($xml));
    }

    public function testToTomboyXmlAndAutoLink()
    {
        $md = "My Note\n\n"
            . "Check Shopping List and My Note and *bold* _italic_ ~strike~ ==hi== `code`.\n"
            . "- item 1\n"
            . "  - sub item\n"
            . "- item 2";

        $converter = new \OCA\Grauphel\Converter\Markdown();
        $res = $converter->toTomboyXml($md, array('Shopping List', 'My Note', 'List'));

        $this->assertEquals('My Note', $res['title']);
        $expectedXml = "My Note\n\n"
            . "Check <link:internal>Shopping List</link:internal> and My Note and "
            . "<bold>bold</bold> <italic>italic</italic> <strikethrough>strike</strikethrough> "
            . "<highlight>hi</highlight> <monospace>code</monospace>.\n"
            . "<list><list-item dir=\"ltr\">item 1<list><list-item dir=\"ltr\">sub item</list-item></list></list-item>\n"
            . "<list-item dir=\"ltr\">item 2</list-item></list>";
        $this->assertEquals($expectedXml, $res['xml']);
    }

    public function testXssEscaping()
    {
        $md = "Title <script>alert(1)</script>\n\nBody & <img src=x onerror=alert(1)>";
        $converter = new \OCA\Grauphel\Converter\Markdown();
        $res = $converter->toTomboyXml($md, array());

        $this->assertStringNotContainsString('<script>', $res['title']);
        $this->assertStringNotContainsString('<script>', $res['xml']);
        $this->assertStringNotContainsString('<img', $res['xml']);
        $this->assertStringContainsString('&lt;script&gt;', $res['title']);
        $this->assertStringContainsString('&amp; &lt;img', $res['xml']);
    }

    public function testEmptyTitleFallback()
    {
        $converter = new \OCA\Grauphel\Converter\Markdown();
        $res = $converter->toTomboyXml("\n\nBody text", array());

        $this->assertEquals('Untitled Note', $res['title']);
        $this->assertEquals("Untitled Note\n\nBody text", $res['xml']);
    }
}
