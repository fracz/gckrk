<?php
declare(strict_types=1);

function rankingPeriods(): array {
    return [
        'TopFinders' => 'log', 'TopHidden' => 'hidden', 'TopFTF' => 'published',
        'TopNumCountries' => 'log', 'TopRegionFinders' => 'log', 'TopCountyFinders' => 'log',
        'TopHiddenMonthLoggers' => 'log', 'TopFPLogged' => 'log', 'TopFPHIndex' => 'hidden',
        'TopMDCachingPoints' => 'current', 'TopLogImageUploaders' => 'log',
        'TopPointsDay' => 'log', 'TopGeocachesMonth' => 'log', 'TopFoundPercent' => 'current',
    ];
}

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
        $comparison = $definition['comparison'] ?? false;
        if (!is_bool($comparison)) fail("Pole $id.comparison musi być wartością logiczną");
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
        if ($kind === 'project-gc-geocache-ranking') {
            validateGeocacheRankingDefinition($source, $display, $id);
            continue;
        }
        if (!in_array($kind, ['project-gc-top-finders', 'project-gc-profile-ranking', 'project-gc-area-count'], true)) fail("Nieznany rodzaj statystyki $id");
        text($source['country'] ?? null, "$id.source.country");
        if (isset($source['region'])) text($source['region'], "$id.source.region");
        $current = $kind === 'project-gc-profile-ranking' && ($source['period_semantics'] ?? null) === 'current';
        if ($current && (isset($source['from']) || isset($source['to']))) fail("Bieżący ranking $id nie przyjmuje okresu");
        if (!$current) {
            foreach (['region', 'from', 'to'] as $key) text($source[$key] ?? null, "$id.source.$key");
            foreach (['from', 'to'] as $key) {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $source[$key]);
                if (!$date || $date->format('Y-m-d') !== $source[$key]) fail("Niepoprawna data $id.source.$key");
            }
            if ($source['from'] > $source['to']) fail("Niepoprawny okres statystyki $id");
        }
        if ($kind === 'project-gc-area-count') {
            if (!is_array($source['types'] ?? null) || !array_is_list($source['types']) || !$source['types']) fail("Podaj typy keszy $id");
            foreach ($source['types'] as $type) text($type, "$id.source.types");
            if (array_key_exists('county', $source)) text($source['county'], "$id.source.county");
            continue;
        }
        if ($kind === 'project-gc-profile-ranking') {
            if (!array_key_exists($source['base_type'] ?? '', rankingPeriods())) fail("Nieznana rodzina rankingu $id");
            $period = rankingPeriods()[$source['base_type']];
            if (($source['period_semantics'] ?? null) !== $period || !is_bool($source['comparable'] ?? null)) fail("Niepoprawne metadane okresu rankingu $id");
            if ($period === 'current' && $source['comparable']) fail("Bieżący ranking $id nie obsługuje porównania historycznego");
            $filters = $source['filters'] ?? [];
            if (!is_array($filters)) fail("Niepoprawne filtry $id");
            $allowed = ['filter_crc_country', 'filter_crc_region', 'filter_crc_county', 'filter_ts_type', 'filter_ts_size', 'filter_hd_fromDate', 'filter_hd_toDate', 'filter_cf_customFilter'];
            foreach ($filters as $key => $value) {
                if (!in_array($key, $allowed, true)) fail("Nieznany filtr $id: $key");
                if (in_array($key, ['filter_ts_type', 'filter_ts_size'], true)) {
                    if (!is_array($value) || !array_is_list($value) || !$value) fail("Niepoprawna lista filtra $id: $key");
                    foreach ($value as $item) text($item, "$id.$key");
                } else text($value, "$id.$key");
            }
            if (isset($filters['filter_crc_region']) && !isset($filters['filter_crc_country']) || isset($filters['filter_crc_county']) && !isset($filters['filter_crc_region'])) fail("Niepełny obszar kesza $id");
            if ($source['base_type'] === 'TopHidden' && (isset($filters['filter_hd_fromDate']) || isset($filters['filter_hd_toDate']))) fail("Powielony okres ukrycia $id");
        }
        if (isset($display['reveal_labels']) && !is_bool($display['reveal_labels'])) fail("Niepoprawne odsłanianie etykiet $id");
        if (!is_int($display['top'] ?? null) || $display['top'] < 1 || $display['top'] > 300) fail("Top statystyki $id musi wynosić od 1 do 300");
        $perSlide = $display['per_slide'] ?? 20;
        if (!is_int($perSlide) || $perSlide < 1 || $perSlide > 30) fail("Liczba pozycji na slajdzie $id musi wynosić od 1 do 30");
        if (!in_array($display['comparison_style'] ?? 'inline', ['inline', 'movement'], true)) fail("Nieznany sposób porównania rankingu $id");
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
    $countyFound = false;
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
            if (!isset($source['county']) || $row['key'] === $source['region'] . ' / ' . $source['county']) {
                $value += $row['cnt'];
                $countyFound = true;
            }
        }
    } while (count($seen) < $size);
    if (isset($source['county']) && !$countyFound) fail('Nie znaleziono wybranego obszaru w danych Project-GC; jego wynik jest niedostępny');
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
    if ($status === 400 || $status === 403) fail("Project-GC odrzucił żądanie (HTTP $status); sprawdź dostępność i wartości filtrów oraz sesję");
    if (!is_string($body) || $status !== 200) fail('Project-GC jest niedostępny lub odrzucił żądanie; sprawdź sesję i połączenie');
    try { $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { fail('Project-GC zwrócił niepoprawną odpowiedź; sprawdź sesję'); }
    if (!is_array($response) || ($response['ok'] ?? null) !== true || !is_array($response['dataset'] ?? null)) fail('Project-GC nie zwrócił danych rankingu; sprawdź sesję i filtry');
    return $response['dataset'];
}

function fetchRanking(array $definition, string $session): array {
    $source = $definition['source'];
    $base = $source['base_type'] ?? 'TopFinders';
    $period = ['log' => 'ld', 'hidden' => 'hd', 'published' => 'pd', 'current' => null][rankingPeriods()[$base]];
    $filters = ['filter_prr_country' => $source['country']];
    if (isset($source['region'])) $filters['filter_prr_region'] = $source['region'];
    if ($period !== null) $filters += ["filter_{$period}_fromDate" => $source['from'], "filter_{$period}_toDate" => $source['to']];
    $filters += ($source['filters'] ?? []) + ['submit' => 'Filter'];
    $expected = [];
    foreach ($filters as $key => $value) {
        if (!str_starts_with($key, 'filter_')) continue;
        [, $group, $field] = explode('_', $key, 3);
        if ($key === 'filter_cf_customFilter') $field = 'customFilterId';
        $expected["filter_$group"][$field] = $value;
    }
    $query = http_build_query($filters);
    $dataset = pgcRequest('https://project-gc.com/ajax/top-lists.php', $session, ['baseType' => $base, 'args' => $query]);
    $datasetId = $dataset['id'] ?? null;
    if (!is_string($datasetId) && !is_int($datasetId)) fail('Project-GC nie zwrócił identyfikatora rankingu');
    $rows = [];
    $size = null;
    $generated = null;
    $previousRank = null;
    $needed = 300;
    do {
        $skip = count($rows);
        $page = pgcRequest('https://project-gc.com/ajax/top-lists.php?' . http_build_query(['datasetId' => $datasetId, 'skip' => $skip, 'take' => 30]), $session);
        $meta = $page['metadata'] ?? null;
        $data = $page['data'] ?? null;
        if (!is_array($meta) || ($meta['baseType'] ?? null) !== $base || !is_int($meta['size'] ?? null) || $meta['size'] < 0 || !is_int($meta['generatedAt'] ?? null) || ($meta['skip'] ?? null) !== $skip || !is_array($data) || !array_is_list($data)) fail('Niepoprawna strona rankingu Project-GC');
        $actual = array_filter($meta['args'] ?? [], fn($key) => str_starts_with((string)$key, 'filter_'), ARRAY_FILTER_USE_KEY);
        if ($actual != $expected) fail('Zakres odpowiedzi Project-GC nie odpowiada definicji');
        if ($size !== null && ($size !== $meta['size'] || $generated !== $meta['generatedAt'])) fail('Ranking zmienił się podczas pobierania');
        $size = $meta['size'];
        $generated = $meta['generatedAt'];
        if (count($data) !== min(30, $size - $skip)) fail('Niekompletna strona rankingu Project-GC');
        foreach ($data as $row) {
            $number = $row['cnt'] ?? null;
            $fractional = in_array($base, ['TopMDCachingPoints', 'TopPointsDay', 'TopFoundPercent'], true);
            if (!is_array($row) || !is_int($row['rank'] ?? null) || !is_int($row['profile']['id'] ?? null) || $row['profile']['id'] < 1 || !is_string($row['profile']['username'] ?? null) || $row['profile']['username'] === '' || !(is_int($number) || ($fractional && is_float($number))) || !is_finite((float)$number) || $number < 0 || ($base === 'TopFoundPercent' && $number > 100)) fail('Niepoprawny wiersz rankingu Project-GC');
            $previous = $rows ? $rows[count($rows) - 1]['value'] : null;
            $expectedRank = $previous !== null && $previous == $row['cnt'] ? $previousRank : count($rows) + 1;
            if (($previous !== null && $row['cnt'] > $previous) || $row['rank'] !== $expectedRank) fail('Niepoprawna kolejność rankingu Project-GC');
            $previousRank = $row['rank'];
            $entry = ['id' => $row['profile']['id'], 'name' => $row['profile']['username'], 'value' => $row['cnt']];
            if (in_array($base, ['TopPointsDay', 'TopGeocachesMonth'], true)) {
                $label = $row['extra']['_labelOverride'] ?? null;
                if (!is_string($label) || !preg_match('/^' . preg_quote($entry['name'], '/') . ' \(([0-9]{4}-[0-9]{2}' . ($base === 'TopPointsDay' ? '-[0-9]{2}' : '') . ')\)$/uD', $label, $match)) fail('Brak daty wyniku rankingu Project-GC');
                $entry['achievement_date'] = $match[1];
            }
            $rows[] = $entry;
        }
    } while (count($rows) < $needed && count($rows) < $size);
    if (!$rows) fail('Ranking jest pusty; nie zastąpiono poprzednich danych');
    if (count(array_unique(array_column($rows, 'id'))) !== count($rows)) fail('Powtórzony profil w rankingu');
    return ['source' => $source, 'url' => 'https://project-gc.com/Statistics/' . $base . '?' . $query, 'generated_at' => gmdate('c', $generated), 'fetched_at' => gmdate('c'), 'total' => $size, 'partial' => count($rows) < $size, 'rows' => $rows];
}

function previousYearSource(array $source): array {
    $year = (int)substr($source['from'], 0, 4) - 1;
    $source['from'] = sprintf('%04d-01-01', $year);
    $source['to'] = sprintf('%04d-12-31', $year);
    return $source;
}

function validateComparison(array $definition, string $id, string $year): void {
    if (!($definition['comparison'] ?? false)) return;
    $source = $definition['source'];
    if (!in_array($source['kind'], ['project-gc-top-finders', 'project-gc-area-count'], true)) fail("Porównanie $id nie obsługuje historycznych danych tego źródła");
    if (!preg_match('/^[0-9]{4}$/D', $year) || (int)$year < 2 || ($source['from'] ?? null) !== "$year-01-01" || ($source['to'] ?? null) !== "$year-12-31") fail("Porównanie $id wymaga pełnego okresu roku edycji");
}

function validComparisonSide(array $snapshot, array $source): bool {
    if (($snapshot['source'] ?? null) !== $source || !is_string($snapshot['generated_at'] ?? null) || !is_string($snapshot['fetched_at'] ?? null)) return false;
    if ($source['kind'] === 'project-gc-area-count') return is_int($snapshot['value'] ?? null) && $snapshot['value'] >= 0;
    $rows = $snapshot['rows'] ?? null;
    if (!is_array($rows) || !array_is_list($rows) || !$rows || !is_int($snapshot['total'] ?? null) || $snapshot['total'] < count($rows) || !is_bool($snapshot['partial'] ?? null) || $snapshot['partial'] !== (count($rows) < $snapshot['total'])) return false;
    $ids = [];
    $lastValue = null;
    foreach ($rows as $row) {
        if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] < 1 || isset($ids[$row['id']]) || !is_string($row['name'] ?? null) || $row['name'] === '' || !is_int($row['value'] ?? null) || $row['value'] < 0) return false;
        if ($lastValue !== null && $row['value'] > $lastValue) return false;
        $ids[$row['id']] = true;
        $lastValue = $row['value'];
    }
    return true;
}

function comparisonPrevious(array $snapshot, array $definition): ?array {
    if (!($definition['comparison'] ?? false)) return null;
    $previous = $snapshot['comparison']['previous'] ?? null;
    return is_array($previous) && validComparisonSide($snapshot, $definition['source']) && validComparisonSide($previous, previousYearSource($definition['source'])) ? $previous : null;
}

function rankingPositions(array $rows): array {
    $positions = [];
    $lastValue = null;
    $rank = 0;
    foreach ($rows as $index => $row) {
        if ($lastValue === null || $row['value'] != $lastValue) $rank = $index + 1;
        $positions[$row['id']] = ['rank' => $rank, 'value' => $row['value']];
        $lastValue = $row['value'];
    }
    return $positions;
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
            validateComparison($definitions[$id], $id, $year);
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
                $snapshot = match ($kind) {
                    'project-gc-area-count' => fetchAreaCount($source, $session),
                    'project-gc-geocache-ranking' => fetchGeocacheRanking($source, $session),
                    default => fetchRanking($definitions[$id], $session),
                };
                if ($definitions[$id]['comparison'] ?? false) {
                    $previousDefinition = $definitions[$id];
                    $previousDefinition['source'] = previousYearSource($source);
                    if ($kind === 'project-gc-top-finders') $previousDefinition['display']['top'] = 300;
                    $previous = $kind === 'project-gc-area-count' ? fetchAreaCount($previousDefinition['source'], $session) : fetchRanking($previousDefinition, $session);
                    $snapshot['comparison'] = ['previous' => $previous];
                }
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
            $retained = 'dane niedostępne';
            if (is_file($path)) {
                try {
                    $old = jsonFile($path);
                    $date = $old['generated_at'] ?? $old['fetched_at'] ?? null;
                    if (($definitions[$id]['comparison'] ?? false)) {
                        $previous = comparisonPrevious($old, $definitions[$id]);
                        if (($old['source'] ?? null) === $definitions[$id]['source'] && $previous !== null && is_string($date)) $retained = 'zachowano poprzednią parę: ' . $date . ' / ' . $previous['generated_at'];
                    } else {
                        $retained = 'zachowano poprzednie dane' . (is_string($date) ? ' z ' . $date : '');
                    }
                } catch (Throwable $ignored) {}
            }
            fwrite(STDERR, "$id: $retained — {$e->getMessage()}\n");
        }
    }
    if ($failed) fail('Nie wszystkie statystyki zostały odświeżone');
}

function statisticSlide(string $dir, string $id, array $definition): string {
    validateComparison($definition, $id, basename($dir));
    $source = $definition['source'];
    if ($source['kind'] === 'project-gc-geocache-ranking') return geocacheRankingSlide($dir, $id, $definition);
    if (in_array($source['kind'], ['project-gc-top-finders', 'project-gc-profile-ranking'], true)) return rankingSlide($dir, $id, $definition);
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
        $previous = comparisonPrevious($snapshot, $definition);
        if (($definition['comparison'] ?? false) && $previous === null) {
            fwrite(STDERR, "$id: kompletna para porównania niedostępna; uruchom odświeżanie\n");
            return "<section><h2>$title</h2><p>Dane niedostępne</p></section>";
        }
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
    $comparisonHtml = '';
    if (isset($previous)) {
        $comparisonHtml = '<p class="comparison-detail">Poprzedni rok</p><p class="comparison-result fragment custom" data-fragment-index="1">' . $previous['value'] . '</p>';
    }
    return '<section class="numeric"><h2>' . $title . '</h2><p class="numeric-value fragment custom" data-fragment-index="0">' . $value . '</p><p class="numeric-unit">' . escape($definition['display']['unit']) . '</p>' . $comparisonHtml . '<small class="numeric-source">' . $reference . ' · ' . escape($date) . '</small></section>';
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
    $previous = comparisonPrevious($snapshot, $definition);
    if (($definition['comparison'] ?? false) && $previous === null) {
        fwrite(STDERR, "$id: kompletna para porównania niedostępna; uruchom odświeżanie\n");
        return "<section><h2>$title</h2><p>Dane niedostępne</p></section>";
    }
    $previousPositions = $previous !== null ? rankingPositions($previous['rows']) : [];
    $rows = $snapshot['rows'] ?? null;
    if (!is_array($rows) || !array_is_list($rows) || !$rows || !is_int($snapshot['total'] ?? null) || $snapshot['total'] < count($rows) || !is_bool($snapshot['partial'] ?? null) || $snapshot['partial'] !== (count($rows) < $snapshot['total'])) fail("Niepoprawny snapshot $id");
    foreach ($rows as $row) if (!is_array($row) || !is_int($row['id'] ?? null) || !is_string($row['name'] ?? null) || !(is_int($row['value'] ?? null) || is_float($row['value'] ?? null)) || !is_finite((float)$row['value']) || $row['value'] < 0) fail("Niepoprawny wiersz snapshotu $id");
    $url = text($snapshot['url'] ?? null, "$id.url");
    $base = $definition['source']['base_type'] ?? 'TopFinders';
    if (!str_starts_with($url, 'https://project-gc.com/Statistics/' . $base . '?')) fail("Niepoprawne źródło snapshotu $id");
    $date = text($snapshot['generated_at'] ?? null, "$id.generated_at");
    $selected = array_slice($rows, 0, $definition['display']['top']);
    $currentPositions = rankingPositions($rows);
    if (count($selected) < min($definition['display']['top'], $snapshot['total'])) fwrite(STDERR, "$id: snapshot zawiera za mało pozycji dla wybranego Top; odśwież statystykę\n");
    $max = max(1, max(array_column($selected, 'value')));
    $perSlide = $definition['display']['per_slide'] ?? 20;
    $movement = $previous !== null && ($definition['display']['comparison_style'] ?? 'inline') === 'movement';
    if ($previous !== null && !$movement) $perSlide = min($perSlide, 15);
    $slides = '';
    foreach (array_chunk($selected, $perSlide) as $page => $chunk) {
        $range = count($selected) > $perSlide ? ' · ' . ($page * $perSlide + 1) . '–' . ($page * $perSlide + count($chunk)) : '';
        $unit = $definition['display']['unit'] !== '' ? '<p>' . escape($definition['display']['unit']) . '</p>' : '';
        $modes = $movement ? ($page === 0 ? ['plain', 'movement'] : ['movement']) : [$previous !== null ? 'inline' : 'plain'];
        foreach ($modes as $mode) {
            $bars = '';
            foreach ($chunk as $index => $row) {
                $comparison = '';
                $prior = $previousPositions[$row['id']] ?? null;
                if ($mode === 'inline') {
                    $comparison = '<span class="comparison">' . escape($prior !== null ? ' (' . $prior['value'] . ')' : ' (brak danych)') . '</span>';
                } elseif ($mode === 'movement') {
                    if ($prior === null) {
                        $comparison = '<span class="comparison"> · brak danych</span>';
                    } else {
                        $delta = $row['value'] - $prior['value'];
                        $move = $prior['rank'] - $currentPositions[$row['id']]['rank'];
                        $arrow = $move > 0 ? '↑' : ($move < 0 ? '↓' : '↔');
                        $deltaClass = $delta > 0 ? 'positive' : ($delta < 0 ? 'negative' : 'neutral');
                        $moveClass = $move > 0 ? 'positive' : ($move < 0 ? 'negative' : 'neutral');
                        $comparison = '<span class="comparison"> · <span class="' . $deltaClass . '">' . ($delta > 0 ? '+' : '') . $delta . '</span> · <span class="' . $moveClass . '">' . $arrow . abs($move) . '</span></span>';
                    }
                }
                $reveal = ($definition['display']['reveal_labels'] ?? false) ? ' class="fragment" data-fragment-index="' . $index . '"' : '';
                $person = ($definition['display']['reveal_labels'] ?? false) ? ' class="person fragment" data-fragment-index="' . $index . '"' : ' class="person"';
                $label = $row['name'] . (isset($row['achievement_date']) ? ' (' . text($row['achievement_date'], "$id.achievement_date") . ')' : '');
                $value = str_replace('.', ',', (string)$row['value']) . ($base === 'TopFoundPercent' ? '%' : '');
                $bars .= '<li><span' . $person . '>' . avatarHtml($dir, $row['id']) . '<span class="person-name">' . escape($label) . '</span></span><div class="bar"><i style="width:' . round(100 * $row['value'] / $max, 2) . '%;--bar-index:' . $index . '"></i></div><b' . $reveal . '>' . $value . $comparison . '</b></li>';
            }
            $compared = $mode !== 'plain';
            $legend = $mode === 'inline' ? ' · w nawiasie poprzedni rok' : '';
            $heading = $title . ($mode === 'movement' ? ' · porównanie do ' . escape(substr($previous['source']['from'], 0, 4)) : '') . $range;
            $slides .= '<section class="ranking' . ($compared ? ' ranking-comparison' : '') . '"><h2>' . $heading . '</h2>' . $unit . '<ol>' . $bars . '</ol><small><a href="' . escape($url) . '">Project-GC</a> · wygenerowano ' . escape($date) . $legend . '</small></section>';
        }
    }
    return $slides;
}

function validateGeocacheRankingDefinition(array $source, array $display, string $id): void {
    $base = $source['base_type'] ?? null;
    if (!in_array($base, ['TopLoggedGeocaches', 'TopFavWilson'], true)) fail("Nieznana rodzina rankingu keszy $id");
    foreach (['country', 'region'] as $key) text($source[$key] ?? null, "$id.source.$key");
    $period = $base === 'TopFavWilson' ? 'current-hidden-cohort' : 'log';
    if (($source['period_semantics'] ?? null) !== $period || !is_bool($source['comparable'] ?? null) || ($base === 'TopFavWilson' && $source['comparable'])) fail("Niepoprawne metadane okresu $id");
    foreach (['log', 'hidden'] as $type) {
        $from = $source[$type . '_from'] ?? null;
        $to = $source[$type . '_to'] ?? null;
        $required = $type === 'log' ? $base === 'TopLoggedGeocaches' : $base === 'TopFavWilson';
        if ($required || $from !== null || $to !== null) {
            foreach (['from' => $from, 'to' => $to] as $end => $value) {
                if (!is_string($value) || !($date = DateTimeImmutable::createFromFormat('!Y-m-d', $value)) || $date->format('Y-m-d') !== $value) fail("Niepoprawna data $id.$type" . "_$end");
            }
            if ($from > $to) fail("Niepoprawny okres $id.$type");
        }
        if ($type === 'log' && $base === 'TopFavWilson' && ($from !== null || $to !== null)) fail("Wilson nie obsługuje okresu logów $id");
    }
    if (!is_int($display['top'] ?? null) || $display['top'] < 1 || $display['top'] > 300) fail("Niepoprawny Top $id");
    if (!in_array($display['style'] ?? null, ['bar', 'list'], true)) fail("Niepoprawny styl rankingu $id");
    $perSlide = $display['per_slide'] ?? 6;
    if (!is_int($perSlide) || $perSlide < 1 || $perSlide > 10) fail("Niepoprawna liczba keszy na slajdzie $id");
}

function fetchGeocacheRanking(array $source, string $session): array {
    $base = $source['base_type'];
    $filters = ['filter_crc_country' => $source['country'], 'filter_crc_region' => $source['region']];
    foreach (['log' => 'ld', 'hidden' => 'hd'] as $type => $key) {
        if (isset($source[$type . '_from'])) {
            $filters["filter_{$key}_fromDate"] = $source[$type . '_from'];
            $filters["filter_{$key}_toDate"] = $source[$type . '_to'];
        }
    }
    $expected = [];
    foreach ($filters as $key => $value) {
        [, $group, $field] = explode('_', $key, 3);
        $expected["filter_$group"][$field] = $value;
    }
    $query = http_build_query($filters + ['submit' => 'Filter']);
    $dataset = pgcRequest('https://project-gc.com/ajax/top-lists.php', $session, ['baseType' => $base, 'args' => $query]);
    $datasetId = $dataset['id'] ?? null;
    if (!is_string($datasetId) && !is_int($datasetId)) fail('Project-GC nie zwrócił identyfikatora rankingu keszy');
    $rows = [];
    $seenIds = [];
    $seenCodes = [];
    $size = null;
    $generated = null;
    $previousRank = null;
    do {
        $skip = count($rows);
        $page = pgcRequest('https://project-gc.com/ajax/top-lists.php?' . http_build_query(['datasetId' => $datasetId, 'skip' => $skip, 'take' => 30]), $session);
        $meta = $page['metadata'] ?? null;
        $data = $page['data'] ?? null;
        if (!is_array($meta) || ($meta['baseType'] ?? null) !== $base || !is_int($meta['size'] ?? null) || $meta['size'] < 0 || !is_int($meta['generatedAt'] ?? null) || ($meta['skip'] ?? null) !== $skip || !is_array($data) || !array_is_list($data)) fail('Niepoprawna strona rankingu keszy Project-GC');
        $actual = array_filter($meta['args'] ?? [], fn($key) => str_starts_with((string)$key, 'filter_'), ARRAY_FILTER_USE_KEY);
        if ($actual != $expected) fail('Zakres odpowiedzi Project-GC nie odpowiada definicji');
        if ($size !== null && ($size !== $meta['size'] || $generated !== $meta['generatedAt'])) fail('Ranking keszy zmienił się podczas pobierania');
        $size = $meta['size'];
        $generated = $meta['generatedAt'];
        if (count($data) !== min(30, $size - $skip)) fail('Niekompletna strona rankingu keszy Project-GC');
        foreach ($data as $row) {
            $cache = $row['geocache'] ?? null;
            $value = $row['cnt'] ?? null;
            $id = $cache['id'] ?? null;
            $code = $cache['referenceCode'] ?? null;
            $name = $cache['name'] ?? null;
            $owner = $cache['owner']['username'] ?? null;
            $fp = $cache['favoritePoints']['count'] ?? null;
            if (!is_array($row) || !is_array($cache) || !is_int($row['rank'] ?? null) || !is_int($id) || $id < 1 || !is_string($code) || !preg_match('/^GC[0-9A-Z]{1,8}$/D', $code) || !is_string($name) || trim($name) === '' || ($owner !== null && (!is_string($owner) || trim($owner) === '')) || !(is_int($value) || ($base === 'TopFavWilson' && is_float($value))) || !is_finite((float)$value) || $value < 0 || ($base === 'TopFavWilson' && ($value > 100 || !is_int($fp) || $fp < 0))) fail('Niepoprawny wiersz rankingu keszy Project-GC');
            if (isset($seenIds[$id]) || isset($seenCodes[$code])) fail('Powtórzony kesz w rankingu');
            $previous = $rows ? $rows[count($rows) - 1]['value'] : null;
            $rank = $previous !== null && $previous == $value ? $previousRank : count($rows) + 1;
            if (($previous !== null && $value > $previous) || $row['rank'] !== $rank) fail('Niepoprawna kolejność rankingu keszy Project-GC');
            $entry = ['id' => $id, 'code' => $code, 'name' => $name, 'owner' => $owner, 'value' => $value];
            if ($base === 'TopFavWilson') $entry['favorite_points'] = $fp;
            $rows[] = $entry;
            $seenIds[$id] = $seenCodes[$code] = true;
            $previousRank = $row['rank'];
        }
    } while (count($rows) < 300 && count($rows) < $size);
    if (!$rows) fail('Ranking keszy jest pusty; nie zastąpiono poprzednich danych');
    return ['source' => $source, 'url' => 'https://project-gc.com/Statistics/' . $base . '?' . $query, 'generated_at' => gmdate('c', $generated), 'fetched_at' => gmdate('c'), 'total' => $size, 'partial' => count($rows) < $size, 'rows' => $rows];
}

function geocacheRankingSlide(string $dir, string $id, array $definition): string {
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
    $base = $definition['source']['base_type'];
    $url = text($snapshot['url'] ?? null, "$id.url");
    if (!str_starts_with($url, "https://project-gc.com/Statistics/$base?")) fail("Niepoprawne źródło snapshotu $id");
    $date = text($snapshot['generated_at'] ?? null, "$id.generated_at");
    foreach ($rows as $row) {
        $value = $row['value'] ?? null;
        if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] < 1 || !is_string($row['code'] ?? null) || !preg_match('/^GC[0-9A-Z]{1,8}$/D', $row['code']) || !is_string($row['name'] ?? null) || trim($row['name']) === '' || !array_key_exists('owner', $row) || ($row['owner'] !== null && (!is_string($row['owner']) || trim($row['owner']) === '')) || !(is_int($value) || ($base === 'TopFavWilson' && is_float($value))) || !is_finite((float)$value) || $value < 0 || ($base === 'TopFavWilson' && ($value > 100 || !is_int($row['favorite_points'] ?? null) || $row['favorite_points'] < 0))) fail("Niepoprawny wiersz snapshotu $id");
    }
    $selected = array_slice($rows, 0, $definition['display']['top']);
    if (count($selected) < min($definition['display']['top'], $snapshot['total'])) fwrite(STDERR, "$id: snapshot zawiera za mało pozycji dla wybranego Top; odśwież statystykę\n");
    $max = max(1, max(array_column($selected, 'value')));
    $perSlide = $definition['display']['per_slide'] ?? 6;
    $slides = '';
    foreach (array_chunk($selected, $perSlide) as $page => $chunk) {
        $items = '';
        foreach ($chunk as $index => $row) {
            $cacheUrl = 'https://coord.info/' . $row['code'];
            $owner = $row['owner'] !== null ? '<a href="https://www.geocaching.com/p/?u=' . rawurlencode($row['owner']) . '">' . escape($row['owner']) . '</a>' : 'właściciel niedostępny';
            $value = $base === 'TopFavWilson' ? number_format($row['value'], 2, ',', '') . '% · ' . $row['favorite_points'] . ' FP' : (string)$row['value'];
            $bar = $definition['display']['style'] === 'bar' ? '<div class="cache-bar"><i style="width:' . round(100 * $row['value'] / $max, 2) . '%"></i></div>' : '';
            $fragment = $definition['display']['style'] === 'list' ? ' class="fragment"' : '';
            $items .= '<li' . $fragment . '><span class="cache-rank">' . ($page * $perSlide + $index + 1) . '.</span><span class="cache-description"><a href="' . escape($cacheUrl) . '">' . escape($row['code']) . '</a> <span class="cache-name">' . escape($row['name']) . '</span><span class="cache-owner">' . $owner . '</span>' . $bar . '</span><strong>' . $value . '</strong></li>';
        }
        $range = count($selected) > $perSlide ? ' · ' . ($page * $perSlide + 1) . '–' . ($page * $perSlide + count($chunk)) : '';
        $slides .= '<section class="geocache-ranking"><h2>' . $title . $range . '</h2><p>' . escape($definition['display']['unit']) . '</p><ol>' . $items . '</ol><small><a href="' . escape($url) . '">Project-GC</a> · wygenerowano ' . escape($date) . '</small></section>';
    }
    return $slides;
}
