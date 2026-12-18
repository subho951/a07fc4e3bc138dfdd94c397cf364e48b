<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class PointsWorkbook
{
    private const XML = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006';
    private const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    private const SHEETS = [
        'Members' => ['Member ID' => 15, 'Member name' => 38, 'Core' => 32, 'Status' => 15, 'Points' => 15],
        'Cores' => ['Core ID' => 15, 'Core name' => 38, 'Status' => 15, 'Points' => 15],
    ];

    public function create(string $asOf, array $data): string
    {
        $zip = new ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'points-');
        if (!$path) {
            throw new RuntimeException('Cannot create report file.');
        }

        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open workbook.');
            }
            $rel = self::REL;
            $package = self::PACKAGE;
            $mime = self::MIME;
            $xml = self::XML;
            $parts = [
                '_rels/.rels' => "<Relationships xmlns=\"$package/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
                'xl/styles.xml' => $this->styles(),
            ];
            $types = "<Types xmlns=\"$package/content-types\">"
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$mime}sheet.main+xml\"/>"
                ."<Override PartName=\"/xl/styles.xml\" ContentType=\"{$mime}styles+xml\"/>";
            $relationships = "<Relationships xmlns=\"$package/relationships\"><Relationship Id=\"styles\" Type=\"$rel/styles\" Target=\"styles.xml\"/>";
            $book = "<workbook xmlns=\"$xml\" xmlns:r=\"$rel\"><sheets>";
            $id = 0;
            foreach (self::SHEETS as $name => $columns) {
                $id++;
                $file = "worksheets/sheet$id.xml";
                $types .= "<Override PartName=\"/xl/$file\" ContentType=\"{$mime}worksheet+xml\"/>";
                $relationships .= "<Relationship Id=\"rId$id\" Type=\"$rel/worksheet\" Target=\"$file\"/>";
                $book .= "<sheet name=\"$name\" sheetId=\"$id\" r:id=\"rId$id\"/>";
                $parts["xl/$file"] = $this->sheet("$name | Points as of $asOf", $columns, $data[$name]);
            }
            $parts['[Content_Types].xml'] = $types.'</Types>';
            $parts['xl/_rels/workbook.xml.rels'] = $relationships.'</Relationships>';
            $parts['xl/workbook.xml'] = $book.'</sheets></workbook>';
            foreach ($parts as $file => $content) {
                if (!$zip->addFromString($file, $content)) {
                    throw new RuntimeException("Cannot write $file.");
                }
            }
            if (!$zip->close()) {
                throw new RuntimeException('Cannot save points report.');
            }
            return $path;
        } catch (\Throwable $error) {
            unset($zip);
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }

    private function sheet(string $title, array $columns, iterable $rows): string
    {
        $last = chr(64 + count($columns));
        $sheet = '<worksheet xmlns="'.self::XML.'"><sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews><cols>';
        foreach (array_values($columns) as $index => $width) {
            $col = $index + 1;
            $sheet .= "<col min=\"$col\" max=\"$col\" width=\"$width\" customWidth=\"1\"/>";
        }
        $sheet .= '</cols><sheetData>'.$this->row(1, [$title]).$this->row(2, array_keys($columns));
        $number = 2;
        foreach ($rows as $row) {
            $sheet .= $this->row(++$number, $row);
        }
        return $sheet."</sheetData><autoFilter ref=\"A2:$last$number\"/>"
            ."<mergeCells count=\"1\"><mergeCell ref=\"A1:{$last}1\"/></mergeCells></worksheet>";
    }

    private function row(int $number, array $values): string
    {
        $style = $number <= 2 ? 1 : 0;
        $row = "<row r=\"$number\" ht=\"21\" customHeight=\"1\">";
        foreach ($values as $index => $value) {
            $ref = chr(65 + $index).$number;
            if (is_int($value)) {
                $row .= "<c r=\"$ref\"><v>$value</v></c>";
            } else {
                // Inline strings keep names beginning with "=" literal in Excel.
                $text = htmlspecialchars($value, ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
                $row .= "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t>$text</t></is></c>";
            }
        }
        return $row.'</row>';
    }

    private function styles(): string
    {
        return '<styleSheet xmlns="'.self::XML.'">
            <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>
            <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>
            <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>
            <fill><patternFill patternType="solid"><fgColor rgb="FF175849"/><bgColor indexed="64"/></patternFill></fill></fills>
            <borders count="1"><border/></borders>
            <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
            <cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
            <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>
            <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
        </styleSheet>';
    }
}
