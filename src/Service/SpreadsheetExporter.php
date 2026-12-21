<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Clown;
use App\Entity\PlayDate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Contracts\Translation\TranslatorInterface;

class SpreadsheetExporter
{
    public function __construct(private TranslatorInterface $translator, private ConfigService $configService)
    {
    }

    public function export(array $playDates): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setCellValue('A1', 'Hello World !');

        $this->addHeaderRow($worksheet);
        foreach ($playDates as $i => $playDate) {
            $this->addPlayDate($worksheet, $playDate, index: $i + 2);
        }
        $this->formatCells($worksheet, lines: count($playDates) + 1);

        return $spreadsheet;
    }

    private function addHeaderRow(Worksheet $worksheet): void
    {
        $worksheet->setCellValue('A1', $this->translator->trans('Termintyp'));
        $worksheet->setCellValue('B1', $this->translator->trans('Status'));
        $worksheet->setCellValue('C1', $this->translator->trans('Spielort'));
        $worksheet->setCellValue('D1', $this->translator->trans('Titel'));
        $worksheet->setCellValue('E1', $this->translator->trans('Datum'));
        $worksheet->setCellValue('F1', $this->translator->trans('Tageszeit'));
        $worksheet->setCellValue('G1', $this->translator->trans('Spielzeit (von - bis)'));
        $worksheet->mergeCells('G1:H1');
        $worksheet->setCellValue('I1', $this->translator->trans('Kommentar'));
        $worksheet->setCellValue('J1', $this->translator->trans('Clowns'));
        if ($this->configService->hasFeatureInvoiceManagementClowns()) {
            $worksheet->setCellValue('K1', $this->configService->feeLabel);
        }
        if ($this->configService->hasFeatureAlternativeFee()) {
            $worksheet->setCellValue('L1', $this->configService->alternativeFeeLabel);
        }
    }

    private function addPlayDate(Worksheet $worksheet, PlayDate $playDate, int $index): void
    {
        $worksheet->setCellValue('A'.$index, $this->translator->trans($playDate->getType()->value));
        $worksheet->setCellValue('B'.$index, $this->translator->trans($playDate->getStatus()));
        $worksheet->setCellValue('C'.$index, $playDate->getName());
        $worksheet->setCellValue('D'.$index, $playDate->getTitle());
        $worksheet->setCellValue('E'.$index, Date::PHPToExcel($playDate->getDate()));
        $worksheet->setCellValue('F'.$index, $this->translator->trans($playDate->getDaytime()));
        $worksheet->setCellValue('G'.$index, $playDate->getPlayTimeFrom()?->format('H:i'));
        $worksheet->setCellValue('H'.$index, $playDate->getPlayTimeTo()?->format('H:i'));
        $worksheet->setCellValue('I'.$index, $playDate->getComment());
        $worksheet->setCellValue('J'.$index, implode(
            ', ',
            $playDate->getPlayingClowns()->map(fn (Clown $clown) => $clown->getName())->toArray(),
        ));
        if ($this->configService->hasFeatureInvoiceManagementClowns()) {
            $worksheet->setCellValue('K'.$index, $playDate->getFee()?->getFeeStandard());
        }
        if ($this->configService->hasFeatureAlternativeFee()) {
            $worksheet->setCellValue('L'.$index, $playDate->getFee()?->getFeeAlternative());
        }
    }

    private function formatCells(Worksheet $worksheet, int $lines): void
    {
        // first line bold
        $worksheet->getStyle('A1:Z1')->getFont()->setBold(true);

        // format dates
        $worksheet->getStyle('E2:E'.$lines)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);

        // format currencies
        $worksheet
                ->getStyle('K2:L'.$lines)->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_CURRENCY_EUR);


        // column widths
        $worksheet->getColumnDimension('A')->setWidth(25);
        $worksheet->getColumnDimension('I')->setWidth(15);
        $worksheet->getColumnDimension('J')->setWidth(20);
        $worksheet->getColumnDimension('G')->setWidth(10);
        $worksheet->getColumnDimension('H')->setWidth(10);
    }
}
