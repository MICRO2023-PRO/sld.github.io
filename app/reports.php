<?php
function analytics($from, $to): array
{
    $end = shiftDate($to, '+1 day');
    $months = [];
    for ($day = substr($from, 0, 7) . '-01'; $day < $end; $day = shiftDate($day, '+1 month')) {
        $months[substr($day, 0, 7)] = [nice($day, 'M Y'), 0, 0, 0, 0];
    }
    foreach (
        rows(
            "SELECT DATE_FORMAT(created_at,'%Y-%m') period,COUNT(*) n
             FROM reservations
             WHERE created_at>=? AND created_at<?
             GROUP BY period",
            [$from, $end],
        )
        as $a
    ) {
        $months[$a['period']][1] = $a['n'];
    }
    foreach (
        rows(
            "SELECT DATE_FORMAT(created_at,'%Y-%m') period,SUM(IF(status IN ('paid','deposit'),amount,0)) collected,SUM(IF(status='refunded',amount,0)) refunds
             FROM payment_events
             WHERE created_at>=? AND created_at<?
             GROUP BY period",
            [$from, $end],
        )
        as $a
    ) {
        $k = $a['period'];
        $months[$k][2] = $a['collected'];
        $months[$k][3] = $a['refunds'];
        $months[$k][4] = round($a['collected'] - $a['refunds'], 2);
    }
    $performance = rows(
        "SELECT c.name category,b.number room,b.state,
        COUNT(x.reservation_id) stays,COALESCE(SUM(x.used),0) occupied_nights,COALESCE(SUM(x.used*x.rate),0) room_value
        FROM rooms b JOIN room_categories c ON c.id=b.category_id
        LEFT JOIN (
            SELECT rr.*,
                GREATEST(0, DATEDIFF(
                    LEAST(COALESCE(
                        DATE(r.checked_out_at),
                        LEAST(CURDATE() + INTERVAL 1 DAY, r.departure)
                    ), ?),
                    GREATEST(DATE(r.checked_in_at), ?)
                )) used
        FROM reservation_rooms rr JOIN reservations r ON r.id=rr.reservation_id WHERE r.checked_in_at IS NOT NULL
        AND DATE(r.checked_in_at)<? AND COALESCE(DATE(r.checked_out_at),LEAST(CURDATE()+INTERVAL 1 DAY,r.departure))>?) x ON x.room_id=b.id
        GROUP BY c.name,b.number,b.state ORDER BY b.number",
        [$end, $from, $end, $from],
    );
    $payments = rows(
        'SELECT e.status,p.method,COUNT(*) entries,SUM(e.amount) amount
         FROM payment_events e
         JOIN payments p ON p.id=e.payment_id
         WHERE e.created_at>=? AND e.created_at<?
         GROUP BY e.status,p.method',
        [$from, $end],
    );
    return [$months, $performance, $payments];
}

function trendChart($title, $rows, $column): void
{
    $peak = max(1, ...array_column($rows, $column));
    echo '<section class="panel pad chart"><h3>' . e($title) . '</h3>';
    foreach ($rows as $row) {
        $value = $row[$column];
        echo '<div><small>' .
            e($row[0]) .
            '</small><progress aria-label="' .
            e($row[0]) .
            '" value="' .
            e($value) .
            '" max="' .
            e($peak) .
            '"></progress><b>' .
            ($column === 1 ? $value : money($value)) .
            '</b></div>';
    }
    echo '</section>';
}

function reportTable($columns, $records): void
{
    echo '<div class="table"><table><thead><tr>';
    foreach ($columns as $col) {
        echo '<th>' . e($col) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($records as $row) {
        echo '<tr>';
        foreach ($row as $cell) {
            echo '<td>' . e($cell) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

function exportReports($groups): never
{
    ob_end_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="hotel-reports.csv"');
    $fp = fopen('php://output', 'wb');
    fwrite($fp, "\xEF\xBB\xBF");
    foreach ($groups as $title => [$cols, $data]) {
        foreach ([[$title], $cols, ...array_values($data), []] as $row) {
            $safe = array_map(
                fn($v) => !is_numeric($v) && preg_match('/^\s*[=+@-]/u', (string) $v)
                    ? "'" . $v
                    : $v,
                $row,
            );
            fputcsv($fp, $safe, ',', '"', '');
        }
    }
    fclose($fp);
    exit();
}
