<?php

function parse_shift_time($shift_string)
{
    if (!$shift_string || !preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/', $shift_string)) {
        return null;
    }

    [$start, $end] = explode('-', $shift_string);

    return [
        'start' => $start,
        'end'   => $end
    ];
}

function get_work_window($shift, $divisi, $ref_time)
{
    if (!isset($divisi->$shift)) return null;

    $jam = parse_shift_time($divisi->$shift);
    if (!$jam) return null;

    $date = date('Y-m-d', $ref_time);

    $start = strtotime("$date {$jam['start']}");
    $end   = strtotime("$date {$jam['end']}");

    // SHIFT MALAM (lintas tanggal)
    if ($end <= $start) {
        $end = strtotime('+1 day', $end);

        // jika ref_time masih pagi → shift kemarin
        if (date('H:i', $ref_time) < $jam['end']) {
            $start = strtotime('-1 day', $start);
            $end   = strtotime('-1 day', $end);
        }
    }

    return [
        'start' => $start,
        'end'   => $end
    ];
}

function get_shift_window_by_reference($shift, $divisi, $ref_time)
{
    return get_work_window($shift, $divisi, $ref_time);
}

function is_shift_malam($divisi)
{
    if (empty($divisi->shift3)) return false;

    // contoh: 21:30-07:30
    [$start, $end] = explode('-', $divisi->shift3);

    return strtotime($end) <= strtotime($start);
}

