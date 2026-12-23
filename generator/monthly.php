<?php
declare(strict_types=1);

function refreshMonthlyStatistics(string $year, string $config): void {
    [$dir] = edition($year);
    $start = new DateTimeImmutable("$year-01-01 00:00:00", new DateTimeZone('Europe/Warsaw'));
    $end = $start->modify('+1 year');
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('now', $utc);
    $localToday = $now->setTimezone(new DateTimeZone('Europe/Warsaw'))->format('Y-m-d');
    $counts = [];
    for ($month = 1; $month <= 12; $month++) {
        $counts[$month] = ['events_region' => 0, 'events_krakow' => 0, 'published' => 0, 'archived' => 0];
    }
    $pdo = db($config);
    try {
        $types = implode(',', array_fill(0, count(EVENT_TYPES), '?'));
        $events = $pdo->prepare("SELECT event_start_date, county FROM geopulse_cache
            WHERE country = ? AND region = ? AND cache_type IN ($types)
            AND event_start_date >= ? AND event_start_date < ? AND event_start_date <= ?");
        $events->execute(['Poland', 'Małopolskie', ...EVENT_TYPES, $start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')]);
        foreach ($events->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $date = new DateTimeImmutable($row['event_start_date'], $utc);
            $month = (int)$date->setTimezone(new DateTimeZone('Europe/Warsaw'))->format('n');
            $counts[$month]['events_region']++;
            if ($row['county'] === 'Kraków') $counts[$month]['events_krakow']++;
        }
        $logs = $pdo->prepare("SELECT MONTH(l.log_date) month, l.log_type, COUNT(DISTINCT l.gccode) total
            FROM geopulse_log l JOIN geopulse_cache c ON c.gccode = l.gccode
            WHERE c.country = ? AND c.region = ? AND c.cache_type NOT IN ($types)
              AND l.log_type IN ('published', 'archive') AND l.log_date >= ? AND l.log_date < ? AND l.log_date <= ?
            GROUP BY MONTH(l.log_date), l.log_type");
        $logs->execute(['Poland', 'Małopolskie', ...EVENT_TYPES, $start->format('Y-m-d'), $end->format('Y-m-d'), $localToday]);
        foreach ($logs->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $month = (int)$row['month'];
            $key = $row['log_type'] === 'published' ? 'published' : 'archived';
            $counts[$month][$key] = (int)$row['total'];
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fail('Nie udało się pobrać miesięcznych statystyk GeoPulse; zachowano poprzednie dane.');
    }
    $snapshot = ['year' => (int)$year, 'fetched_at' => $now->format('c'), 'months' => array_values($counts)];
    $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $snapshotDir = "$dir/snapshots";
    if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true)) fail('Nie można utworzyć katalogu snapshotów');
    $temp = tempnam($snapshotDir, '.monthly-');
    if ($temp === false || file_put_contents($temp, $json) !== strlen($json) || !rename($temp, "$snapshotDir/monthly-statistics.json")) fail('Nie można zapisać miesięcznych statystyk');
    echo "Odświeżono miesięczne statystyki GeoPulse dla $year.\n";
}

function monthlyStatistics(string $dir): ?array {
    $path = "$dir/snapshots/monthly-statistics.json";
    if (!is_file($path)) return null;
    $snapshot = jsonFile($path);
    $year = jsonFile("$dir/edition.json")['year'] ?? null;
    if (($snapshot['year'] ?? null) !== $year || !is_string($snapshot['fetched_at'] ?? null) || !is_array($snapshot['months'] ?? null) || !array_is_list($snapshot['months']) || count($snapshot['months']) !== 12) fail('Niepoprawny snapshot miesięcznych statystyk');
    foreach ($snapshot['months'] as $row) {
        if (!is_array($row)) fail('Niepoprawny miesiąc w statystykach');
        foreach (['events_region', 'events_krakow', 'published', 'archived'] as $key) {
            if (!is_int($row[$key] ?? null) || $row[$key] < 0) fail("Niepoprawna wartość miesięczna $key");
        }
        if ($row['events_krakow'] > $row['events_region']) fail('Liczba eventów w Krakowie przekracza liczbę w Małopolsce');
    }
    return $snapshot['months'];
}

function monthlyStatisticsHtml(?array $months, int $month): string {
    if ($months === null) return '<div class="monthly-statistics"><p>Dane niedostępne — odśwież miesięczne statystyki.</p></div>';
    $row = $months[$month - 1];
    $metrics = [
        'Eventy w Małopolsce' => $row['events_region'],
        'Eventy w Krakowie' => $row['events_krakow'],
        'Opublikowane kesze w Małopolsce' => $row['published'],
        'Zarchiwizowane kesze w Małopolsce' => $row['archived'],
    ];
    $items = '';
    foreach ($metrics as $label => $value) $items .= '<div><span>' . escape($label) . '</span><strong>' . $value . '</strong></div>';
    return '<div class="monthly-statistics"><div class="monthly-grid">' . $items . '</div><small>GeoPulse · eventy według daty wydarzenia; kesze według dostępnych logów publikacji i archiwizacji</small></div>';
}
