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
        if (!is_array($source) || ($source['kind'] ?? null) !== 'project-gc-top-finders' || !is_array($display)) fail("Niepoprawna definicja statystyki $id");
        foreach (['country', 'region', 'from', 'to'] as $key) text($source[$key] ?? null, "$id.source.$key");
        foreach (['from', 'to'] as $key) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $source[$key]);
            if (!$date || $date->format('Y-m-d') !== $source[$key]) fail("Niepoprawna data $id.source.$key");
        }
        if ($source['from'] > $source['to']) fail("Niepoprawny okres statystyki $id");
        text($display['title'] ?? null, "$id.display.title");
        text($display['unit'] ?? null, "$id.display.unit", false);
        if (!is_int($display['top'] ?? null) || $display['top'] < 1 || $display['top'] > 300) fail("Top statystyki $id musi wynosić od 1 do 300");
        $perSlide = $display['per_slide'] ?? 20;
        if (!is_int($perSlide) || $perSlide < 1 || $perSlide > 30) fail("Liczba pozycji na slajdzie $id musi wynosić od 1 do 30");
    }
    return $definitions;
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
    $pdo = db($config);
    try {
        $session = $pdo->query("SELECT value FROM geopulse_config WHERE name = 'PGC_PHPSESSID'")->fetchColumn();
        $pdo->rollBack();
    } catch (Throwable $e) { fail('Nie udało się odczytać sesji Project-GC z bazy'); }
    if (!is_string($session) || !preg_match('/^[a-zA-Z0-9,-]+$/D', $session)) fail('Brak poprawnej zapisanej sesji Project-GC');
    $failed = false;
    foreach (array_unique($ids) as $id) {
        $path = "$dir/snapshots/$id.json";
        try {
            $snapshot = fetchRanking($definitions[$id], $session);
            if (!is_dir("$dir/snapshots") && !mkdir("$dir/snapshots", 0775, true) && !is_dir("$dir/snapshots")) fail('Nie można utworzyć katalogu snapshotów');
            $tmp = tempnam("$dir/snapshots", '.ranking-');
            if ($tmp === false) fail('Nie można przygotować snapshotu');
            try {
                $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) fail('Nie można zapisać snapshotu');
            } finally { if (is_file($tmp)) unlink($tmp); }
            echo "$id: zaktualizowano " . count($snapshot['rows']) . " z {$snapshot['total']} pozycji\n";
        } catch (Throwable $e) {
            $failed = true;
            fwrite(STDERR, "$id: " . (is_file($path) ? 'zachowano poprzednie dane' : 'dane niedostępne') . " — {$e->getMessage()}\n");
        }
    }
    if ($failed) fail('Nie wszystkie statystyki zostały odświeżone');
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
