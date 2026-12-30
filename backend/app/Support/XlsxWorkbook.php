<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use ZipArchive;

class XlsxWorkbook
{
    /**
     * @param  list<array{name: string, rows: list<list<string|int|float|null>>}>  $sheets
     */
    public static function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file could not be created.',
            ]);
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes(count($sheets)));
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels(count($sheets)));
        $zip->addFromString('xl/styles.xml', self::styles());

        foreach (array_values($sheets) as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', self::sheetXml($sheet['rows']));
        }

        $zip->close();
    }

    /**
     * @return list<array{number: int, values: list<string>}>
     */
    public static function read(string $path, ?string $sheetName = null): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => 'Upload an Excel .xlsx file.',
            ]);
        }

        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbook === false || $rels === false) {
            $zip->close();
            throw ValidationException::withMessages([
                'file' => 'The Excel file could not be read.',
            ]);
        }

        $target = self::sheetTarget($workbook, $rels, $sheetName);
        $sheetXml = $zip->getFromName($target);
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet could not be read.',
            ]);
        }

        return self::parseSheet($sheetXml, $sharedXml === false ? [] : self::sharedStrings($sharedXml));
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     */
    private static function sheetXml(array $rows): string
    {
        $xml = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'];
        $xml[] = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml[] = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $xml[] = '<sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $number = $rowIndex + 1;
            $xml[] = '<row r="'.$number.'">';
            foreach (array_values($row) as $columnIndex => $value) {
                $ref = self::columnName($columnIndex).$number;
                $text = $value === null ? '' : (string) $value;
                $xml[] = '<c r="'.$ref.'" t="inlineStr"><is><t>'.self::escape($text).'</t></is></c>';
            }
            $xml[] = '</row>';
        }

        $xml[] = '</sheetData></worksheet>';

        return implode('', $xml);
    }

    /**
     * @param  list<string>  $shared
     * @return list<array{number: int, values: list<string>}>
     */
    private static function parseSheet(string $xml, array $shared): array
    {
        $sheet = simplexml_load_string($xml);
        if ($sheet === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet could not be read.',
            ]);
        }

        $sheet->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($sheet->sheetData->row ?? [] as $row) {
            $number = (int) ($row['r'] ?? 0);
            $values = [];
            foreach ($row->c ?? [] as $cell) {
                $index = self::columnIndex((string) ($cell['r'] ?? ''));
                if ($index < 0) {
                    continue;
                }
                $values[$index] = self::cellValue($cell, $shared);
            }
            if ($values === []) {
                continue;
            }
            $width = max(array_keys($values)) + 1;
            $ordered = [];
            for ($i = 0; $i < $width; $i++) {
                $ordered[] = $values[$i] ?? '';
            }
            $rows[] = ['number' => $number > 0 ? $number : count($rows) + 1, 'values' => $ordered];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $shared
     */
    private static function cellValue(\SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) ($cell['t'] ?? '');

        if ($type === 's') {
            $index = (int) (string) ($cell->v ?? '');

            return $shared[$index] ?? '';
        }

        if ($type === 'inlineStr') {
            return self::textNodes($cell->is ?? null);
        }

        if ($type === 'str' || $type === 'e') {
            return trim((string) ($cell->v ?? ''));
        }

        if ($type === 'b') {
            return ((string) ($cell->v ?? '')) === '1' ? '1' : '0';
        }

        return trim((string) ($cell->v ?? ''));
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(string $xml): array
    {
        $document = simplexml_load_string($xml);
        if ($document === false) {
            return [];
        }

        $strings = [];
        foreach ($document->si ?? [] as $item) {
            $strings[] = self::textNodes($item);
        }

        return $strings;
    }

    private static function textNodes(?\SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        if (isset($node->t)) {
            return trim((string) $node->t);
        }

        $text = '';
        foreach ($node->r ?? [] as $run) {
            $text .= (string) ($run->t ?? '');
        }

        return trim($text);
    }

    private static function sheetTarget(string $workbook, string $rels, ?string $sheetName): string
    {
        $book = simplexml_load_string($workbook);
        $relations = simplexml_load_string($rels);
        if ($book === false || $relations === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file could not be read.',
            ]);
        }

        $book->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $relations->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $sheets = $book->sheets->sheet ?? [];
        $chosen = null;
        foreach ($sheets as $sheet) {
            $name = (string) ($sheet['name'] ?? '');
            if ($sheetName === null || strcasecmp($name, $sheetName) === 0) {
                $chosen = $sheet;
                break;
            }
        }

        if ($chosen === null) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file does not contain the expected sheet.',
            ]);
        }

        $attributes = $chosen->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationId = (string) ($attributes['id'] ?? '');
        foreach ($relations->Relationship ?? [] as $relation) {
            if ((string) ($relation['Id'] ?? '') === $relationId) {
                $target = (string) ($relation['Target'] ?? '');
                $target = ltrim($target, '/');
                if (! str_starts_with($target, 'xl/')) {
                    $target = 'xl/'.$target;
                }

                return $target;
            }
        }

        throw ValidationException::withMessages([
            'file' => 'The Excel sheet could not be read.',
        ]);
    }

    private static function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private static function columnIndex(string $reference): int
    {
        if (! preg_match('/^([A-Z]+)/', strtoupper($reference), $match)) {
            return -1;
        }

        $index = 0;
        foreach (str_split($match[1]) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function contentTypes(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  list<array{name: string, rows: list<list<string|int|float|null>>}>  $sheets
     */
    private static function workbook(array $sheets): string
    {
        $entries = '';
        foreach (array_values($sheets) as $index => $sheet) {
            $entries .= '<sheet name="'.self::escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$entries.'</sheets></workbook>';
    }

    private static function workbookRels(int $sheetCount): string
    {
        $entries = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $entries .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $entries .= '<Relationship Id="rId'.($sheetCount + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$entries
            .'</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="1"><xf/></cellXfs>'
            .'</styleSheet>';
    }
}
