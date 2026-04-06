<?php

namespace App\Cargolist;

use Illuminate\Support\Facades\Storage;
use App\Boxtribute\BoxtributePaginationInput;
use App\Boxtribute\Repositories\LocationRepository;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class OdsExporter
{
    private $contentOfCargoList = [];
    private $count = [];
    private $maxPalletNr = 0;

    public function __construct(private readonly LocationRepository $locRep)
    {
    }

    /**
     * Generate ODS file from Boxtribute shipment data
     *
     * @param int $boxtributeShipmentId
     * @return Spreadsheet PhpSpreadsheet object ready to be written
     */
    public function generateOdsFile(int $boxtributeShipmentId): Spreadsheet
    {
        $this->contentOfCargoList = [];
        $this->count = array_fill(0, 40, 0);
        $this->maxPalletNr = 0;

        $resultLocationQuery = $this->locRep->getDataInLocation($boxtributeShipmentId, (new BoxtributePaginationInput(50)));
        $boxesArray = $resultLocationQuery['elements'];
        $pattern = "/VP[0-9]{1,2}/";

        // Fetch and process all boxes
        while (true) {
            foreach ($boxesArray as $boxes) {
                $hasPalletTag = false;
                foreach ($boxes['tags'] as $tags) {
                    if (preg_match($pattern, $tags['name']) == 1) {
                        $sheetTitle = $tags['name'];
                        $palletNr = intval(preg_replace("/VP/", "", $tags['name']));
                        $this->maxPalletNr = max($palletNr, $this->maxPalletNr);
                        $hasPalletTag = true;

                        // Unify notation for weight in comments field
                        $weight = $this->getWeightFromComment($boxes['comment']);
                        $extendedProductInfo = $this->getInformationFromComment($boxes['comment']);
                        $newRow = [
                            $boxes['id'],
                            $boxes['product']['name'] . $extendedProductInfo,
                            $boxes['product']['gender'],
                            $boxes['size']['label'],
                            $boxes['numberOfItems'],
                            $weight
                        ];

                        $this->contentOfCargoList[$sheetTitle][] = $newRow;
                        $this->count[$palletNr]++;
                    }
                }
                if (!$hasPalletTag) {
                   // echo "Box ist keiner Palette zugeordnet!";
                }
            }

            $hasNextPage = $resultLocationQuery['pageInfo']['hasNextPage'];
            if (!$hasNextPage) break;

            $resultLocationQuery = $this->locRep->getDataInLocation(
                $boxtributeShipmentId,
                new BoxtributePaginationInput(50, $resultLocationQuery['pageInfo']['endCursor'])
            );
            $boxesArray = $resultLocationQuery['elements'];
        }

        return $this->buildOdsFile();
    }

    /**
     * Build ODS file with pallet sheets
     *
     * @return Spreadsheet
     */
    private function buildOdsFile(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0); // Remove default sheet

        for ($i = 1; $i <= $this->maxPalletNr; $i++) {
            $sheetName = "VP" . $i;
            $palletNr = intval(preg_replace("/VP/", "", $sheetName));

            // Skip if no data for this pallet
            if (!isset($this->contentOfCargoList[$sheetName])) {
                continue;
            }

            $worksheet = new Worksheet($spreadsheet, $sheetName);
            $spreadsheet->addSheet($worksheet);

            // Add header and data
            $this->populateSheet($worksheet, $sheetName, $palletNr);
        }

        // Add delivery note sheet
        $this->addDeliveryNoteSheet($spreadsheet);

        return $spreadsheet;
    }

    /**
     * Populate a sheet with pallet data
     *
     * @param Worksheet $worksheet
     * @param string $sheetName
     * @param int $palletNr
     * @return void
     */
    private function populateSheet(Worksheet $worksheet, string $sheetName, int $palletNr): void
    {
        // Set column widths
        $worksheet->getColumnDimension('A')->setWidth(12);
        $worksheet->getColumnDimension('B')->setWidth(25);
        $worksheet->getColumnDimension('C')->setWidth(12);
        $worksheet->getColumnDimension('D')->setWidth(12);
        $worksheet->getColumnDimension('E')->setWidth(10);
        $worksheet->getColumnDimension('F')->setWidth(12);

        $row = 1;

        // Header row
        $worksheet->setCellValue('A' . $row, 'pallet ' . $palletNr);
        $worksheet->setCellValue('E' . $row, 'Total weight:');

        // Format header
        $this->styleHeaderRow($worksheet, $row);
        $row++;

        // Column titles
        $worksheet->setCellValue('A' . $row, 'BoxNumber');
        $worksheet->setCellValue('B' . $row, 'Item');
        $worksheet->setCellValue('C' . $row, 'Gender');
        $worksheet->setCellValue('D' . $row, 'Size');
        $worksheet->setCellValue('E' . $row, 'Number');
        $worksheet->setCellValue('F' . $row, 'Weight');

        $this->styleColumnTitles($worksheet, $row);
        $row++;

        // Data rows
        $dataStartRow = $row;
        foreach ($this->contentOfCargoList[$sheetName] as $boxData) {
            $worksheet->setCellValue('A' . $row, $boxData[0]);
            $worksheet->setCellValue('B' . $row, $boxData[1]);
            $worksheet->setCellValue('C' . $row, $boxData[2]);
            $worksheet->setCellValue('D' . $row, $boxData[3]);
            $worksheet->setCellValue('E' . $row, $boxData[4]);
            $worksheet->setCellValue('F' . $row, floatval(str_replace(',', '.', $boxData[5])));

            // Apply data row styling
            $this->styleDataRow($worksheet, $row);
            $row++;
        }

        // Total row
        $worksheet->setCellValue('A' . $row, 'Sum');
        $worksheet->setCellValue('E' . $row, '=SUM(E' . $dataStartRow . ':E' . ($row - 1) . ')');
        $worksheet->setCellValue('F' . $row, '=SUM(F' . $dataStartRow . ':F' . ($row - 1) . ')');

        $this->styleTotalRow($worksheet, $row);

        // Format number columns
        $worksheet->getStyle('E:E')->getNumberFormat()->setFormatCode('0');
        $worksheet->getStyle('F:F')->getNumberFormat()->setFormatCode('0.00');
    }

    /**
     * Add delivery note sheet to workbook
     *
     * @param Spreadsheet $spreadsheet
     * @return void
     */
    private function addDeliveryNoteSheet(Spreadsheet $spreadsheet): void
    {
        $worksheet = new Worksheet($spreadsheet, 'DeliveryNote');
        $spreadsheet->addSheet($worksheet);

        // Set column widths
        $worksheet->getColumnDimension('A')->setWidth(20);
        $worksheet->getColumnDimension('B')->setWidth(12);
        $worksheet->getColumnDimension('C')->setWidth(12);
        $worksheet->getColumnDimension('D')->setWidth(12);
        $worksheet->getColumnDimension('E')->setWidth(15);
        $worksheet->getColumnDimension('F')->setWidth(12);

        $row = 1;

        // Title
        $worksheet->setCellValue('A' . $row, 'DELIVERY NOTE');
        $worksheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(14);
        $row += 2;

        // Headers
        $worksheet->setCellValue('A' . $row, 'Pallet');
        $worksheet->setCellValue('E' . $row, 'Total Weight');
        $worksheet->setCellValue('F' . $row, 'Box Count');

        $this->styleColumnTitles($worksheet, $row);
        $row++;

        // Data rows
        $dataStartRow = $row;
        $totalWeight = 0;
        $totalBoxes = 0;

        foreach ($this->contentOfCargoList as $palletName => $items) {
            $palletNr = intval(preg_replace("/VP/", "", $palletName));
            $weight = $this->calculateTotalWeight($items);
            $boxCount = count($items);

            $worksheet->setCellValue('A' . $row, $palletName);
            $worksheet->setCellValue('E' . $row, floatval(str_replace(',', '.', $weight)));
            $worksheet->setCellValue('F' . $row, $boxCount);

            $this->styleDataRow($worksheet, $row);
            $row++;

            $totalWeight += floatval(str_replace(',', '.', $weight));
            $totalBoxes += $boxCount;
        }

        $row++;

        // Total row
        $worksheet->setCellValue('A' . $row, 'TOTAL');
        $worksheet->setCellValue('E' . $row, $totalWeight);
        $worksheet->setCellValue('F' . $row, $totalBoxes);

        $this->styleTotalRow($worksheet, $row);

        // Format number columns
        $worksheet->getStyle('E:E')->getNumberFormat()->setFormatCode('0.00');
        $worksheet->getStyle('F:F')->getNumberFormat()->setFormatCode('0');
    }

    /**
     * Style header row
     *
     * @param Worksheet $worksheet
     * @param int $row
     * @return void
     */
    private function styleHeaderRow(Worksheet $worksheet, int $row): void
    {
        $cellRange = 'A' . $row . ':F' . $row;
        $worksheet->getStyle($cellRange)->getFont()->setBold(true)->setSize(12);
    }

    /**
     * Style column title row
     *
     * @param Worksheet $worksheet
     * @param int $row
     * @return void
     */
    private function styleColumnTitles(Worksheet $worksheet, int $row): void
    {
        $cellRange = 'A' . $row . ':F' . $row;
        $style = $worksheet->getStyle($cellRange);

        $style->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF366092');
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        // Add borders
        $borderStyle = Border::BORDER_THIN;
        $style->getBorders()->getLeft()->setBorderStyle($borderStyle);
        $style->getBorders()->getRight()->setBorderStyle($borderStyle);
        $style->getBorders()->getTop()->setBorderStyle($borderStyle);
        $style->getBorders()->getBottom()->setBorderStyle($borderStyle);
    }

    /**
     * Style data row
     *
     * @param Worksheet $worksheet
     * @param int $row
     * @return void
     */
    private function styleDataRow(Worksheet $worksheet, int $row): void
    {
        $cellRange = 'A' . $row . ':F' . $row;
        $style = $worksheet->getStyle($cellRange);

        $borderStyle = Border::BORDER_THIN;
        $style->getBorders()->getLeft()->setBorderStyle($borderStyle);
        $style->getBorders()->getRight()->setBorderStyle($borderStyle);
        $style->getBorders()->getTop()->setBorderStyle($borderStyle);
        $style->getBorders()->getBottom()->setBorderStyle($borderStyle);

        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /**
     * Style total row
     *
     * @param Worksheet $worksheet
     * @param int $row
     * @return void
     */
    private function styleTotalRow(Worksheet $worksheet, int $row): void
    {
        $cellRange = 'A' . $row . ':F' . $row;
        $style = $worksheet->getStyle($cellRange);

        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFCC00');

        $borderStyle = Border::BORDER_MEDIUM;
        $style->getBorders()->getLeft()->setBorderStyle($borderStyle);
        $style->getBorders()->getRight()->setBorderStyle($borderStyle);
        $style->getBorders()->getTop()->setBorderStyle($borderStyle);
        $style->getBorders()->getBottom()->setBorderStyle($borderStyle);

        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /**
     * Calculate total weight from weight column
     *
     * @param array $rows
     * @return string Total weight formatted with comma
     */
    private function calculateTotalWeight(array $rows): string
    {
        $totalWeight = 0;
        foreach ($rows as $row) {
            $weight = str_replace(',', '.', $row[5]);
            $totalWeight += floatval($weight);
        }
        return number_format($totalWeight, 2, ',', '');
    }

    /**
     * Save ODS file to storage
     *
     * @param Spreadsheet $spreadsheet
     * @param string $filename
     * @param string $folderPath
     * @return string Path to saved file
     */
    public function saveToStorage(Spreadsheet $spreadsheet, string $filename = 'cargo_list', string $folderPath = 'odsexports'): string
    {
        // Create folder if it doesn't exist
        if (!Storage::exists($folderPath)) {
            Storage::makeDirectory($folderPath);
        }

        // Generate filename with timestamp
        $filename = $filename . '_' . date('Ymd_His') . '.ods';
        $filepath = $folderPath . '/' . $filename;

        // Write to temporary file first
        $tempPath = storage_path('app/' . $folderPath . '/' . $filename);
        $writer = new Ods($spreadsheet);
        $writer->save($tempPath);

        return $filepath;
    }

    /**
     * Get ODS file as download response
     *
     * @param Spreadsheet $spreadsheet
     * @param string $filename
     * @return string Binary content of ODS file
     */
    public function getOdsAsDownload(Spreadsheet $spreadsheet, string $filename = 'cargo_list'): string
    {
        $writer = new Ods($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return $content;
    }

    private function getWeightFromComment(string $comment): string
    {
        $weightPattern = "/[0-9]{1,}(,|\.)?([0-9]{1,})?/";
        preg_match($weightPattern, $comment, $matches);

        if (count($matches) < 1) {
            return "0";
        }
        return str_replace(".", ",", $matches[0]);
    }

    private function getInformationFromComment(string $comment): string
    {
        $weightPattern = "/[0-9]{1,}(,|\.)?([0-9]{1,})?/";
        preg_match($weightPattern, $comment, $matches);
        $information = $comment;
        if ($matches) {
            $information = str_replace($matches[0], "", $comment);
        }
        $information = trim(str_ireplace("kg", "", $information));
        if (strlen($information) > 0) {
            return " (" . $information . ")";
        } else {
            return "";
        }
    }
}
