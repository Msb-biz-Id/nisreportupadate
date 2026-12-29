<?php

namespace App\Exports;

use App\Models\Hcm\HcmEmployee;
use App\Models\User;
use App\Services\HcmEmployeeImportService as Import;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Excel import karyawan. Dropdown diambil langsung dari Master Data HCM saat diunduh.
 */
class HcmEmployeeImportTemplate
{
    private const GROUP_COLORS = [
        'Identitas' => '3730A3',
        'Kontak' => '0F766E',
        'Media Sosial' => 'BE185D',
        'Pekerjaan' => '1D4ED8',
        'Alamat' => '4D7C0F',
        'Rekening & BPJS' => '9A3412',
        'Kontrak Awal' => '6B21A8',
        'Gaji' => '9F1239',
        'Lainnya' => '3F3F46',
    ];

    /**
     * @param  iterable<HcmEmployee>|null  $employees  bila diisi, template berisi data karyawan ini untuk diedit.
     */
    public static function build(User $user, ?iterable $employees = null): Spreadsheet
    {
        $columns = Import::columnsFor($user);
        if ($employees !== null) {
            // Kontrak & gaji karyawan lama diubah lewat profilnya, jadi tidak ikut diunduh.
            $columns = array_filter($columns, fn (array $c) => empty($c['can']));
        }
        $options = Import::options();
        $lastRow = Import::MAX_ROWS + 1;

        $book = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        $data = $book->getActiveSheet()->setTitle(Import::SHEET);
        $sample = $book->createSheet()->setTitle('Contoh');
        $guide = $book->createSheet()->setTitle('Petunjuk');
        $reference = $book->createSheet()->setTitle('Referensi');

        $ranges = self::fillReference($reference, $columns, $options);
        $keys = array_keys($columns);

        self::header($data, $columns);
        self::header($sample, $columns);

        foreach ($keys as $i => $key) {
            $column = $columns[$key];
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $type = $column['type'] ?? 'text';
            $format = match ($type) {
                'date' => 'dd/mm/yyyy',
                'money' => '#,##0',
                default => '@',
            };
            $data->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode($format);

            if ($validation = self::validation($key, $type, $column, $ranges, $keys)) {
                $data->setDataValidation("{$letter}2:{$letter}{$lastRow}", $validation);
            }

            self::writeSample($sample, "{$letter}2", $type, $format, self::sampleValue($key, $column, $options));
        }

        self::fillEmployees($data, $columns, $employees ?? []);

        $sample->setCellValue('A4', 'Sheet ini hanya contoh dan tidak ikut diimpor. Isi data Anda di sheet "' . Import::SHEET . '".');
        $sample->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('9F1239');

        self::fillGuide($guide, $columns);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private static function fillEmployees(Worksheet $sheet, array $columns, iterable $employees): void
    {
        $r = 1;
        foreach ($employees as $employee) {
            $r++;
            $c = 0;
            foreach ($columns as $key => $column) {
                $c++;
                $value = Import::display($key, data_get($employee, $key));
                if ($value === null) {
                    continue;
                }
                ($column['type'] ?? null) === 'date'
                    ? $sheet->setCellValue([$c, $r], ExcelDate::stringToExcel($value))
                    : $sheet->setCellValueExplicit([$c, $r], $value, DataType::TYPE_STRING);
            }
        }
    }

    private static function header(Worksheet $sheet, array $columns): void
    {
        $i = 0;
        foreach ($columns as $column) {
            $letter = Coordinate::stringFromColumnIndex(++$i);
            $sheet->setCellValue("{$letter}1", $column['label'] . (empty($column['required']) ? '' : ' *'));
            $sheet->getStyle("{$letter}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::GROUP_COLORS[$column['group']]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            $sheet->getColumnDimension($letter)->setWidth(match (true) {
                in_array($column['label'], ['Nama Lengkap', 'Email', 'Alamat', 'Departemen', 'Divisi', 'Catatan'], true) => 30,
                in_array($column['label'], ['RT', 'RW'], true) => 8,
                default => 20,
            });
        }
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->freezePane('B2');
    }

    /**
     * @return array<string, string> nama daftar pilihan => rentang sel
     */
    private static function fillReference(Worksheet $sheet, array $columns, array $options): array
    {
        $ranges = [];
        $c = 0;
        $write = function (string $title, array $values) use ($sheet, &$c): string {
            $letter = Coordinate::stringFromColumnIndex(++$c);
            $sheet->setCellValueExplicit("{$letter}1", $title, DataType::TYPE_STRING);
            $sheet->getStyle("{$letter}1")->getFont()->setBold(true);
            foreach (array_values($values) as $i => $value) {
                $sheet->setCellValueExplicit($letter . ($i + 2), $value, DataType::TYPE_STRING);
            }
            $sheet->getColumnDimension($letter)->setWidth(30);

            return "Referensi!\${$letter}\$2:\${$letter}\$" . (count($values) + 1);
        };

        foreach ($columns as $column) {
            $name = $column['options'] ?? null;
            if ($name && ! empty($options[$name])) {
                $ranges[$name] = $write($column['label'], $options[$name]);
            }
        }

        // Pasangan Departemen -> Divisi, terurut per departemen, untuk dropdown bertingkat.
        $parents = $children = [];
        foreach ($options['department_division_map'] ?? [] as $department => $divisions) {
            foreach ($divisions as $division) {
                $parents[] = $department;
                $children[] = $division;
            }
        }
        if ($parents) {
            $ranges['_parents'] = $write('Departemen (pasangan)', $parents);
            $ranges['_children'] = $write('Divisi (pasangan)', $children);
        }
        $sheet->freezePane('A2');

        return $ranges;
    }

    private static function validation(string $key, string $type, array $column, array $ranges, array $keys): ?DataValidation
    {
        $validation = (new DataValidation())->setAllowBlank(true)->setShowErrorMessage(true)
            ->setErrorStyle(DataValidation::STYLE_STOP)->setErrorTitle('Data tidak sesuai');

        if ($type === 'date') {
            return $validation->setType(DataValidation::TYPE_DATE)->setOperator(DataValidation::OPERATOR_BETWEEN)
                ->setFormula1((string) ExcelDate::stringToExcel('1930-01-01'))
                ->setFormula2((string) ExcelDate::stringToExcel('2100-12-31'))
                ->setError('Isi tanggal dengan format tanggal/bulan/tahun, contoh 17/05/2000.');
        }

        if ($key === 'nik_ktp') {
            return $validation->setType(DataValidation::TYPE_TEXTLENGTH)->setOperator(DataValidation::OPERATOR_EQUAL)
                ->setFormula1('16')->setError('NIK KTP harus tepat 16 digit.');
        }

        if ($type !== 'option' || empty($ranges[$column['options']])) {
            return null;
        }

        $formula = $ranges[$column['options']];
        if ($key === 'division' && isset($ranges['_parents'])) {
            $department = '$' . Coordinate::stringFromColumnIndex(array_search('department', $keys, true) + 1) . '2';
            $first = strtok($ranges['_children'], ':');
            $formula = "OFFSET({$first},MATCH({$department},{$ranges['_parents']},0)-1,0,COUNTIF({$ranges['_parents']},{$department}),1)";
        }

        return $validation->setType(DataValidation::TYPE_LIST)->setShowDropDown(true)->setFormula1($formula)
            ->setError('Pilih salah satu dari daftar. Pilihan mengikuti Master Data HCM.');
    }

    private static function sampleValue(string $key, array $column, array $options): mixed
    {
        if ($key === 'department') {
            return array_key_first($options['department_division_map'] ?? []) ?? $options['departments'][0] ?? null;
        }
        if ($key === 'division') {
            $map = $options['department_division_map'] ?? [];

            return $map ? reset($map)[0] : ($options['divisions'][0] ?? null);
        }
        if (isset($column['options'])) {
            $list = $options[$column['options']] ?? [];

            return in_array($column['example'] ?? null, $list, true) ? $column['example'] : ($list[0] ?? null);
        }

        return $column['example'] ?? null;
    }

    private static function writeSample(Worksheet $sheet, string $cell, string $type, string $format, mixed $value): void
    {
        if ($value === null) {
            return;
        }
        if ($type === 'date') {
            $sheet->setCellValue($cell, ExcelDate::stringToExcel($value));
        } elseif ($type === 'money') {
            $sheet->setCellValue($cell, $value);
        } else {
            $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
        }
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
        $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    }

    private static function fillGuide(Worksheet $sheet, array $columns): void
    {
        $steps = [
            'Isi satu karyawan per baris di sheet "' . Import::SHEET . '", mulai baris 2. Maksimal ' . Import::MAX_ROWS . ' karyawan per file.',
            'Kolom bertanda * wajib diisi untuk karyawan baru. Jangan mengubah judul kolom di baris 1.',
            'Kolom dengan panah dropdown harus dipilih dari daftar. Pilihan baru ditambahkan dulu di Master Data HCM, lalu unduh ulang template.',
            'Saat menyalin NIK, rekening, atau BPJS dari file lain, pastikan sumbernya Teks: blok kolomnya, pilih Data > Text to Columns > Finish dengan format Text. Sel Angka ditolak karena Excel mengubah digitnya.',
            'ID Karyawan dibuat otomatis oleh sistem dari tahun Tanggal Masuk.',
            'Untuk mengubah karyawan yang sudah ada, isi NIK KTP dan kolom yang ingin diubah saja, lalu centang "Perbarui karyawan yang sudah ada" saat mengunggah. Sel kosong berarti data lama tetap.',
            'Gaji dan kontrak baru untuk karyawan lama diubah lewat profilnya, bukan lewat import. Peserta magang tidak bisa diimpor.',
            'Jika ada satu baris yang salah, tidak ada data yang disimpan. Perbaiki baris yang disebut, lalu unggah lagi file yang sama.',
        ];

        $sheet->setCellValue('A1', 'Petunjuk Import Karyawan');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $r = 3;
        foreach ($steps as $i => $step) {
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValue("B{$r}", $step);
            $sheet->mergeCells("B{$r}:D{$r}");
            $sheet->getRowDimension($r)->setRowHeight(mb_strlen($step) > 110 ? 32 : 17);
            $r++;
        }

        $r++;
        $sheet->fromArray(['No', 'Kolom', 'Wajib', 'Keterangan'], null, "A{$r}");
        $sheet->getStyle("A{$r}:D{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '3730A3']],
        ]);
        $start = $r;
        $no = 0;
        foreach ($columns as $column) {
            $r++;
            $help = $column['help'] ?? '';
            $kind = match ($column['type'] ?? 'text') {
                'option' => 'Pilih dari dropdown.',
                'date' => 'Tanggal/bulan/tahun.',
                default => '',
            };
            $sheet->fromArray([++$no, $column['label'], empty($column['required']) ? 'Tidak' : 'Ya', trim("{$kind} {$help}")], null, "A{$r}");
        }
        $sheet->getStyle("A{$start}:D{$r}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D4D4D8');
        $sheet->getStyle("A3:D{$r}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP)->setHorizontal(Alignment::HORIZONTAL_LEFT);
        foreach (['A' => 5, 'B' => 28, 'C' => 9, 'D' => 80] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
    }
}
