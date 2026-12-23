<?php
declare(strict_types=1);

function fetchWorldMap(array $source, string $config): array {
    $pdo = db($config);
    try {
        $query = $pdo->prepare("SELECT u.id, u.username, c.country, COUNT(*) AS logs
            FROM geopulse_log l JOIN geopulse_user u ON u.id = l.user_id JOIN geopulse_cache c ON c.gccode = l.gccode
            WHERE l.log_date >= ? AND l.log_date <= ? AND l.source NOT IN ('external_import', 'krakow') AND l.log_type IN ('found', 'attended')
            GROUP BY u.id, u.username, c.country");
        $query->execute([$source['from'], $source['to']]);
        $countries = [];
        $missing = 0;
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $name = trim($row['country'] ?? '');
            if ($name === '') { $missing += (int)$row['logs']; continue; }
            if (!is_string($row['username']) || trim($row['username']) === '') fail('Brak nicku autora logu');
            if (!isset($countries[$name])) $countries[$name] = ['count' => 0, 'names' => []];
            $countries[$name]['count']++;
            if ($countries[$name]['count'] <= 5) $countries[$name]['names'][] = $row['username'];
            else $countries[$name]['names'] = [];
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fail('Nie udało się odczytać krajów z GeoPulse; sprawdź dostęp i schemat bazy');
    }
    if (!$countries) fail('Brak logów z krajem; nie zastąpiono snapshotu mapy');
    ksort($countries);
    foreach ($countries as &$country) natcasesort($country['names']);
    unset($country);
    foreach ($countries as &$country) $country['names'] = array_values($country['names']);
    unset($country);
    return ['source' => $source, 'fetched_at' => gmdate('c'), 'missing_country_logs' => $missing, 'countries' => $countries];
}

function worldMapSlide(string $dir, string $id, array $definition): string {
    $title = escape($definition['display']['title']);
    $path = "$dir/snapshots/$id.json";
    if (!is_file($path)) return "<section><h2>$title</h2><p>Dane niedostępne</p></section>";
    $snapshot = jsonFile($path);
    if (($snapshot['source'] ?? null) !== $definition['source'] || !is_array($snapshot['countries'] ?? null) || !$snapshot['countries']) fail("Niepoprawny snapshot $id");
    if (!is_int($snapshot['missing_country_logs'] ?? null) || $snapshot['missing_country_logs'] < 0) fail("Niepoprawna liczba logów bez kraju $id");
    $countries = $snapshot['countries'];
    foreach ($countries as $name => $entry) {
        if (!is_string($name) || trim($name) === '' || !is_array($entry) || !is_int($entry['count'] ?? null) || $entry['count'] < 1 || !is_array($entry['names'] ?? null) || !array_is_list($entry['names']) || count($entry['names']) !== ($entry['count'] <= 5 ? $entry['count'] : 0)) fail("Niepoprawny kraj snapshotu $id");
        foreach ($entry['names'] as $nick) text($nick, "$id.names");
    }
    $aliases = ['Czech Republic' => 'Czechia', 'Turkey' => 'Türkiye', 'Vatican City' => 'Vatican City State', "People's Republic of China" => 'China', 'United States of America' => 'United States'];
    $extra = ['Gibraltar' => ['Gibraltar', -5.35, 36.14], 'Åland Islands' => ['Wyspy Alandzkie', 19.9, 60.2]];
    $tiny = ['Gibraltar', 'Åland Islands', 'Vatican City State', 'San Marino', 'Liechtenstein', 'Malta', 'Singapore', 'Luxembourg'];
    $map = jsonFile(ROOT . '/world-map.json');
    $shapes = '';
    $buttons = [];
    $represented = [];
    $tooltip = function (string $country, string $label) use ($countries): string {
        $entry = $countries[$country];
        return $label . ': ' . ($entry['count'] <= 5 ? implode(', ', $entry['names']) : $entry['count'] . ' keszerów');
    };
    foreach ($map['features'] ?? [] as $feature) {
        $name = text($feature['name'] ?? null, 'map.name');
        $label = text($feature['name_pl'] ?? null, 'map.name_pl');
        $geometry = text($feature['path'] ?? null, 'map.path');
        if (!preg_match('/^[MLZ0-9., -]+$/D', $geometry)) fail('Niepoprawny kontur mapy');
        $country = $aliases[$name] ?? $name;
        $visited = isset($countries[$country]);
        $attrs = $visited ? ' class="visited" tabindex="0" role="img" aria-label="' . escape($tooltip($country, $label)) . '" data-tooltip="' . escape($tooltip($country, $label)) . '"' : '';
        $shapes .= '<path d="' . $geometry . '"' . $attrs . '/>';
        if ($visited) {
            $represented[$country] = true;
            if (in_array($country, $tiny, true)) $buttons[$country] = [$label, $tooltip($country, $label)];
        }
    }
    foreach ($extra as $country => [$label, $lon, $lat]) {
        if (!isset($countries[$country])) continue;
        $represented[$country] = true;
        $tip = $tooltip($country, $label);
        $shapes .= '<circle class="visited map-marker" cx="' . ($lon + 180) . '" cy="' . (90 - $lat) . '" r=".55" tabindex="0" role="img" aria-label="' . escape($tip) . '" data-tooltip="' . escape($tip) . '"/>';
        $buttons[$country] = [$label, $tip];
    }
    $missing = array_diff(array_keys($countries), array_keys($represented));
    if ($missing) fail('Brak konturów krajów mapy: ' . implode(', ', $missing));
    $links = '';
    foreach ($buttons as [$label, $tip]) $links .= '<button type="button" data-tooltip="' . escape($tip) . '">' . escape($label) . '</button>';
    return '<section class="world-map-slide"><h2>' . $title . '</h2><p class="map-subtitle">Logi GeoPulse ' . escape($definition['source']['from']) . ' – ' . escape($definition['source']['to']) . ' · ' . count($countries) . ' krajów i obszarów</p><div class="map-layout"><svg class="world-map" viewBox="0 0 360 150" xmlns="http://www.w3.org/2000/svg" aria-label="Mapa krajów z logami">' . $shapes . '</svg><div class="map-tooltip" role="tooltip" aria-live="polite"></div></div><div class="map-small"><span>Małe obszary:</span> ' . $links . '</div><small>Mapa: Natural Earth</small></section>';
}
