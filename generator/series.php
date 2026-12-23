<?php
declare(strict_types=1);

// Series membership and editorial choices are explicit, durable edition inputs.
function seriesDefinitions(string $dir, array $editionEvents): array {
    $path = "$dir/series.json";
    if (!is_file($path)) return [];
    $definitions = jsonFile($path);
    $known = jsonFile("$dir/snapshots/series-events.json");
    $membersUsed = [];
    foreach ($definitions as $id => $series) {
        if (!is_string($id) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || !is_array($series) || array_is_list($series)) fail("Niepoprawna definicja serii: $id");
        text($series['title'] ?? null, "$id.title");
        text($series['date_label'] ?? null, "$id.date_label");
        text($series['description'] ?? null, "$id.description", false);
        strings($series['organizers'] ?? null, "$id.organizers");
        strings($series['points'] ?? null, "$id.points");
        if (isset($series['show_members']) && !is_bool($series['show_members'])) fail("$id.show_members musi być wartością logiczną");
        $members = strings($series['members'] ?? null, "$id.members");
        if (count($members) < 2) fail("Seria $id musi zawierać co najmniej dwa eventy");
        foreach ($members as $gc) {
            if (code($gc) !== $gc || !isset($known[$gc]) || !is_array($known[$gc])) fail("Nieznany członek serii $id: $gc");
            if (isset($membersUsed[$gc])) fail("Powtórzony członek serii $id: $gc (już w {$membersUsed[$gc]})");
            $membersUsed[$gc] = $id;
        }
        $before = $series['before'] ?? null;
        if ($before !== null && (!is_string($before) || !in_array($before, $editionEvents, true))) fail("Nieznana pozycja serii $id: before");
    }
    return $definitions;
}

function seriesSlide(string $dir, string $id, array $series, array &$photos): array {
    $organizers = strings($series['organizers'], "$id.organizers");
    $organizerHtml = implode(' ', array_map(fn($name) => '<a class="event-owner" href="https://www.geocaching.com/p/default.aspx?u=' . rawurlencode($name) . '">' . memoryAvatarHtml($dir, $name) . '<span>' . escape($name) . '</span></a>', $organizers));
    $copy = '<p class="eyebrow">' . escape($series['date_label']) . '</p><div class="event-heading"><h1>' . escape($series['title']) . '</h1></div>'
        . ($organizerHtml !== '' ? '<p class="event-owners">' . $organizerHtml . '</p>' : '');
    $items = implode('', array_map(fn($point) => '<li>' . escape($point) . '</li>', $series['points']));
    $copy .= '<div class="series-description">'
        . ($series['description'] !== '' ? '<p>' . nl2br(escape($series['description'])) . '</p>' : '')
        . ($items !== '' ? '<ul>' . $items . '</ul>' : '') . '</div>';
    $known = jsonFile("$dir/snapshots/series-events.json");
    $members = '';
    foreach ($series['members'] as $gc) {
        $event = $known[$gc];
        $name = text($event['name'] ?? null, "$id.$gc.name");
        $start = text($event['event_start_date'] ?? null, "$id.$gc.event_start_date");
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $start) fail("Niepoprawna data eventu $gc w serii $id");
        $localDate = $date->setTimezone(new DateTimeZone('Europe/Warsaw'))->format('d.m.Y');
        $members .= '<div class="series-member"><a href="https://www.geocaching.com/geocache/' . escape($gc) . '">' . escape($gc) . '</a><span>' . escape($name) . '</span><time>' . $localDate . '</time></div>';
    }
    $size = count($series['members']) > 20 ? 'compact' : 'regular';
    $columns = count($series['members']) < 10 ? ' single' : '';
    $list = '<div class="series-members ' . $size . $columns . '"><div class="series-member-grid">' . $members . '</div></div>';
    $statsPath = "$dir/snapshots/series-statistics.json";
    $snapshots = is_file($statsPath) ? jsonFile($statsPath) : [];
    $stats = array_key_exists($id, $snapshots)
        ? seriesStatisticsHtml($id, $series, $snapshots[$id])
        : '<div class="series-statistics"><h2>Seria w liczbach</h2><p>Statystyki są niedostępne. Odśwież statystyki serii.</p></div>';
    $intros = [$list, $stats];
    if (isset($series['cover'])) return eventPhotoSlides($dir, 'series-' . $id, $series, $photos, $copy, $intros);
    if (!empty($series['photo_sequence'])) fail("Dodaj okładkę serii $id przed sekwencją zdjęć");
    if (!empty($series['quotes'])) fail("Dodaj okładkę serii $id przed cytatami");
    $slides = ['<section><div class="event no-photo"><div class="copy">' . $copy . '</div></div></section>'];
    foreach ($intros as $intro) $slides[] = '<section><div class="copy">' . $intro . '</div></section>';
    return $slides;
}

function seriesStatisticsHtml(string $id, array $series, mixed $snapshot): string {
    if (!is_array($snapshot) || array_is_list($snapshot)) fail("Niepoprawne statystyki serii $id");
    $members = strings($snapshot['members'] ?? null, "$id.statistics.members");
    $expected = $series['members'];
    sort($members);
    sort($expected);
    if ($members !== $expected) fail("Zmienił się skład serii $id; odśwież statystyki serii");
    $asOf = text($snapshot['as_of'] ?? null, "$id.statistics.as_of");
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
    if (!$date || $date->format('Y-m-d') !== $asOf) fail("Niepoprawna data statystyk serii $id");
    foreach (['events_to_date', 'events_later', 'attended_logs'] as $field) {
        if (!is_int($snapshot[$field] ?? null) || $snapshot[$field] < 0) fail("Niepoprawne $id.statistics.$field");
    }
    if ($snapshot['events_to_date'] + $snapshot['events_later'] !== count($members)) fail("Niepoprawna liczba eventów serii $id");
    $top = $snapshot['top'] ?? null;
    if (!is_array($top) || !array_is_list($top)) fail("Niepoprawny ranking serii $id");
    $ranking = '';
    $previous = null;
    foreach ($top as $row) {
        if (!is_array($row) || !is_int($row['events'] ?? null) || $row['events'] < 1 || $row['events'] > $snapshot['events_to_date']) fail("Niepoprawna pozycja rankingu serii $id");
        if ($previous !== null && $row['events'] > $previous) fail("Niepoprawna kolejność rankingu serii $id");
        $previous = $row['events'];
        $name = text($row['name'] ?? null, "$id.statistics.top.name");
        $ranking .= '<li><span>' . escape($name) . '</span><strong>' . $row['events'] . '</strong></li>';
    }
    $rankingClass = count($top) > 20 ? ' compact' : '';
    return '<div class="series-statistics">'
        . '<div class="series-metrics">'
        . '<div class="series-metric"><span>Liczba eventów</span><strong>' . count($members) . '</strong></div>'
        . '<div class="series-metric"><span>Logi Attended</span><strong>' . $snapshot['attended_logs'] . '</strong></div>'
        . '</div>'
        . '<h3>Top nicki</h3>'
        . ($ranking === '' ? '<p>Brak dostępnych danych.</p>' : '<ol class="series-ranking' . $rankingClass . '">' . $ranking . '</ol>')
        . '</div>';
}

function refreshSeriesStatistics(string $year, array $ids, string $config): void {
    [$dir, $events] = edition($year);
    $series = seriesDefinitions($dir, $events);
    if (!$ids) $ids = array_keys($series);
    if (!$ids) fail('Brak zdefiniowanych serii');
    foreach ($ids as $id) if (!isset($series[$id])) fail("Nieznana seria: $id");
    if (count($ids) !== count(array_unique($ids))) fail('Powtórzony identyfikator serii');
    $known = jsonFile("$dir/snapshots/series-events.json");
    $path = "$dir/snapshots/series-statistics.json";
    $snapshots = is_file($path) ? jsonFile($path) : [];
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Warsaw'));
    $asOf = $now->format('Y-m-d');
    $pdo = db($config);
    try {
        $query = $pdo->prepare("SELECT l.id, l.user_id, u.username FROM geopulse_log l LEFT JOIN geopulse_user u ON u.id = l.user_id WHERE l.gccode = ? AND l.log_type = 'attended' AND l.log_date <= ?");
        foreach ($ids as $id) {
            $past = 0;
            $logs = 0;
            $people = [];
            foreach ($series[$id]['members'] as $gc) {
                $start = text($known[$gc]['event_start_date'] ?? null, "$id.$gc.event_start_date");
                $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start, new DateTimeZone('UTC'));
                if (!$date || $date->format('Y-m-d H:i:s') !== $start) fail("Niepoprawna data eventu $gc w serii $id");
                if ($date->setTimezone(new DateTimeZone('Europe/Warsaw'))->format('Y-m-d') > $asOf) continue;
                $past++;
                $query->execute([$gc, $asOf]);
                foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $logs++;
                    if ($row['user_id'] === null || !is_string($row['username']) || $row['username'] === '') continue;
                    $key = (string)$row['user_id'];
                    if (!isset($people[$key])) $people[$key] = ['name' => $row['username'], 'events' => []];
                    $people[$key]['events'][$gc] = true;
                }
            }
            $top = array_map(fn($person) => ['name' => $person['name'], 'events' => count($person['events'])], array_values($people));
            usort($top, fn($a, $b) => ($b['events'] <=> $a['events']) ?: (strcasecmp($a['name'], $b['name']) ?: strcmp($a['name'], $b['name'])));
            $cutoff = count($top) > 5 ? $top[4]['events'] : 0;
            $snapshots[$id] = [
                'as_of' => $asOf,
                'fetched_at' => $now->format(DATE_ATOM),
                'source' => 'GeoPulse: geopulse_log (Attended), geopulse_user',
                'members' => $series[$id]['members'],
                'events_to_date' => $past,
                'events_later' => count($series[$id]['members']) - $past,
                'attended_logs' => $logs,
                'top' => array_values(array_filter($top, fn($row) => $row['events'] >= $cutoff)),
            ];
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException) fail('Nie udało się odczytać logów serii; sprawdź dostęp i schemat bazy');
        throw $e;
    }
    $json = json_encode($snapshots, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $temp = tempnam(dirname($path), '.series-stats-');
    if ($temp === false || file_put_contents($temp, $json, LOCK_EX) !== strlen($json) || !rename($temp, $path)) fail('Nie można zapisać statystyk serii; poprzedni snapshot zachowano');
    echo 'Odświeżono statystyki serii: ' . implode(', ', $ids) . " (stan na $asOf). Dane logów mogą być niepełne.\n";
}

function collectSeriesGallery(string $year, string $id, string $config): void {
    [$dir, $events] = edition($year);
    $series = seriesDefinitions($dir, $events);
    if (!isset($series[$id])) fail("Nieznana seria: $id");
    $failed = [];
    foreach ($series[$id]['members'] as $gc) {
        echo "Galeria $gc:\n";
        try {
            collectGallery($year, $gc, $config);
        } catch (Throwable $e) {
            $failed[] = $gc;
            fwrite(STDERR, "$gc: {$e->getMessage()}\n");
        }
    }
    if ($failed) fail('Nie pobrano kompletnych galerii: ' . implode(', ', $failed));
}
