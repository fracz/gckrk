#!/usr/bin/env php
<?php
declare(strict_types=1);

const ROOT = __DIR__;
const EVENT_TYPES = [6, 13, 453, 3653, 1304];
require_once ROOT . '/gallery.php';
require_once ROOT . '/statistics.php';
require_once ROOT . '/avatars.php';
require_once ROOT . '/memories.php';
require_once ROOT . '/event-photos.php';
require_once ROOT . '/series.php';
require_once ROOT . '/world-map.php';
require_once ROOT . '/monthly.php';

function fail(string $message): never {
    throw new RuntimeException($message);
}

function jsonFile(string $path): array {
    if (!is_file($path) || !is_readable($path)) fail("Nie można odczytać: $path");
    try {
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        fail("Niepoprawny JSON w $path: " . $e->getMessage());
    }
    if (!is_array($data) || array_is_list($data)) fail("Oczekiwano obiektu JSON: $path");
    return $data;
}

function text(mixed $value, string $field, bool $required = true): string {
    if (!is_string($value) || ($required && trim($value) === '')) fail("Niepoprawne pole: $field");
    return $value;
}

function strings(mixed $value, string $field): array {
    if (!is_array($value) || !array_is_list($value)) fail("Pole $field musi być tablicą tekstów");
    foreach ($value as $item) text($item, $field);
    return $value;
}

function code(string $value): string {
    $value = strtoupper($value);
    if (!preg_match('/^GC[0-9A-Z]{1,8}$/D', $value)) fail("Niepoprawny kod GC: $value");
    return $value;
}

function edition(string $year): array {
    if (!preg_match('/^[0-9]{4}$/D', $year)) fail('Rok musi mieć cztery cyfry');
    $dir = ROOT . "/editions/$year";
    $config = jsonFile("$dir/edition.json");
    if (($config['year'] ?? null) !== (int)$year) fail("Rok w $dir/edition.json nie zgadza się z wyborem");
    $events = strings($config['events'] ?? null, 'events');
    foreach ($events as $event) if (code($event) !== $event) fail("Kod w edition.json musi być zapisany wielkimi literami: $event");
    if (count($events) !== count(array_unique($events))) fail('Powtórzony kod w edition.json');
    return [$dir, $events];
}

function db(string $path): PDO {
    if (!is_file($path) || !is_readable($path)) fail('Nie można odczytać pliku konfiguracji bazy');
    $config = require $path;
    if (!is_array($config)) fail('Konfiguracja bazy musi zwracać tablicę PHP');
    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $key) {
        if (!isset($config[$key]) || !is_scalar($config[$key])) fail("Brak ustawienia $key");
    }
    try {
        $pdo = new PDO(
            "mysql:host={$config['DB_HOST']};port={$config['DB_PORT']};dbname={$config['DB_NAME']};charset=utf8mb4",
            (string)$config['DB_USER'], (string)$config['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec('SET TRANSACTION READ ONLY');
        $pdo->beginTransaction();
        return $pdo;
    } catch (Throwable $e) {
        fail('Nie udało się połączyć z bazą w trybie tylko do odczytu. Sprawdź konfigurację i dostęp.');
    }
}

function refreshEventCatalogue(string $year, string $config): void {
    edition($year);
    $pdo = db($config);
    try {
        $placeholders = implode(', ', array_fill(0, count(EVENT_TYPES), '?'));
        $query = $pdo->prepare("SELECT gccode, name, owner, event_start_date, event_end_date, cache_type, country, region, county
            FROM geopulse_cache
            WHERE region = ? AND cache_type IN ($placeholders)
              AND ((event_start_date >= ? AND event_start_date < ?) OR event_start_date IS NULL)
            ORDER BY event_start_date IS NULL, event_start_date, gccode");
        $query->execute(['Małopolskie', ...EVENT_TYPES, "$year-01-01", ((int)$year + 1) . '-01-01']);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $pdo->rollBack();
    } catch (Throwable $e) {
        fail('Nie udało się odczytać katalogu eventów. Sprawdź uprawnienia i schemat źródła.');
    }
    $events = [];
    $undated = [];
    foreach ($rows as $row) {
        $gc = code((string)$row['gccode']);
        $item = [
            'code' => $gc, 'name' => $row['name'], 'owner' => $row['owner'],
            'event_start_date' => $row['event_start_date'], 'event_end_date' => $row['event_end_date'],
            'cache_type' => (int)$row['cache_type'], 'country' => $row['country'],
            'region' => $row['region'], 'county' => $row['county'],
            'source' => "https://www.geocaching.com/geocache/$gc",
        ];
        if ($row['event_start_date'] === null) $undated[] = $item;
        else $events[] = $item;
    }
    $data = ['year' => (int)$year, 'region' => 'Małopolskie', 'refreshed_at' => gmdate('c'),
        'events' => $events, 'undated_year_unknown' => $undated];
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $directory = ROOT . "/cache/catalogues/$year";
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) fail('Nie można utworzyć katalogu cache');
    $temp = tempnam($directory, '.catalogue-');
    if ($temp === false) fail('Nie można utworzyć pliku tymczasowego katalogu');
    $target = "$directory/events.json";
    if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $target)) {
        @unlink($temp);
        fail('Nie można zapisać katalogu; poprzednia wersja została zachowana');
    }
    echo "Katalog: $target — " . count($events) . " eventów w $year; " . count($undated) . " bez daty rozpoczęcia (rok nieznany).\n";
}

function collect(string $year, string $gc, string $config): void {
    [$dir] = edition($year);
    $gc = code($gc);
    $target = "$dir/events/$gc.json";
    if (file_exists($target)) {
        echo "Zachowano istniejącą wersję: $target\n";
        return;
    }
    $pdo = db($config);
    try {
        $query = $pdo->prepare("SELECT c.gccode, c.name, c.owner, c.event_start_date, c.event_end_date, c.cache_type, (SELECT COUNT(*) FROM geopulse_log l WHERE l.gccode = c.gccode AND l.log_type = ?) AS attended_count, (SELECT COUNT(*) FROM geopulse_log l WHERE l.gccode = c.gccode AND LOCATE(BINARY '{MNIAM}', BINARY l.content) > 0) AS mniam_count FROM geopulse_cache c WHERE c.gccode = ?");
        $query->execute(['attended', $gc]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        $pdo->rollBack();
    } catch (Throwable $e) {
        fail('Nie udało się odczytać eventu z bazy. Sprawdź uprawnienia i schemat źródła.');
    }
    if (!$row || !in_array((int)$row['cache_type'], EVENT_TYPES, true)) fail("Nie znaleziono eventu $gc w bazie");
    if (!is_string($row['name']) || trim($row['name']) === '') fail("Event $gc nie ma nazwy w źródle; uzupełnij dane źródłowe przed importem");
    $date = $row['event_start_date'];
    $data = [
        'code' => $gc, 'title' => $row['name'], 'date' => $date ? substr($date, 0, 10) : '',
        'organizers' => $row['owner'] ? [$row['owner']] : [], 'description' => '',
        'points' => [], 'photo' => '', 'source' => "https://www.geocaching.com/geocache/$gc",
        'source_start_date' => $row['event_start_date'], 'source_end_date' => $row['event_end_date'],
        'attended_count' => (int)$row['attended_count'],
        'mniam_count' => (int)$row['mniam_count'],
    ];
    if (!is_dir("$dir/events") && !mkdir("$dir/events", 0775, true)) fail('Nie można utworzyć katalogu eventów');
    $handle = @fopen($target, 'x');
    if (!$handle) fail("Nie można utworzyć $target (plik może już istnieć)");
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (fwrite($handle, $json) !== strlen($json) || !fclose($handle)) {
        @unlink($target);
        fail("Nie udało się zapisać $target");
    }
    echo "Zapisano $target. Uzupełnij treść i dodaj kod do edition.json; zdjęcie jest opcjonalne.\n";
    if (!$date) echo "Brak daty rozpoczęcia w źródle; przed budowaniem wpisz sprawdzoną datę w JSON.\n";
}

function refreshEventDetails(string $year, string $config): void {
    [$dir, $codes] = edition($year);
    $events = [];
    foreach ($codes as $gc) {
        $event = jsonFile("$dir/events/$gc.json");
        if (($event['code'] ?? null) !== $gc) fail("Kod w $gc.json nie odpowiada nazwie pliku");
        $events[$gc] = $event;
    }
    $pdo = db($config);
    try {
        $query = $pdo->prepare("SELECT c.event_start_date, c.event_end_date, c.cache_type, (SELECT COUNT(*) FROM geopulse_log l WHERE l.gccode = c.gccode AND l.log_type = ?) AS attended_count, (SELECT COUNT(*) FROM geopulse_log l WHERE l.gccode = c.gccode AND LOCATE(BINARY '{MNIAM}', BINARY l.content) > 0) AS mniam_count FROM geopulse_cache c WHERE c.gccode = ?");
        foreach ($codes as $gc) {
            $query->execute(['attended', $gc]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row || !in_array((int)$row['cache_type'], EVENT_TYPES, true)) fail("Nie znaleziono eventu $gc w bazie");
            $events[$gc]['source_start_date'] = $row['event_start_date'];
            $events[$gc]['source_end_date'] = $row['event_end_date'];
            $events[$gc]['attended_count'] = (int)$row['attended_count'];
            $events[$gc]['mniam_count'] = (int)$row['mniam_count'];
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fail('Nie udało się odczytać danych eventów; nie zmieniono plików. ' . $e->getMessage());
    }
    foreach ($events as $gc => $event) {
        $json = json_encode($event, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $temp = tempnam("$dir/events", '.event-');
        if ($temp === false || file_put_contents($temp, $json) !== strlen($json) || !rename($temp, "$dir/events/$gc.json")) {
            if ($temp !== false) @unlink($temp);
            fail("Nie można zapisać danych eventu $gc; wcześniejsze pliki mogły już zostać odświeżone");
        }
    }
    echo 'Odświeżono godziny i liczbę logów Attended oraz {MNIAM} dla ' . count($events) . " eventów.\n";
}

function eventTimeLabel(array $event, string $gc): string {
    $times = [];
    foreach (['source_start_date', 'source_end_date'] as $field) {
        $value = $event[$field] ?? null;
        if ($value === null || $value === '') { $times[] = null; continue; }
        if (!is_string($value)) fail("Niepoprawne pole $gc.$field");
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $value) fail("Niepoprawna data UTC $gc.$field");
        $times[] = $date->setTimezone(new DateTimeZone('Europe/Warsaw'));
    }
    [$start, $end] = $times;
    if (!$start) return '';
    $label = $start->format('H:i');
    if ($end) $label .= '–' . ($end->format('Y-m-d') !== $start->format('Y-m-d') ? $end->format('d.m.Y ') : '') . $end->format('H:i');
    return $label;
}

function escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function composeSlides(string $dir, array $eventSlides, array $tail, array &$photos): array {
    $path = "$dir/layout.json";
    $definitions = statisticsDefinitions($dir);
    if (!is_file($path)) {
        $slides = [];
        foreach ($eventSlides as $event) array_push($slides, ...$event);
        array_push($slides, ...$tail);
        foreach ($definitions as $id => $definition) $slides[] = statisticSlide($dir, $id, $definition);
        array_push($slides, ...memorySlides($dir, $photos, orderedMemories($dir)));
        return $slides;
    }
    $layout = jsonFile($path)['blocks'] ?? null;
    if (!is_array($layout) || !array_is_list($layout)) fail('Pole blocks w layout.json musi być listą');
    $slots = count(array_filter($layout, fn($block) => is_array($block) && ($block['type'] ?? null) === 'memories'));
    $groups = memoryGroups(orderedMemories($dir), $slots);
    $monthly = monthlyStatistics($dir);
    $months = ['Styczeń', 'Luty', 'Marzec', 'Kwiecień', 'Maj', 'Czerwiec', 'Lipiec', 'Sierpień', 'Wrzesień', 'Październik', 'Listopad', 'Grudzień'];
    $seenEvents = $seenStats = [];
    $slides = [];
    $slot = 0;
    foreach ($layout as $block) {
        if (!is_array($block) || array_is_list($block)) fail('Niepoprawny blok layout.json');
        switch ($block['type'] ?? null) {
            case 'intro':
                $year = jsonFile("$dir/edition.json")['year'] ?? null;
                if (!is_int($year)) fail('Niepoprawny rok edycji');
                $slides[] = '<section class="deck-intro"><p class="chapter-kicker">Krakowskie</p><h1>Geocachingowe<br>podsumowanie roku</h1><p class="deck-year">' . $year . '</p></section>';
                break;
            case 'credits':
                $slides[] = '<section class="deck-credits"><p>W prezentacji wykorzystano zdjęcia zamieszczone w listingach opisywanych eventów, zdjęcia załączone do logów oraz treści logów opublikowanych przez użytkowników.</p><p>Jeśli wykorzystany materiał narusza prawa autorskie, powinien zostać usunięty z innego powodu lub zawiera błąd, proszę o informację.</p><p>Autorem prezentacji jest <a href="https://www.geocaching.com/account/messagecenter?recipientId=49369c87-1a23-4cd6-a054-3c76cf2399f6">kranfagel</a>.</p></section>';
                break;
            case 'month':
                $month = $block['month'] ?? null;
                if (!is_int($month) || $month < 1 || $month > 12) fail('Niepoprawny miesiąc w layout.json');
                $column = ['<section class="month-heading"><h2>' . $months[$month - 1] . '</h2>' . monthlyStatisticsHtml($monthly, $month) . '</section>'];
                foreach (strings($block['events'] ?? null, 'layout.events') as $gc) {
                    if (!array_key_exists($gc, $eventSlides) || isset($seenEvents[$gc])) fail("Nieznany lub powtórzony event w layout.json: $gc");
                    $seenEvents[$gc] = true;
                    array_push($column, ...$eventSlides[$gc]);
                }
                $slides[] = '<section>' . implode("\n", $column) . '</section>';
                break;
            case 'statistics':
                $title = text($block['title'] ?? null, 'layout.statistics.title');
                $background = text($block['background'] ?? null, 'layout.statistics.background');
                if (!preg_match('/^[a-z0-9-]+\.(gif|jpg|jpeg|png|webp)$/D', $background)) fail('Niepoprawne tło statystyk w layout.json');
                $source = dirname(ROOT) . '/2025/images/bgs/' . $background;
                if (!is_file($source) || !is_readable($source)) fail("Brak tła statystyk: $background");
                $name = 'chapter-' . $background;
                $photos[$name] = $source;
                $column = ['<section class="statistics-heading" data-background-image="media/' . escape($name) . '"><div class="chapter-copy"><p class="chapter-kicker">Geocaching w liczbach</p><h2>' . escape($title) . '</h2><p class="chapter-hint">Odkryj statystyki ↓</p></div></section>'];
                foreach (strings($block['items'] ?? null, 'layout.items') as $id) {
                    if (!isset($definitions[$id]) || isset($seenStats[$id])) fail("Nieznana lub powtórzona statystyka w layout.json: $id");
                    $seenStats[$id] = true;
                    $column[] = statisticSlide($dir, $id, $definitions[$id]);
                }
                $slides[] = '<section>' . implode("\n", $column) . '</section>';
                break;
            case 'memories':
                $column = memorySlides($dir, $photos, $groups[$slot++]);
                if ($column) {
                    array_unshift($column, '<section class="memories-heading"><p class="chapter-kicker">Wasze historie</p><h2>Wspomnienia</h2><p class="chapter-hint">Przejdź do wspomnień ↓</p></section>');
                    $slides[] = '<section>' . implode("\n", $column) . '</section>';
                }
                break;
            case 'end':
                $source = dirname(ROOT) . '/2025/images/bgs/koniec.jpeg';
                if (!is_file($source) || !is_readable($source)) fail('Brak tła zakończenia');
                $photos['chapter-koniec.jpeg'] = $source;
                $slides[] = '<section class="deck-end" data-background-image="media/chapter-koniec.jpeg"><div class="chapter-copy"><h2>Dziękujemy!</h2></div></section>';
                break;
            case 'series-tail':
                if (isset($seenTail)) fail('Powtórzony blok series-tail');
                $seenTail = true;
                array_push($slides, ...$tail);
                break;
            default:
                fail('Nieznany rodzaj bloku layout.json');
        }
    }
    if ($tail && !isset($seenTail)) fail('Dodaj blok series-tail dla serii bez pozycji before');
    $missingEvents = array_diff(array_keys($eventSlides), array_keys($seenEvents));
    $missingStats = array_diff(array_keys($definitions), array_keys($seenStats));
    if ($missingEvents) fail('Brak eventów w layout.json: ' . implode(', ', $missingEvents));
    if ($missingStats) fail('Brak statystyk w layout.json: ' . implode(', ', $missingStats));
    return $slides;
}

function build(string $year): void {
    [$dir, $codes] = edition($year);
    if (!$codes) fail('Dodaj co najmniej jeden kod do events w edition.json');
    $eventSlides = [];
    $photos = [];
    $series = seriesDefinitions($dir, $codes);
    $hidden = [];
    $before = [];
    foreach ($series as $id => $item) {
        if (!($item['show_members'] ?? false)) foreach ($item['members'] as $member) $hidden[$member] = true;
        $before[$item['before'] ?? ''][] = $id;
    }
    foreach ($codes as $gc) {
        $slides = [];
        foreach ($before[$gc] ?? [] as $id) array_push($slides, ...seriesSlide($dir, $id, $series[$id], $photos));
        if (isset($hidden[$gc])) { $eventSlides[$gc] = $slides; continue; }
        $event = jsonFile("$dir/events/$gc.json");
        if (($event['code'] ?? null) !== $gc) fail("Kod w $gc.json nie odpowiada nazwie pliku");
        $title = text($event['title'] ?? null, "$gc.title");
        $date = text($event['date'] ?? null, "$gc.date");
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) fail("Data $gc musi mieć format YYYY-MM-DD");
        $organizers = strings($event['organizers'] ?? null, "$gc.organizers");
        $organizerHtml = implode(' ', array_map(fn($name) => '<a class="event-owner" href="https://www.geocaching.com/p/default.aspx?u=' . rawurlencode($name) . '">' . memoryAvatarHtml($dir, $name) . '<span>' . escape($name) . '</span></a>', $organizers));
        $eventLink = '<a href="https://www.geocaching.com/geocache/' . escape($gc) . '">' . escape($gc) . '</a>';
        $time = eventTimeLabel($event, $gc);
        $eventMeta = escape($parsed->format('d.m.Y')) . ($time !== '' ? ' · ' . escape($time) : '') . ' · ' . $eventLink;
        $count = $event['attended_count'] ?? null;
        if ($count !== null && (!is_int($count) || $count < 0)) fail("$gc.attended_count musi być nieujemną liczbą całkowitą");
        $mniam = $event['mniam_count'] ?? null;
        if ($mniam !== null && (!is_int($mniam) || $mniam < 0)) fail("$gc.mniam_count musi być nieujemną liczbą całkowitą");
        $attendance = $count === null ? '' : '<span class="event-attendance" title="Liczba logów Attended" aria-label="Liczba logów Attended: ' . $count . '"><span aria-hidden="true">☺</span> ' . $count . '</span>';
        $mniamHtml = $mniam > 0 ? '<span class="event-attendance" title="Liczba logów z {MNIAM}" aria-label="Liczba logów z MNIAM: ' . $mniam . '"><span aria-hidden="true">🧁</span> ' . $mniam . '</span>' : '';
        $heading = '<div class="event-heading"><h1>' . escape($title) . '</h1>' . ($attendance !== '' || $mniamHtml !== '' ? '<div class="event-counts">' . $attendance . $mniamHtml . '</div>' : '') . '</div>';
        $description = text($event['description'] ?? null, "$gc.description", false);
        $points = strings($event['points'] ?? null, "$gc.points");
        $items = implode('', array_map(fn($point) => '<li>' . escape($point) . '</li>', $points));
        if (isset($event['cover'])) {
            $copy = '<p class="eyebrow">' . $eventMeta . '</p>' . $heading
                . ($organizerHtml !== '' ? '<p class="event-owners">' . $organizerHtml . '</p>' : '')
                . ($description !== '' ? '<p>' . nl2br(escape($description)) . '</p>' : '')
                . ($items !== '' ? '<ul>' . $items . '</ul>' : '');
            array_push($slides, ...eventPhotoSlides($dir, $gc, $event, $photos, $copy));
            $eventSlides[$gc] = $slides;
            continue;
        }
        if (isset($event['photo_sequence'])) fail("Dodaj okładkę $gc.cover przed sekwencją zdjęć");
        $photo = text($event['photo'] ?? '', "$gc.photo", false);
        $imageHtml = '';
        if ($photo !== '') {
            $media = realpath("$dir/media");
            $image = realpath("$dir/$photo");
            if (!$media || !$image || !str_starts_with($image, $media . DIRECTORY_SEPARATOR) || !is_file($image) || !is_readable($image)) fail("Brak lokalnego zdjęcia $gc w katalogu media: $photo");
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($image);
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
            if (!$extension) fail("Nieobsługiwany format zdjęcia $gc");
            $name = "$gc.$extension";
            $photos[$name] = $image;
            $imageHtml = '<img src="media/' . $name . '" alt="">';
        }
        $slides[] = '<section><div class="event' . ($imageHtml === '' ? ' no-photo' : '') . '">' . $imageHtml . '<div class="copy"><p class="eyebrow">' . $eventMeta . '</p>' . $heading . '<p class="event-owners">' . $organizerHtml . '</p><p>' . nl2br(escape($description)) . '</p><ul>' . $items . '</ul></div></div></section>';
        $eventSlides[$gc] = $slides;
    }
    $tail = [];
    foreach ($before[''] ?? [] as $id) array_push($tail, ...seriesSlide($dir, $id, $series[$id], $photos));
    $slides = composeSlides($dir, $eventSlides, $tail, $photos);
    $base = ROOT . "/output/$year";
    $release = "$base/releases/" . bin2hex(random_bytes(12));
    if (!mkdir("$release/media", 0775, true)) fail('Nie można utworzyć katalogu wyniku');
    foreach ($photos as $name => $source) if (!copy($source, "$release/media/$name")) fail("Nie można skopiować zdjęcia $name");
    foreach (['reveal.min.css', 'reveal.min.js'] as $asset) if (!copy(ROOT . "/vendor/reveal-6.0.2/$asset", "$release/$asset")) fail("Brak zasobu Reveal.js: $asset");
    $html = '<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Podsumowanie ' . $year . '</title><link rel="stylesheet" href="reveal.min.css"><style>body,.reveal-viewport{background:#121715;color:#fff;font-family:system-ui,sans-serif}.reveal{font-size:40px;color:#fff}.reveal .slides{text-align:left}.event{display:grid;grid-template-columns:55% 45%;height:650px;align-items:center}.event.no-photo{grid-template-columns:1fr}.event img{width:100%;height:650px;object-fit:cover}.copy{padding:1em}.copy h1{font-size:1.55em;line-height:1.1}.copy p,.copy li{font-size:.55em}.eyebrow{color:#e6c876;text-transform:uppercase}.ranking h2{font-size:1.1em;margin:0}.ranking p{font-size:.45em}.ranking ol{display:block;list-style:none;padding:0;margin:0}.ranking li{display:grid;grid-template-columns:30% 1fr 10%;gap:.5em;align-items:center;font-size:.42em;margin:.2em 0}.ranking li span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ranking .bar{background:#303a35;height:1em}.ranking .bar i{display:block;height:100%;background:#e6c876}.ranking small{display:block;font-size:.3em;margin-top:1em}.ranking a{color:#e6c876}</style></head><body><div class="reveal"><div class="slides">' . implode("\n", $slides) . '</div></div><script src="reveal.min.js"></script><script>Reveal.initialize({hash:true});</script></body></html>';
    $html = str_replace('</style></head>', '</style><style>@keyframes grow-ranking-bar{from{transform:scaleX(0)}to{transform:scaleX(1)}}.ranking .bar i{transform-origin:left}.ranking.present .bar i{animation:grow-ranking-bar .25s ease-out both;animation-delay:calc(var(--bar-index) * .08s)}.ranking li .person{display:flex;align-items:center;gap:.35em;min-width:0}.ranking li .person-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ranking li .avatar{flex:0 0 1.1em;width:1.1em;height:1.1em;border-radius:50%;background:#68776e;overflow:hidden}.ranking li .avatar img{display:block;width:100%;height:100%;object-fit:cover}.reveal .slides section.numeric{text-align:center}.numeric .numeric-value{font-size:2.5em;font-weight:bold;color:#e6c876;margin:.2em 0}.numeric .numeric-value.fragment{filter:blur(20px)}.numeric .numeric-value.fragment.visible{filter:none}.numeric .numeric-unit{font-size:.7em}.numeric .numeric-source{display:block;margin-top:2em;font-size:.35em;color:#999}.numeric .numeric-source a{color:inherit}@media(prefers-reduced-motion:reduce){.ranking.present .bar i{animation:none}}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.ranking-comparison li{grid-template-columns:minmax(0,3fr) minmax(0,4fr) minmax(0,3fr)}.ranking-comparison .comparison{font-size:.8em;color:#ccc;font-weight:normal}.ranking-comparison .positive{color:#70d48c}.ranking-comparison .negative{color:#ff8585}.ranking small{text-align:center}.numeric .comparison-detail{font-size:.6em;margin:.5em 0 0}.numeric .comparison-result{font-size:1.2em;margin:.1em 0;color:#e6c876;font-weight:bold}.reveal .slides section.numeric .fragment.custom{opacity:1;visibility:visible;filter:blur(20px)}.reveal .slides section.numeric .fragment.custom.visible{filter:none}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-cover{position:relative;height:650px}.event-cover figure,.event-sequence figure{margin:0;position:relative;min-width:0;height:100%}.event-cover img,.event-sequence img{display:block;width:100%;height:100%;margin:0}.event-cover>figure>img{visibility:hidden}.event-cover .cover-copy{position:absolute;z-index:2;inset:0 0 auto;padding:.5em 1em;background:linear-gradient(rgba(0,0,0,.94),rgba(0,0,0,.75) 75%,transparent);text-shadow:0 1px 3px #000}.cover-copy h1{font-size:1.2em;line-height:1.1;margin:.1em 0}.cover-copy p,.cover-copy li{font-size:.45em;margin:.1em 0}.event-sequence{position:absolute;inset:0;display:flex;gap:12px;padding-top:150px;box-sizing:border-box;background:#151b18}.event-sequence figure{flex:1;background:#151b18}.event-cover figcaption,.event-sequence figcaption{position:absolute;right:0;bottom:0;padding:.3em .6em;background:rgba(0,0,0,.75);font-size:.3em}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-owner{display:inline-flex;align-items:center;gap:.35em;margin-right:1em}.event-owner .avatar{display:inline-block;width:1.8em;height:1.8em;border-radius:50%;overflow:hidden;background:#68776e}.event-owner .avatar img{display:block;width:100%;height:100%;object-fit:cover}.event-owners a,.eyebrow a{color:inherit}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-heading{display:flex;align-items:center;gap:.5em}.event-heading h1{flex:1;min-width:0}.event-counts{flex:none;display:flex;flex-direction:column;align-items:flex-end;gap:.15em}.event-attendance{color:#e6c876;font-size:.55em;white-space:nowrap}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-quotes{position:absolute;inset:0;box-sizing:border-box;padding:215px 45px 20px;background:#151b18;display:flex;flex-direction:column;justify-content:center;gap:14px}.event-quote-card{display:flex;align-items:center;gap:20px;min-height:0;padding:12px 18px;background:#28342e}.event-quote-card blockquote{flex:1;margin:0;font-size:.48em;line-height:1.3}.event-quote-author{width:165px;flex:none;display:flex;align-items:center;gap:8px;font-size:.4em;color:#e6c876;overflow-wrap:anywhere}.event-quote-author .avatar{width:42px;height:42px;flex:none;border-radius:50%;overflow:hidden;background:#68776e}.event-quote-author .avatar img{display:block;width:100%;height:100%;object-fit:cover}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-cover .cover-copy{background:rgba(0,0,0,.8);border-radius:16px;padding:.5em 1em}.event-cover:has(.fragment.visible) .cover-copy{background:transparent}.event-cover.header-bottom .cover-copy{inset:auto 0 0}.event-cover.header-bottom:has(.fragment.visible) .cover-copy{inset:0 0 auto}.event-sequence{padding:calc(var(--event-header-height, 220px) + 12px) 24px 24px}.event-quotes{padding:calc(var(--event-header-height, 220px) + 12px) 45px 24px}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.event-cover:has(.fragment.visible) .series-description{display:none}.event-series-intro{position:absolute;inset:0;box-sizing:border-box;padding:calc(var(--event-header-height, 220px) + 12px) 24px 24px;background:#151b18;display:flex;flex-direction:column;justify-content:center}.series-members{font-size:.4em;line-height:1.15}.series-members.compact{font-size:.31em}.series-member-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.2em 1em}.series-members.single .series-member-grid{grid-template-columns:1fr}.series-member{display:grid;grid-template-columns:5.7em minmax(0,1fr) 5.3em;gap:.3em;align-items:start}.series-member a{color:#e6c876}.series-member time{white-space:nowrap}.series-statistics h2{font-size:.8em;margin:0 0 .4em}.series-statistics h3{font-size:.45em;margin:.8em 0 .3em}.series-statistics p,.series-statistics li{font-size:.45em;margin:.3em 0}.series-ranking{list-style:none;margin:.4em 0;padding:0}.series-ranking.columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:1em}.series-ranking li{display:flex;gap:.5em;align-items:baseline;overflow-wrap:anywhere}.series-ranking .series-rank{min-width:2em;text-align:right}.series-ranking li strong{color:#e6c876}.series-ranking.compact li{font-size:.3em}.series-statistics small{display:block;font-size:.3em;color:#ccc;margin-top:1em}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.series-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.series-metric{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 18px;background:#273a30;border-left:4px solid #e6c876;border-radius:4px}.series-metric span{font-size:.42em}.series-metric strong{font-size:1em;line-height:1;color:#e6c876}.series-statistics h3{font-size:.5em;margin:1.25em 0 .45em}.series-statistics .series-ranking{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px 12px;margin:0;padding:0}.series-statistics .series-ranking li{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0;padding:5px 10px;background:#26342d;border-radius:4px;font-size:.4em;line-height:1.1}.series-statistics .series-ranking.compact li{font-size:.3em}.series-ranking li strong{flex:none}</style></head>', $html);
    $html = str_replace('Reveal.initialize({hash:true});', 'function sizeEventHeaders(){document.querySelectorAll(".event-cover").forEach(box=>{const height=box.querySelector(".cover-copy").offsetHeight;if(height)box.style.setProperty("--event-header-height",height+"px")})}Reveal.on("ready",sizeEventHeaders);Reveal.on("slidechanged",sizeEventHeaders);Reveal.on("fragmentshown",sizeEventHeaders);Reveal.on("fragmenthidden",sizeEventHeaders);window.addEventListener("resize",sizeEventHeaders);Reveal.initialize({hash:true});', $html);
    $html = str_replace('</style></head>', '</style><style>.memory-layout{height:650px;display:flex;flex-direction:column;gap:12px}.memory header{display:flex;align-items:center;justify-content:center;gap:18px;flex:none}.memory h2{font-size:1em;color:#e6c876;margin:0}.memory .avatar{display:block;flex:none;width:80px;height:80px;border-radius:50%;overflow:hidden;background:#68776e}.memory .avatar img{width:100%;height:100%;object-fit:cover}.memory-text{flex:1;min-height:0;box-sizing:border-box;padding:28px;overflow:visible}.memory-text.short{text-align:center}.memory-text p{margin:0;font-size:32px;line-height:1.3;white-space:pre-wrap;overflow-wrap:anywhere}.reveal .slides section .fragment.memory-blur{opacity:1;visibility:visible;filter:blur(20px);transition:filter .6s ease}.reveal .slides section .fragment.memory-blur.visible{filter:none}@media(prefers-reduced-motion:reduce){.reveal .slides section .fragment.memory-blur{transition:none}}.memory-photos{display:flex;gap:12px;justify-content:center;height:260px;min-height:0;flex:none}.memory-photos.only{flex:1;height:auto}.memory-photos img{display:block;min-width:0;width:calc((100% - 12px)/2);height:100%;object-fit:contain;margin:0}.memory-photos img:only-child{width:100%}</style></head>', $html);
    $html = str_replace('Reveal.initialize({hash:true});', 'function fitMemory(slide){if(!slide)return;const box=slide.querySelector(".memory-text"),p=box&&box.querySelector("p");if(!p)return;const style=getComputedStyle(box),height=box.clientHeight-parseFloat(style.paddingTop)-parseFloat(style.paddingBottom),width=box.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);let low=1,high=32;while(low<high){const size=Math.ceil((low+high)/2);p.style.fontSize=size+"px";if(p.scrollHeight<=height&&p.scrollWidth<=width)low=size;else high=size-1}p.style.fontSize=low+"px"}Reveal.on("ready",e=>fitMemory(e.currentSlide));Reveal.on("slidechanged",e=>fitMemory(e.currentSlide));window.addEventListener("resize",()=>fitMemory(Reveal.getCurrentSlide()));Reveal.initialize({hash:true});', $html);
    $html = str_replace('</style></head>', '</style><style>.geocache-ranking h2{font-size:1em;margin:0}.geocache-ranking p{font-size:.42em;margin:.4em 0}.geocache-ranking ol{list-style:none;padding:0;margin:0;display:block}.geocache-ranking li{display:grid;grid-template-columns:1.6em minmax(0,1fr) auto;gap:.45em;align-items:center;font-size:.43em;line-height:1.2;margin:.5em 0}.geocache-ranking .cache-description{min-width:0;overflow-wrap:anywhere}.geocache-ranking .cache-owner{display:block;color:#bbb;font-size:.8em}.geocache-ranking .cache-bar{height:.38em;background:#303a35;margin-top:.25em}.geocache-ranking .cache-bar i{display:block;background:#e6c876;height:100%}.geocache-ranking strong{white-space:nowrap;color:#e6c876}.geocache-ranking a{color:#e6c876}.geocache-ranking small{display:block;text-align:center;font-size:.3em;margin-top:1em}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.geocache-ranking-dense li{font-size:.34em;line-height:1.05;margin:.22em 0}.geocache-ranking-dense small{margin-top:.4em}.reveal .controls{color:#e6c876}.reveal .slides section.month-heading,.reveal .slides section.statistics-heading,.reveal .slides section.memories-heading,.reveal .slides section.deck-intro,.reveal .slides section.deck-end{text-align:center}.month-heading h2,.statistics-heading h2,.memories-heading h2,.deck-end h2{font-size:1.7em;line-height:1.05;margin:.2em 0;color:#fff}.month-heading h2,.memories-heading h2,.deck-year{color:#e6c876}.deck-intro h1{font-size:1.25em;line-height:1.15}.deck-year{font-size:2em;font-weight:bold;margin:.2em}.chapter-copy{display:inline-block;max-width:90%;padding:.7em 1.2em;background:rgba(5,20,14,.86);border:1px solid #e6c876;border-radius:8px}.chapter-kicker{font-size:.42em;letter-spacing:.18em;text-transform:uppercase;color:#e6c876}.chapter-hint{font-size:.36em;color:#d4dfd7}.deck-credits{font-size:.6em;line-height:1.4}.deck-credits a{color:#e6c876}.monthly-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.3em;margin:.7em auto .4em;max-width:22em}.monthly-grid div{display:flex;align-items:center;justify-content:space-between;gap:1em;padding:.6em .8em;border-left:4px solid #e6c876;background:#263a30;text-align:left}.monthly-grid span{font-size:.45em;line-height:1.2}.monthly-grid strong{font-size:1.1em;color:#e6c876}.monthly-statistics small{display:block;font-size:.25em;color:#aab8af;margin-top:1em}</style></head>', $html);
    $html = str_replace('</style></head>', '</style><style>.world-map-slide h2{font-size:1em;margin:0}.world-map-slide .map-subtitle{font-size:.38em;color:#c5d0c8;margin:.4em 0}.map-layout{position:relative}.world-map{display:block;width:100%;height:440px}.world-map path{fill:#35443c;stroke:#8d9f94;stroke-width:.14;fill-rule:evenodd}.world-map .visited{fill:#e6c876;cursor:pointer;outline:none}.world-map .visited:hover,.world-map .visited:focus{fill:#fff0aa;stroke:#fff;stroke-width:.4}.world-map .map-marker{stroke:#fff;stroke-width:.2}.map-tooltip{position:absolute;left:0;top:0;max-width:50%;padding:.4em .65em;background:#07110df2;border:1px solid #e6c876;border-radius:5px;color:#fff;font-size:.42em;pointer-events:none;visibility:hidden}.map-tooltip.visible{visibility:visible}.map-small{font-size:.3em;color:#b9c9bf}.map-small button{font:inherit;color:#e6c876;background:transparent;border:0;text-decoration:underline;cursor:pointer;padding:0 .2em}.world-map-slide small{display:block;font-size:.26em;color:#aab8af;margin-top:.8em}</style></head>', $html);
    $html = str_replace('Reveal.initialize({hash:true});', 'document.querySelectorAll(".world-map-slide").forEach(slide=>{const box=slide.querySelector(".map-tooltip"),layout=slide.querySelector(".map-layout");slide.querySelectorAll("[data-tooltip]").forEach(node=>{const show=e=>{box.textContent=node.dataset.tooltip;box.classList.add("visible");const r=layout.getBoundingClientRect(),n=node.getBoundingClientRect(),scale=r.width/layout.clientWidth,x=(e.clientX||n.left+n.width/2)-r.left,y=(e.clientY||n.top)-r.top;box.style.left=Math.max(0,Math.min(layout.clientWidth-box.offsetWidth,x/scale+12))+"px";box.style.top=Math.max(0,Math.min(layout.clientHeight-box.offsetHeight,y/scale-box.offsetHeight-10))+"px"};node.addEventListener("mouseenter",show);node.addEventListener("mousemove",show);node.addEventListener("focus",show);node.addEventListener("click",show);node.addEventListener("mouseleave",()=>box.classList.remove("visible"));node.addEventListener("blur",()=>box.classList.remove("visible"))})});Reveal.initialize({hash:true});', $html);
    if (file_put_contents("$release/index.html", $html) === false) fail('Nie można zapisać prezentacji');
    $standaloneTemp = null;
    if ($year === '2026') {
        $css = file_get_contents("$release/reveal.min.css");
        $js = file_get_contents("$release/reveal.min.js");
        if ($css === false || $js === false) fail('Nie można odczytać zasobów Reveal.js');
        $standalone = str_replace(
            ['<link rel="stylesheet" href="reveal.min.css">', '<script src="reveal.min.js"></script>'],
            ['<style>' . $css . '</style>', '<script>' . str_ireplace('</script', '<\/script', $js) . '</script>'],
            $html
        );
        foreach ($photos as $name => $source) {
            $contents = file_get_contents("$release/media/$name");
            if ($contents === false) fail("Nie można odczytać zdjęcia $name");
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file("$release/media/$name");
            $dataUrl = 'data:' . $mime . ';base64,' . base64_encode($contents);
            $standalone = str_replace(['src="media/' . $name . '"', 'data-background-image="media/' . $name . '"'], ['src="' . $dataUrl . '"', 'data-background-image="' . $dataUrl . '"'], $standalone);
        }
        $standaloneTemp = tempnam(dirname(ROOT), '.2026-');
        if ($standaloneTemp === false || file_put_contents($standaloneTemp, $standalone) !== strlen($standalone) || !chmod($standaloneTemp, 0644)) fail('Nie można przygotować pliku 2026.html');
    }
    $link = "$base/.current-" . bin2hex(random_bytes(6));
    if (!symlink('releases/' . basename($release), $link) || !rename($link, "$base/current")) fail('Nie można opublikować wyniku; poprzednia wersja została zachowana');
    if ($standaloneTemp !== null && !rename($standaloneTemp, dirname(ROOT) . '/2026.html')) fail('Nie można zapisać pliku 2026.html');
    if ($standaloneTemp !== null) echo "Gotowe: " . dirname(ROOT) . "/2026.html\n";
    echo "Gotowe: $base/current/index.html\n";
}

function usage(): never {
    fail("Użycie:\n  php generator/cli.php refresh-event-catalogue ROK [/ścieżka/config.php]\n  php generator/cli.php refresh-event-details ROK [/ścieżka/config.php]\n  php generator/cli.php refresh-monthly-statistics ROK [/ścieżka/config.php]\n  php generator/cli.php collect ROK KOD_GC [/ścieżka/config.php]\n  php generator/cli.php gallery ROK KOD_GC [/ścieżka/config.php]\n  php generator/cli.php gallery-series ROK ID_SERII [/ścieżka/config.php]\n  php generator/cli.php refresh-series-statistics ROK [ID_SERII ...] [--config=/ścieżka/config.php]\n  php generator/cli.php prepare-event-photo ROK KOD_GC gallery ID\n  php generator/cli.php prepare-event-photo ROK KOD_GC local PLIK\n  php generator/cli.php refresh-event-avatars ROK KOD_GC [/ścieżka/config.php]\n  php generator/cli.php refresh-memories ROK [NICK ...] [--config=/ścieżka/config.php]\n  php generator/cli.php refresh-statistics ROK [ID ...] [--config=/ścieżka/config.php]\n  php generator/cli.php refresh-avatars ROK [/ścieżka/config.php]\n  php generator/cli.php refresh-memory-avatars ROK [/ścieżka/config.php]\n  php generator/cli.php build ROK\n  php generator/cli.php preview ROK [PORT]");
}

try {
    $command = $argv[1] ?? '';
    if ($command === 'refresh-event-catalogue' && ($argc === 3 || $argc === 4)) refreshEventCatalogue($argv[2], $argv[3] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'refresh-monthly-statistics' && ($argc === 3 || $argc === 4)) refreshMonthlyStatistics($argv[2], $argv[3] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'refresh-event-details' && ($argc === 3 || $argc === 4)) refreshEventDetails($argv[2], $argv[3] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'collect' && ($argc === 4 || $argc === 5)) collect($argv[2], $argv[3], $argv[4] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'gallery-series' && ($argc === 4 || $argc === 5)) collectSeriesGallery($argv[2], $argv[3], $argv[4] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'refresh-series-statistics' && $argc >= 3) {
        $ids = array_slice($argv, 3);
        $config = dirname(ROOT, 2) . '/geopulse/config.php';
        foreach ($ids as $key => $arg) if (str_starts_with($arg, '--config=')) {
            $config = substr($arg, 9);
            unset($ids[$key]);
        }
        refreshSeriesStatistics($argv[2], array_values($ids), $config);
    }
    elseif ($command === 'gallery' && ($argc === 4 || $argc === 5)) {
        $option = $argv[4] ?? null;
        if ($option !== null && str_starts_with($option, '--limit=')) {
            $value = substr($option, 8);
            if (!preg_match('/^[1-9][0-9]{0,3}$/D', $value)) fail('Limit zdjęć musi być liczbą od 1 do 9999');
            collectGallery($argv[2], $argv[3], dirname(ROOT, 2) . '/geopulse/config.php', (int)$value);
        } else collectGallery($argv[2], $argv[3], $option ?? dirname(ROOT, 2) . '/geopulse/config.php');
    }
    elseif ($command === 'prepare-event-photo' && $argc === 6 && in_array($argv[4], ['gallery', 'local'], true)) prepareEventPhoto($argv[2], $argv[3], $argv[5], $argv[4] === 'local');
    elseif ($command === 'refresh-avatars' && ($argc === 3 || $argc === 4)) refreshAvatars($argv[2], $argv[3] ?? dirname(ROOT, 2) . '/geopulse/config.php');
    elseif ($command === 'refresh-memory-avatars' && ($argc === 3 || $argc === 4)) refreshAvatars($argv[2], $argv[3] ?? dirname(ROOT, 2) . '/geopulse/config.php', true);
    elseif ($command === 'refresh-event-avatars' && ($argc === 4 || $argc === 5)) refreshAvatars($argv[2], $argv[4] ?? dirname(ROOT, 2) . '/geopulse/config.php', false, $argv[3]);
    elseif ($command === 'refresh-memories' && $argc >= 3) {
        $targets = array_slice($argv, 3);
        $config = dirname(ROOT, 2) . '/geopulse/config.php';
        foreach ($targets as $key => $arg) if (str_starts_with($arg, '--config=')) {
            $config = substr($arg, 9);
            unset($targets[$key]);
        }
        refreshMemories($argv[2], array_values($targets), $config);
    }
    elseif ($command === 'refresh-statistics' && $argc >= 3) {
        $ids = array_slice($argv, 3);
        $config = dirname(ROOT, 2) . '/geopulse/config.php';
        foreach ($ids as $key => $arg) if (str_starts_with($arg, '--config=')) {
            $config = substr($arg, 9);
            unset($ids[$key]);
        }
        refreshStatistics($argv[2], array_values($ids), $config);
    }
    elseif ($command === 'build' && $argc === 3) build($argv[2]);
    elseif ($command === 'preview' && ($argc === 3 || $argc === 4)) {
        edition($argv[2]);
        $port = $argv[3] ?? '8080';
        if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) fail('Niepoprawny port');
        $dir = ROOT . "/output/{$argv[2]}/current";
        if (!is_file("$dir/index.html")) fail('Najpierw zbuduj prezentację');
        echo "Podgląd: http://127.0.0.1:$port/ (Ctrl+C kończy)\n";
        passthru(escapeshellarg(PHP_BINARY) . ' -S ' . escapeshellarg("127.0.0.1:$port") . ' -t ' . escapeshellarg($dir), $status);
        exit($status);
    } else usage();
} catch (Throwable $e) {
    fwrite(STDERR, "Błąd: " . $e->getMessage() . "\n");
    exit(1);
}
