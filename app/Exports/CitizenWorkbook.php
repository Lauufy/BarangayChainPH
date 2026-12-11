<?php

namespace App\Exports;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use XMLWriter;
use ZipArchive;

class CitizenWorkbook
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const PARTS = [
        '[Content_Types].xml' => <<<'XML'
            <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                <Default Extension="xml" ContentType="application/xml"/>
                <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
            </Types>
            XML,
        '_rels/.rels' => <<<'XML'
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
            </Relationships>
            XML,
        'xl/workbook.xml' => <<<'XML'
            <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                <bookViews><workbookView/></bookViews>
                <sheets><sheet name="Citizen and Roles" sheetId="1" r:id="rId1"/></sheets>
            </workbook>
            XML,
        'xl/_rels/workbook.xml.rels' => <<<'XML'
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
            </Relationships>
            XML,
    ];

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|null>>  $rows
     */
    public function write(array $headings, iterable $rows, string $sheetName = 'Citizen and Roles'): string
    {
        if (! class_exists(ZipArchive::class) || ! class_exists(XMLWriter::class)) {
            throw ValidationException::withMessages(['format' => 'Excel export is unavailable on this server. Choose another file format.']);
        }

        $directory = storage_path('app/private');
        File::ensureDirectoryExists($directory);
        $sheetPath = tempnam($directory, 'citizen-sheet-');

        if ($sheetPath === false) {
            throw new RuntimeException('Unable to create a temporary worksheet.');
        }

        $workbookPath = false;

        try {
            $this->writeSheet($sheetPath, $headings, $rows);
            $workbookPath = tempnam($directory, 'citizen-workbook-');

            if ($workbookPath === false) {
                throw new RuntimeException('Unable to create a temporary workbook.');
            }

            $archive = new ZipArchive;
            if ($archive->open($workbookPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the workbook archive.');
            }

            try {
                foreach (self::PARTS as $name => $contents) {
                    if ($name === 'xl/workbook.xml') {
                        $contents = str_replace('name="Citizen and Roles"', 'name="'.htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8').'"', $contents);
                    }
                    if (! $archive->addFromString($name, $contents)) {
                        throw new RuntimeException('Unable to write the workbook archive.');
                    }
                }

                if (! $archive->addFile($sheetPath, 'xl/worksheets/sheet1.xml')) {
                    throw new RuntimeException('Unable to add the worksheet to the workbook.');
                }
            } catch (Throwable $exception) {
                $archive->unchangeAll();
                $archive->close();

                throw $exception;
            }

            if (! $archive->close()) {
                throw new RuntimeException('Unable to finish the workbook archive.');
            }

            return $workbookPath;
        } catch (Throwable $exception) {
            if ($workbookPath !== false) {
                File::delete($workbookPath);
            }

            throw $exception;
        } finally {
            File::delete($sheetPath);
        }
    }

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|null>>  $rows
     */
    private function writeSheet(string $path, array $headings, iterable $rows): void
    {
        $sheet = new XMLWriter;
        if (! $sheet->openUri($path)) {
            throw new RuntimeException('Unable to open the worksheet.');
        }

        $sheet->startDocument('1.0', 'UTF-8');
        $sheet->startElement('worksheet');
        $sheet->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $sheet->writeRaw(<<<'XML'
            <sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>
            <cols>
                <col min="1" max="1" width="27" customWidth="1"/>
                <col min="2" max="2" width="32" customWidth="1"/>
                <col min="3" max="3" width="40" customWidth="1"/>
                <col min="4" max="4" width="18" customWidth="1"/>
                <col min="5" max="5" width="28" customWidth="1"/>
                <col min="6" max="6" width="23" customWidth="1"/>
            </cols>
            XML);
        $sheet->startElement('sheetData');
        $this->writeRow($sheet, $headings);
        $rowNumber = 1;

        foreach ($rows as $row) {
            if (++$rowNumber > 1_048_576) {
                throw ValidationException::withMessages(['scope' => 'This export exceeds Excel’s row limit. Narrow the date range or choose fewer datasets.']);
            }

            $this->writeRow($sheet, $row);
        }

        if (! $sheet->endDocument() || $sheet->flush() === -1) {
            throw new RuntimeException('Unable to finish the worksheet.');
        }
    }

    /** @param list<string|null> $cells */
    private function writeRow(XMLWriter $sheet, array $cells): void
    {
        $sheet->startElement('row');
        foreach ($cells as $value) {
            // Explicit text preserves phone numbers and keeps values from being read as formulas.
            $sheet->startElement('c');
            $sheet->writeAttribute('t', 'inlineStr');
            $sheet->startElement('is');
            $sheet->startElement('t');
            $sheet->writeAttribute('xml:space', 'preserve');
            $text = preg_replace('/_(x[0-9a-f]{4}_)/i', '_x005F_$1', $value ?? '');
            $sheet->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text));
            $sheet->endElement();
            $sheet->endElement();
            $sheet->endElement();
        }
        $sheet->endElement();
    }
}
