<?php

namespace frontend\components;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yii;
use yii\data\ArrayDataProvider;
use yii\helpers\Inflector;
use yii\web\BadRequestHttpException;

class ClaimReportTable
{
    public static function validateDates($start, $end): void
    {
        if ($start === '' && $end === '') {
            return;
        }
        foreach ([$start, $end] as $date) {
            if (!is_string($date)
                || !preg_match('/^(\d{4})[-\/](\d{2})[-\/](\d{2})$/D', $date, $parts)
                || (int)$parts[1] < 2400
                || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1] - 543)) {
                throw new BadRequestHttpException('กรุณาระบุวันที่เริ่มต้นและวันที่สิ้นสุดเป็น พ.ศ. ในรูปแบบ ปปปป/ดด/วว');
            }
        }
    }

    public static function configure(ArrayDataProvider $provider, array $params): array
    {
        $first = reset($provider->allModels);
        $columns = [];
        if (is_array($first)) {
            foreach ($first as $name => $value) {
                if ($value === null || is_scalar($value)) {
                    $columns[] = (string)$name;
                }
            }
        }

        $provider->setSort(['attributes' => $columns]);
        $showAll = ($params['per-page'] ?? null) === 'all';
        if ($showAll && count($provider->allModels) > 10000) {
            throw new BadRequestHttpException('ไม่สามารถแสดงข้อมูลทั้งหมดเกิน 10,000 รายการได้');
        }
        $provider->setPagination($showAll ? false : [
            'defaultPageSize' => 10,
            'pageSizeLimit' => [1, 100],
        ]);
        return $columns;
    }

    public static function export(ArrayDataProvider $provider, array $columns, string $format, string $report)
    {
        if (!in_array($format, ['csv', 'xlsx', 'txt'], true)) {
            throw new BadRequestHttpException('รูปแบบการส่งออกไม่ถูกต้อง');
        }

        $rows = [array_map([Inflector::class, 'camel2words'], $columns)];
        foreach ($provider->getModels() as $model) {
            $row = [];
            foreach ($columns as $column) {
                $row[] = (string)($model[$column] ?? '');
            }
            $rows[] = $row;
        }

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('ไม่สามารถสร้างไฟล์ส่งออกได้');
        }
        try {
            if ($format === 'xlsx') {
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                foreach ($rows as $rowIndex => $row) {
                    foreach ($row as $columnIndex => $value) {
                        $numeric = $rowIndex > 0 && self::isNumericColumn($columns[$columnIndex]) && is_numeric($value);
                        $sheet->setCellValueExplicit(
                            [$columnIndex + 1, $rowIndex + 1],
                            $numeric ? (float)$value : $value,
                            $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING
                        );
                    }
                }
                (new Xlsx($spreadsheet))->save($stream);
                $spreadsheet->disconnectWorksheets();
                $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            } else {
                fwrite($stream, "\xEF\xBB\xBF");
                foreach ($rows as $rowIndex => $row) {
                    foreach ($row as $columnIndex => &$value) {
                        $numeric = $rowIndex > 0 && self::isNumericColumn($columns[$columnIndex]) && is_numeric($value);
                        if (!$numeric && preg_match('/^(?:[\x09\x0a\x0d]|[\s\x00-\x1f]*[=+\-@])/u', $value)) {
                            $value = "'" . $value;
                        }
                    }
                    unset($value);
                    if (fputcsv($stream, $row, $format === 'csv' ? ',' : "\t", '"', '') === false) {
                        throw new \RuntimeException('ไม่สามารถเขียนไฟล์ส่งออกได้');
                    }
                }
                $mime = $format === 'csv' ? 'text/csv' : 'text/plain';
            }
            rewind($stream);
            $content = stream_get_contents($stream);
            if ($content === false) {
                throw new \RuntimeException('ไม่สามารถอ่านไฟล์ส่งออกได้');
            }
        } finally {
            fclose($stream);
        }

        return Yii::$app->response->sendContentAsFile(
            $content,
            $report . '_' . date('Y-m-d') . '.' . $format,
            ['mimeType' => $mime]
        );
    }

    private static function isNumericColumn(string $column): bool
    {
        return in_array($column, ['opid', 'ipid', 'p_age', 'los', 'cost', 'adjrw', 'costadjrw', 'alltotal'], true)
            || preg_match('/^m(?:[1-9]|1[0-6])$/', $column) === 1;
    }
}
