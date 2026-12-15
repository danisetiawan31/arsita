<?php defined('BASEPATH') or exit('No direct script access allowed');

use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Formula-injection-safe PhpSpreadsheet cell writers (F7).
 *
 * Writes arbitrary or user-controlled text explicitly with DataType::TYPE_STRING
 * so leading =, +, -, @, tab, or CR are never interpreted as formulas. PHP
 * integers and floats cannot carry a formula and stay numbers, so SUM works.
 */
class Spreadsheet_safe
{
    public static function text($sheet, $cell, $value)
    {
        $number = is_int($value) || is_float($value);
        $sheet->setCellValueExplicit((string) $cell, $number ? $value : (string) $value, $number ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
    }

    public static function number($sheet, $cell, $value)
    {
        $sheet->setCellValueExplicit((string) $cell, is_float($value) ? $value : (int) $value, DataType::TYPE_NUMERIC);
    }

    public static function textByColRow($sheet, $columnIndex, $rowIndex, $value)
    {
        $number = is_int($value) || is_float($value);
        $sheet->setCellValueExplicitByColumnAndRow((int) $columnIndex, (int) $rowIndex, $number ? $value : (string) $value, $number ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
    }

    public static function numberByColRow($sheet, $columnIndex, $rowIndex, $value)
    {
        $sheet->setCellValueExplicitByColumnAndRow((int) $columnIndex, (int) $rowIndex, is_float($value) ? $value : (int) $value, DataType::TYPE_NUMERIC);
    }
}
