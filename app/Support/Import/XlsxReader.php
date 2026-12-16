<?php

namespace App\Support\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the cell values of an .xlsx workbook (an Excel / Google Sheets export) without any
 * extra package: the file is a zip of XML parts. Formulas, styles and images are ignored.
 */
final class XlsxReader
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<string, array<int, array<string, string>>> sheet name => rows (row number => column letter => value)
     */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open {$path} as an .xlsx file.");
        }

        try {
            $strings = self::sharedStrings($zip);
            $targets = self::sheetTargets($zip);

            $sheets = [];
            foreach ($targets as $name => $target) {
                $xml = $zip->getFromName($target);
                $sheets[$name] = $xml === false ? [] : self::rows(self::xml($xml), $strings);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /** @return array<int, string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $strings = [];
        foreach (self::xml($xml)->children(self::NS)->si as $si) {
            $strings[] = self::text($si);
        }

        return $strings;
    }

    /** @return array<string, string> sheet name => path inside the zip, in workbook order */
    private static function sheetTargets(ZipArchive $zip): array
    {
        $rels = [];
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml !== false) {
            foreach (self::xml($relsXml)->children('http://schemas.openxmlformats.org/package/2006/relationships')->Relationship as $rel) {
                $target = ltrim((string) self::attr($rel, 'Target'), '/');
                $rels[(string) self::attr($rel, 'Id')] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        $targets = [];
        $workbook = self::xml((string) $zip->getFromName('xl/workbook.xml'));
        foreach ($workbook->children(self::NS)->sheets->sheet as $sheet) {
            $id = (string) $sheet->attributes(self::REL_NS)['id'];
            $targets[(string) self::attr($sheet, 'name')] = $rels[$id] ?? 'xl/worksheets/sheet'.(count($targets) + 1).'.xml';
        }

        return $targets;
    }

    /**
     * @param  array<int, string>  $strings
     * @return array<int, array<string, string>>
     */
    private static function rows(SimpleXMLElement $sheet, array $strings): array
    {
        $rows = [];
        foreach ($sheet->children(self::NS)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->children(self::NS)->c as $cell) {
                $column = preg_replace('/\d+/', '', (string) self::attr($cell, 'r'));
                $type = (string) self::attr($cell, 't');
                $value = match ($type) {
                    's' => $strings[(int) $cell->children(self::NS)->v] ?? '',
                    'inlineStr' => self::text($cell->children(self::NS)->is),
                    default => (string) $cell->children(self::NS)->v,
                };

                if (trim($value) !== '') {
                    $cells[$column] = $value;
                }
            }

            if ($cells !== []) {
                $rows[(int) self::attr($row, 'r')] = $cells;
            }
        }

        return $rows;
    }

    /** Un-prefixed attributes must be read through attributes() once a namespace was selected. */
    private static function attr(SimpleXMLElement $node, string $name): string
    {
        return (string) ($node->attributes()[$name] ?? '');
    }

    private static function text(SimpleXMLElement $node): string
    {
        $text = '';
        foreach ($node->xpath('.//*[local-name()="t"]') ?: [] as $t) {
            $text .= (string) $t;
        }

        return $text;
    }

    private static function xml(string $xml): SimpleXMLElement
    {
        $element = simplexml_load_string($xml, options: LIBXML_NONET);
        if ($element === false) {
            throw new RuntimeException('The workbook contains invalid XML.');
        }

        return $element;
    }
}
