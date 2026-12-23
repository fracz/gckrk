<?php
declare(strict_types=1);

function memorySnapshot(string $dir): array {
    $path = "$dir/snapshots/memories.json";
    if (!is_file($path)) return [];
    $data = jsonFile($path);
    if (!isset($data['memories']) || !is_array($data['memories']) || !array_is_list($data['memories'])) fail('Niepoprawny snapshot wspomnień');
    $seen = [];
    foreach ($data['memories'] as $entry) {
        if (!is_array($entry)) fail('Niepoprawne wspomnienie w snapshocie');
        $nick = text($entry['nickname'] ?? null, 'nickname');
        text($entry['text'] ?? null, 'text', false);
        $photos = strings($entry['photos'] ?? null, 'photos');
        if (count($photos) > 2 || isset($seen[$nick]) || (trim($entry['text']) === '' && !$photos)) fail('Niepoprawne lub powtórzone wspomnienie w snapshocie');
        foreach ($photos as $photo) if (!preg_match('~^media/memories/[a-f0-9]{64}\.(jpg|png|gif|webp)$~D', $photo)) fail('Niepoprawna ścieżka zdjęcia wspomnienia');
        $seen[$nick] = true;
    }
    return $data['memories'];
}

function refreshMemories(string $year, array $targets, string $config): void {
    [$dir] = edition($year);
    $settings = jsonFile("$dir/edition.json");
    $table = $settings['memories_table'] ?? "podsumowanie$year";
    if (!is_string($table) || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $table)) fail('Niepoprawna nazwa memories_table');
    foreach ($targets as $target) text($target, 'nick');
    if (count($targets) !== count(array_unique($targets))) fail('Powtórzony nick');
    $previous = memorySnapshot($dir);
    $pdo = db($config);
    try {
        $rows = $pdo->query("SELECT username, description, photo1, photo2 FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        $pdo->rollBack();
    } catch (Throwable $e) {
        fail('Nie udało się odczytać wspomnień z bazy. Sprawdź uprawnienia i schemat źródła.');
    }
    $source = [];
    foreach ($rows as $row) {
        $nick = $row['username'];
        if (($nick === null || (is_string($nick) && trim($nick) === ''))
            && trim((string)($row['description'] ?? '')) === ''
            && empty($row['photo1']) && empty($row['photo2'])) continue;
        if (!is_string($nick) || trim($nick) === '') fail('Niepoprawny nick w źródle wspomnień');
        if (isset($source[$nick])) fail('Powtórzony nick w źródle wspomnień');
        $source[$nick] = $row;
    }
    foreach ($targets as $target) if (!isset($source[$target])) fail("Nie znaleziono autora: $target");
    $result = [];
    foreach ($previous as $entry) {
        if ($targets || isset($source[$entry['nickname']])) $result[$entry['nickname']] = $entry;
    }
    $selected = $targets ?: array_keys($source);
    if (!$targets) sort($selected, SORT_STRING);
    $assets = [];
    foreach ($selected as $nick) {
        $row = $source[$nick];
        $description = $row['description'] ?? '';
        if (!is_string($description) || !mb_check_encoding($description, 'UTF-8') || !mb_check_encoding($nick, 'UTF-8')) fail('Niepoprawny tekst w źródle wspomnień');
        $photos = [];
        foreach (['photo1', 'photo2'] as $field) {
            $bytes = $row[$field];
            if ($bytes === null || $bytes === '') continue;
            if (!is_string($bytes)) fail('Niepoprawne zdjęcie w źródle wspomnień');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$mime] ?? null;
            if (!$ext || @getimagesizefromstring($bytes) === false) fail('Nieobsługiwane lub uszkodzone zdjęcie wspomnienia');
            $path = 'media/memories/' . hash('sha256', $bytes) . ".$ext";
            $photos[] = $path;
            $assets[$path] = $bytes;
        }
        if (trim($description) !== '' || $photos) $result[$nick] = ['nickname' => $nick, 'text' => $description, 'photos' => $photos];
        else unset($result[$nick]);
    }
    $mediaDir = "$dir/media/memories";
    if ($assets && !is_dir($mediaDir) && !mkdir($mediaDir, 0775, true)) fail('Nie można utworzyć katalogu zdjęć wspomnień');
    foreach ($assets as $path => $bytes) {
        $destination = "$dir/$path";
        if (is_file($destination) && hash_file('sha256', $destination) === hash('sha256', $bytes)) continue;
        $tmp = tempnam($mediaDir, '.memory-');
        if ($tmp === false || file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $destination)) fail('Nie można zapisać zdjęcia wspomnienia');
    }
    $snapshotDir = "$dir/snapshots";
    if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true)) fail('Nie można utworzyć katalogu snapshotów');
    $json = json_encode(['memories' => array_values($result)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $tmp = tempnam($snapshotDir, '.memories-');
    if ($tmp === false || file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, "$snapshotDir/memories.json")) fail('Nie można zapisać snapshotu wspomnień');
    echo 'Zapisano wspomnienia: ' . count($result) . ".\n";
}

function memorySlides(string $dir, array &$photos): array {
    $slides = [];
    foreach (memorySnapshot($dir) as $entry) {
        $nick = escape($entry['nickname']);
        $content = $entry['text'];
        // Keep every character, including whitespace, while splitting at readable boundaries.
        while ($content !== '' && trim($entry['text']) !== '') {
            if (mb_strlen($content, 'UTF-8') <= 420) {
                $part = $content;
            } else {
                $head = mb_substr($content, 0, 420, 'UTF-8');
                preg_match_all('/\s+/u', $head, $matches, PREG_OFFSET_CAPTURE);
                $boundary = $matches[0] ? end($matches[0])[1] : 0;
                $part = $boundary > 100 ? substr($head, 0, $boundary) : $head;
            }
            $content = substr($content, strlen($part));
            if (trim($content) === '') {
                $part .= $content;
                $content = '';
            }
            $slides[] = '<section class="memory"><h2>' . $nick . '</h2><p>' . escape($part) . '</p></section>';
        }
        foreach ($entry['photos'] as $path) {
            $base = realpath("$dir/media/memories");
            $image = realpath("$dir/$path");
            if (!$base || !$image || !str_starts_with($image, $base . DIRECTORY_SEPARATOR) || !is_file($image) || !is_readable($image) || hash_file('sha256', $image) !== pathinfo($path, PATHINFO_FILENAME)) fail('Brak lub uszkodzone zdjęcie wspomnienia');
            $name = 'memory-' . basename($path);
            $photos[$name] = $image;
            $slides[] = '<section class="memory"><h2>' . $nick . '</h2><img src="media/' . $name . '" alt=""></section>';
        }
    }
    return $slides;
}
