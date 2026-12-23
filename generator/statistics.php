<?php
declare(strict_types=1);

function statisticsDefinitions(string $dir): array {
    $path = "$dir/statistics.json";
    if (!is_file($path)) return [];
    $definitions = jsonFile($path);
    foreach ($definitions as $id => $definition) {
        if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $id) || !is_array($definition)) fail('Niepoprawny identyfikator statystyki');
        $source = $definition['source'] ?? null;
        $display = $definition['display'] ?? null;
        if (!is_array($source) || !is_array($display)) fail("Niepoprawna definicja statystyki $id");
        $kind = $source['kind'] ?? null;
        text($display['title'] ?? null, "$id.display.title");
        text($display['unit'] ?? null, "$id.display.unit", false);
        if ($kind === 'manual') {
            if (!is_int($source['value'] ?? null) || $source['value'] < 0) fail("Niepoprawna wartość $id");
            text($source['reference'] ?? null, "$id.source.reference");
            text($source['as_of'] ?? null, "$id.source.as_of");
            continue;
        }
        if ($kind === 'local-ploteczki') {
            text($source['path'] ?? null, "$id.source.path");
            text($source['reference'] ?? null, "$id.source.reference");
            text($source['as_of'] ?? null, "$id.source.as_of");
            continue;
        }
        if (!in_array($kind, ['project-gc-top-finders', 'project-gc-area-count'], true)) fail("Nieznany rodzaj statystyki $id");
        foreach (['country', 'region', 'from', 'to'] as $key) text($source[$key] ?? null, "$id.source.$key");
        foreach (['from', 'to'] as $key) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $source[$key]);
            if (!$date || $date->format('Y-m-d') !== $source[$key]) fail("Niepoprawna data $id.source.$key");
        }
        if ($source['from'] > $source['to']) fail("Niepoprawny okres statystyki $id");
        if ($kind === 'project-gc-area-count') {
            if (!is_array($source['types'] ?? null) || !array_is_list($source['types']) || !$source['types']) fail("Podaj typy keszy $id");
            foreach ($source['types'] as $type) text($type, "$id.source.types");
            continue;
        }
        if (!is_int($display['top'] ?? null) || $display['top'] < 1 || $display['top'] > 300) fail("Top statystyki $id musi wynosić od 1 do 300");
        $perSlide = $display['per_slide'] ?? 20;
        if (!is_int($perSlide) || $perSlide < 1 || $perSlide > 30) fail("Liczba pozycji na slajdzie $id musi wynosić od 1 do 30");
    }
    return $definitions;
}

function fetchAreaCount(array $source, string $session): array {
    $filters = ['filter_crc_country' => $source['country'], 'filter_crc_region' => $source['region'], 'filter_ts_type' => $source['types'], 'filter_hd_fromDate' => $source['from'], 'filter_hd_toDate' => $source['to'], 'filter_dae_archived' => 'on', 'filter_dae_pastEvents' => 'on', 'submit' => 'Filter'];
    $query = http_build_query($filters);
    $created = pgcRequest('https://project-gc.com/ajax/top-lists.php', $session, ['baseType' => 'GeocachesPerArea', 'args' => $query]);
    $datasetId = $created['id'] ?? null;
    if (!is_string($datasetId) && !is_int($datasetId)) fail('Brak identyfikatora danych Project-GC');
    $size = null;
    $generated = null;
    $seen = [];
    $value = 0;
    do {
        $skip = count($seen);
        $page = pgcRequest('https://project-gc.com/ajax/top-lists.php?' . http_build_query(['datasetId' => $datasetId, 'skip' => $skip, 'take' => 50]), $session);
        $meta = $page['metadata'] ?? null;
        $rows = $page['data'] ?? null;
        if (!is_array($meta) || ($meta['baseType'] ?? null) !== 'GeocachesPerArea' || !is_int($meta['size'] ?? null) || $meta['size'] < 0 || !is_int($meta['generatedAt'] ?? null) || ($meta['skip'] ?? null) !== $skip || !is_array($rows) || !array_is_list($rows)) fail('Niepoprawna strona danych Project-GC');
        $args = $meta['args'] ?? [];
        if (($args['filter_crc']['country'] ?? null) !== $source['country'] || ($args['filter_crc']['region'] ?? null) !== $source['region'] || ($args['filter_ts']['type'] ?? null) !== $source['types'] || ($args['filter_hd']['fromDate'] ?? null) !== $source['from'] || ($args['filter_hd']['toDate'] ?? null) !== $source['to'] || ($args['filter_dae']['archived'] ?? null) !== 'on' || ($args['filter_dae']['pastEvents'] ?? null) !== 'on') fail('Zakres odpowiedzi Project-GC nie odpowiada definicji');
        if ($size !== null && ($size !== $meta['size'] || $generated !== $meta['generatedAt'])) fail('Dane Project-GC zmieniły się podczas pobierania');
        $size = $meta['size'];
        $generated = $meta['generatedAt'];
        if (count($rows) !== min(50, $size - $skip)) fail('Niekompletna strona danych Project-GC');
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['key'] ?? null) || !str_starts_with($row['key'], $source['region'] . ' / ') || isset($seen[$row['key']]) || !is_int($row['cnt'] ?? null) || $row['cnt'] < 0) fail('Niepoprawny obszar w danych Project-GC');
            $seen[$row['key']] = true;
            $value += $row['cnt'];
        }
    } while (count($seen) < $size);
    return ['source' => $source, 'value' => $value, 'url' => 'https://project-gc.com/Statistics/GeocachesPerArea?' . $query, 'generated_at' => gmdate('c', $generated), 'fetched_at' => gmdate('c')];
}

function importPloteczki(array $source): array {
    $path = $source['path'];
    if (str_starts_with($path, '/') || str_contains($path, '..')) fail('Ścieżka importu musi być względna względem repozytorium');
    $data = jsonFile(dirname(ROOT) . '/' . $path);
    $rows = $data['data'] ?? null;
    if (!is_array($rows) || !array_is_list($rows) || !$rows) fail('Brak przygotowanych wyników Ploteczek');
    $value = 0;
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['profile']['username'] ?? null) || trim($row['profile']['username']) === '' || !is_int($row['cnt'] ?? null) || $row['cnt'] < 0) fail('Niepoprawny wynik Ploteczek');
        $value += $row['cnt'];
    }
    return ['source' => $source, 'value' => $value, 'fetched_at' => gmdate('c')];
}

function pgcRequest(string $url, string $session, ?array $payload = null): array {
    $curl = curl_init($url);
    $headers = ['Accept: application/json', 'Cookie: pgc_uid=35530131; PHPSESSID=' . $session];
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($body) || $status !== 200) fail('Project-GC jest niedostępny lub odrzucił żądanie; sprawdź sesję i połączenie');
    try { $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { fail('Project-GC zwrócił niepoprawną odpowiedź; sprawdź sesję'); }
    if (!is_array($response) || ($response['ok'] ?? null) !== true || !is_array($response['dataset'] ?? null)) fail('Project-GC nie zwrócił danych rankingu; sprawdź sesję i filtry');
    return $response['dataset'];
}

function fetchRanking(array $definition, string $session): array {
    $source = $definition['source'];
    $filters = ['filter_prr_country' => $source['country'], 'filter_prr_region' => $source['region'], 'filter_ld_fromDate' => $source['from'], 'filter_ld_toDate' => $source['to'], 'submit' => 'Filter'];
    $query = http_build_query($filters);
    $dataset = pgcRequest('https://project-gc.com/ajax/top-lists.php', $session, ['baseType' => 'TopFinders', 'args' => $query]);
    $datasetId = $dataset['id'] ?? null;
    if (!is_string($datasetId) && !is_int($datasetId)) fail('Project-GC nie zwrócił identyfikatora rankingu');
    $rows = [];
    $size = null;
    $generated = null;
    $previousRank = null;
    $needed = $definition['display']['top'];
    do {
        $skip = count($rows);
        $page = pgcRequest('https://project-gc.com/ajax/top-lists.php?' . http_build_query(['datasetId' => $datasetId, 'skip' => $skip, 'take' => 30]), $session);
        $meta = $page['metadata'] ?? null;
        $data = $page['data'] ?? null;
        if (!is_array($meta) || ($meta['baseType'] ?? null) !== 'TopFinders' || !is_int($meta['size'] ?? null) || $meta['size'] < 0 || !is_int($meta['generatedAt'] ?? null) || ($meta['skip'] ?? null) !== $skip || !is_array($data) || !array_is_list($data)) fail('Niepoprawna strona rankingu Project-GC');
        if (($meta['args']['filter_prr']['country'] ?? null) !== $source['country'] || ($meta['args']['filter_prr']['region'] ?? null) !== $source['region'] || ($meta['args']['filter_ld']['fromDate'] ?? null) !== $source['from'] || ($meta['args']['filter_ld']['toDate'] ?? null) !== $source['to']) fail('Zakres odpowiedzi Project-GC nie odpowiada definicji');
        if ($size !== null && ($size !== $meta['size'] || $generated !== $meta['generatedAt'])) fail('Ranking zmienił się podczas pobierania');
        $size = $meta['size'];
        $generated = $meta['generatedAt'];
        if (count($data) !== min(30, $size - $skip)) fail('Niekompletna strona rankingu Project-GC');
        foreach ($data as $row) {
            if (!is_array($row) || !is_int($row['rank'] ?? null) || !is_int($row['profile']['id'] ?? null) || $row['profile']['id'] < 1 || !is_string($row['profile']['username'] ?? null) || $row['profile']['username'] === '' || !is_int($row['cnt'] ?? null) || $row['cnt'] < 0) fail('Niepoprawny wiersz rankingu Project-GC');
            $previous = $rows ? $rows[count($rows) - 1]['value'] : null;
            $expectedRank = $previous === $row['cnt'] ? $previousRank : count($rows) + 1;
            if (($previous !== null && $row['cnt'] > $previous) || $row['rank'] !== $expectedRank) fail('Niepoprawna kolejność rankingu Project-GC');
            $previousRank = $row['rank'];
            $rows[] = ['id' => $row['profile']['id'], 'name' => $row['profile']['username'], 'value' => $row['cnt']];
        }
    } while (count($rows) < $needed && count($rows) < $size);
    if (!$rows) fail('Ranking jest pusty; nie zastąpiono poprzednich danych');
    if (count(array_unique(array_column($rows, 'id'))) !== count($rows)) fail('Powtórzony profil w rankingu');
    return ['source' => $source, 'url' => 'https://project-gc.com/Statistics/TopFinders?' . $query, 'generated_at' => gmdate('c', $generated), 'fetched_at' => gmdate('c'), 'total' => $size, 'partial' => count($rows) < $size, 'rows' => $rows];
}

function refreshStatistics(string $year, array $ids, string $config): void {
    [$dir] = edition($year);
    $definitions = statisticsDefinitions($dir);
    if (!$definitions) fail('Brak zdefiniowanych statystyk');
    if (!$ids) $ids = array_keys($definitions);
    foreach ($ids as $id) if (!isset($definitions[$id])) fail("Nieznana statystyka: $id");
    $failed = false;
    foreach (array_unique($ids) as $id) {
        $path = "$dir/snapshots/$id.json";
        try {
            $source = $definitions[$id]['source'];
            $kind = $source['kind'];
            if ($kind === 'manual') {
                echo "$id: wartość ręczna pozostaje w konfiguracji\n";
                continue;
            }
            if ($kind === 'local-ploteczki') {
                $snapshot = importPloteczki($source);
            } else {
                $pdo = db($config);
                try {
                    $session = $pdo->query("SELECT value FROM geopulse_config WHERE name = 'PGC_PHPSESSID'")->fetchColumn();
                    $pdo->rollBack();
                } catch (Throwable $e) { fail('Nie udało się odczytać sesji Project-GC z bazy'); }
                if (!is_string($session) || !preg_match('/^[a-zA-Z0-9,-]+$/D', $session)) fail('Brak poprawnej zapisanej sesji Project-GC');
                $snapshot = $kind === 'project-gc-area-count' ? fetchAreaCount($source, $session) : fetchRanking($definitions[$id], $session);
            }
            if (!is_dir("$dir/snapshots") && !mkdir("$dir/snapshots", 0775, true) && !is_dir("$dir/snapshots")) fail('Nie można utworzyć katalogu snapshotów');
            $tmp = tempnam("$dir/snapshots", '.ranking-');
            if ($tmp === false) fail('Nie można przygotować snapshotu');
            try {
                $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) fail('Nie można zapisać snapshotu');
            } finally { if (is_file($tmp)) unlink($tmp); }
            echo "$id: zaktualizowano " . (isset($snapshot['rows']) ? count($snapshot['rows']) . " z {$snapshot['total']} pozycji" : 'wartość ' . $snapshot['value']) . "\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, "$id: " . (is_file($path) ? 'zachowano poprzednie dane' : 'dane niedostępne') . " — {$e->getMessage()}\n");
        }
    }
    if ($failed) fail('Nie wszystkie statystyki zostały odświeżone');
}

function statisticSlide(string $dir, string $id, array $definition): string {
    $source = $definition['source'];
    if ($source['kind'] === 'project-gc-top-finders') return rankingSlide($dir, $id, $definition);
    $title = escape($definition['display']['title']);
    if ($source['kind'] === 'manual') {
        $value = $source['value'];
        $reference = $source['reference'];
        $date = $source['as_of'];
    } else {
        $path = "$dir/snapshots/$id.json";
        if (!is_file($path)) {
            fwrite(STDERR, "$id: dane niedostępne; uruchom odświeżanie\n");
            return "<section><h2>$title</h2><p>Dane niedostępne</p></section>";
        }
        $snapshot = jsonFile($path);
        if (($snapshot['source'] ?? null) !== $source || !is_int($snapshot['value'] ?? null) || $snapshot['value'] < 0) fail("Niepoprawny lub nieaktualny snapshot $id");
        $value = $snapshot['value'];
        $reference = $source['kind'] === 'local-ploteczki' ? $source['reference'] : 'Project-GC';
        $date = $source['kind'] === 'local-ploteczki' ? $source['as_of'] : text($snapshot['generated_at'] ?? null, "$id.generated_at");
        if ($source['kind'] === 'project-gc-area-count') {
            $url = text($snapshot['url'] ?? null, "$id.url");
            if (!str_starts_with($url, 'https://project-gc.com/Statistics/GeocachesPerArea?')) fail("Niepoprawne źródło $id");
            $reference = '<a href="' . escape($url) . '">Project-GC</a>';
        }
    }
    if ($source['kind'] !== 'project-gc-area-count') $reference = escape($reference);
    return '<section class="numeric"><h2>' . $title . '</h2><p class="numeric-value fragment custom">' . $value . '</p><p class="numeric-unit">' . escape($definition['display']['unit']) . '</p><small class="numeric-source">' . $reference . ' · ' . escape($date) . '</small></section>';
}

function rankingSlide(string $dir, string $id, array $definition): string {
    $path = "$dir/snapshots/$id.json";
    $title = escape($definition['display']['title']);
    if (!is_file($path)) {
        fwrite(STDERR, "$id: dane niedostępne; uruchom odświeżanie\n");
        return "<section><h2>$title</h2><p>Dane niedostępne</p></section>";
    }
    $snapshot = jsonFile($path);
    if (($snapshot['source'] ?? null) !== $definition['source']) fail("Snapshot $id dotyczy innego zakresu; odśwież statystykę");
    $rows = $snapshot['rows'] ?? null;
    if (!is_array($rows) || !array_is_list($rows) || !$rows || !is_int($snapshot['total'] ?? null) || $snapshot['total'] < count($rows) || !is_bool($snapshot['partial'] ?? null) || $snapshot['partial'] !== (count($rows) < $snapshot['total'])) fail("Niepoprawny snapshot $id");
    foreach ($rows as $row) if (!is_array($row) || !is_int($row['id'] ?? null) || !is_string($row['name'] ?? null) || !is_int($row['value'] ?? null) || $row['value'] < 0) fail("Niepoprawny wiersz snapshotu $id");
    $url = text($snapshot['url'] ?? null, "$id.url");
    if (!str_starts_with($url, 'https://project-gc.com/Statistics/TopFinders?')) fail("Niepoprawne źródło snapshotu $id");
    $date = text($snapshot['generated_at'] ?? null, "$id.generated_at");
    $selected = array_slice($rows, 0, $definition['display']['top']);
    if (count($selected) < min($definition['display']['top'], $snapshot['total'])) fwrite(STDERR, "$id: snapshot zawiera za mało pozycji dla wybranego Top; odśwież statystykę\n");
    $max = max(1, max(array_column($selected, 'value')));
    $perSlide = $definition['display']['per_slide'] ?? 20;
    $slides = '';
    foreach (array_chunk($selected, $perSlide) as $page => $chunk) {
        $bars = '';
        foreach ($chunk as $index => $row) $bars .= '<li><span class="person">' . avatarHtml($dir, $row['id']) . '<span class="person-name">' . escape($row['name']) . '</span></span><div class="bar"><i style="width:' . round(100 * $row['value'] / $max, 2) . '%;--bar-index:' . $index . '"></i></div><b>' . $row['value'] . '</b></li>';
        $range = count($selected) > $perSlide ? ' · ' . ($page * $perSlide + 1) . '–' . ($page * $perSlide + count($chunk)) : '';
        $unit = $definition['display']['unit'] !== '' ? '<p>' . escape($definition['display']['unit']) . '</p>' : '';
        $slides .= '<section class="ranking"><h2>' . $title . $range . '</h2>' . $unit . '<ol>' . $bars . '</ol><small><a href="' . escape($url) . '">Project-GC</a> · wygenerowano ' . escape($date) . '</small></section>';
    }
    return $slides;
}
