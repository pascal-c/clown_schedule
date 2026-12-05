<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PlayDate;
use IntlDateFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PlayDateExporter
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function export(array $playDates): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setCellValue('A1', 'Hello World !');

        $this->addHeaderRow($worksheet);
        foreach($playDates as $i => $playDate) {
            $this->addPlayDate($worksheet, $playDate, $i+2);
        }
        $this->formatCells($worksheet);
        return $spreadsheet;
    }

    private function addHeaderRow(Worksheet $worksheet): void
    {
        $worksheet->setCellValue('A1', $this->translator->trans('Spielort'));
        $worksheet->setCellValue('B1', $this->translator->trans('Titel'));
        $worksheet->setCellValue('C1', $this->translator->trans('Datum'));
        $worksheet->setCellValue('D1', $this->translator->trans('Tageszeit'));
        $worksheet->setCellValue('E1', $this->translator->trans('Spielzeit (von)'));
        $worksheet->setCellValue('F1', $this->translator->trans('Spielzeit (bis)'));
    }

    private function addPlayDate(Worksheet $worksheet, PlayDate $playDate, int $index): void
    {
        $worksheet->setCellValue('A' . $index, $playDate->getName());
        $worksheet->setCellValue('B' . $index, $playDate->getTitle());
        $worksheet->setCellValue('C' . $index, Date::PHPToExcel($playDate->getDate()));
        $worksheet->setCellValue('D' . $index, $this->translator->trans($playDate->getDaytime()));
        $worksheet->setCellValue('E' . $index, $playDate->getPlayTimeFrom()?->format('H:i'));
        $worksheet->setCellValue('F' . $index, $playDate->getPlayTimeTo()?->format('H:i'));
    }

    private function formatCells(Worksheet $worksheet): void
    {
        // format date
        $worksheet->getStyle('C2:C9999')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);

        // format time
        #$worksheet->getStyle('E2:E9999')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_TIME1);
        #$worksheet->getStyle('F2:F9999')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_TIME1);
    }
}
