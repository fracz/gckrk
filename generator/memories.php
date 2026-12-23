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

function prepareMemoryPhoto(string $bytes): string {
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) fail('Nieobsługiwane lub uszkodzone zdjęcie wspomnienia');
    if (!extension_loaded('gd') || !extension_loaded('exif')) fail('Przygotowanie zdjęć wymaga rozszerzeń PHP GD i EXIF');
    $orientation = 1;
    if ($info['mime'] === 'image/jpeg') {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) fail('Nie można odczytać orientacji zdjęcia');
        try {
            if (fwrite($stream, $bytes) !== strlen($bytes) || !rewind($stream)) fail('Nie można odczytać orientacji zdjęcia');
            $exif = @exif_read_data($stream);
            $orientation = (int)($exif['Orientation'] ?? 1);
        } finally {
            fclose($stream);
        }
    }
    $image = @imagecreatefromstring($bytes);
    if ($image === false) fail('Nie można zdekodować zdjęcia wspomnienia');
    try {
        if (in_array($orientation, [2, 4, 5, 7], true) && !imageflip($image, IMG_FLIP_HORIZONTAL)) fail('Nie można poprawić orientacji zdjęcia');
        $angle = match ($orientation) { 3, 4 => 180, 5, 8 => 90, 6, 7 => -90, default => 0 };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated === false) fail('Nie można obrócić zdjęcia');
            imagedestroy($image);
            $image = $rotated;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 2000 / max($width, $height));
        $outWidth = max(1, (int)round($width * $scale));
        $outHeight = max(1, (int)round($height * $scale));
        $output = imagecreatetruecolor($outWidth, $outHeight);
        if ($output === false) fail('Nie można przygotować zdjęcia');
        try {
            imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
            if (!imagecopyresampled($output, $image, 0, 0, 0, 0, $outWidth, $outHeight, $width, $height)) fail('Nie można zmniejszyć zdjęcia');
            ob_start();
            try {
                if (!imagejpeg($output, null, 85)) fail('Nie można zapisać zdjęcia JPEG');
                $jpeg = ob_get_contents();
                if (!is_string($jpeg) || $jpeg === '') fail('Nie można zapisać zdjęcia JPEG');
            } finally {
                ob_end_clean();
            }
            return $jpeg;
        } finally {
            imagedestroy($output);
        }
    } finally {
        imagedestroy($image);
    }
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
            $bytes = prepareMemoryPhoto($bytes);
            $path = 'media/memories/' . hash('sha256', $bytes) . '.jpg';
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
    $order = memoryOrder($settings);
    $new = array_values(array_diff(array_keys($result), $order));
    sort($new, SORT_STRING);
    $settings['memory_order'] = array_merge($order, $new);
    $settingsJson = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $json = json_encode(['memories' => array_values($result)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $tmp = tempnam($snapshotDir, '.memories-');
    if ($tmp === false || file_put_contents($tmp, $json) !== strlen($json)) fail('Nie można przygotować snapshotu wspomnień');
    // Append first: if the snapshot replacement fails, restore the original settings.
    // An order entry without a corresponding submission is harmless even after interruption.
    if ($new) {
        $settingsPath = "$dir/edition.json";
        $original = file_get_contents($settingsPath);
        $settingsTmp = tempnam($dir, '.edition-');
        if ($original === false || $settingsTmp === false || file_put_contents($settingsTmp, $settingsJson) !== strlen($settingsJson) || !rename($settingsTmp, $settingsPath)) fail('Nie można zapisać kolejności wspomnień');
    }
    if (!rename($tmp, "$snapshotDir/memories.json")) {
        if ($new && file_put_contents($settingsPath, $original) !== strlen($original)) fail('Nie można zapisać snapshotu ani przywrócić kolejności wspomnień');
        fail('Nie można zapisać snapshotu wspomnień');
    }
    echo 'Zapisano wspomnienia: ' . count($result) . ".\n";
}

function memoryOrder(array $settings): array {
    $order = strings($settings['memory_order'] ?? [], 'memory_order');
    if (count($order) !== count(array_unique($order))) fail('Powtórzony nick w memory_order');
    return $order;
}

function orderedMemories(string $dir): array {
    $entries = memorySnapshot($dir);
    $settings = jsonFile("$dir/edition.json");
    $order = memoryOrder($settings);
    $byNick = [];
    foreach ($entries as $entry) $byNick[$entry['nickname']] = $entry;
    $ordered = [];
    foreach ($order as $nickname) {
        if (isset($byNick[$nickname])) {
            $ordered[] = $byNick[$nickname];
            unset($byNick[$nickname]);
        }
    }
    ksort($byNick, SORT_STRING);
    foreach ($byNick as $entry) $ordered[] = $entry;
    return $ordered;
}

function memoryGroups(array $entries, int $slots): array {
    if ($slots < 1) {
        if ($entries) fail('Dodaj miejsce na wspomnienia do układu prezentacji');
        return [];
    }
    $groups = array_fill(0, $slots, []);
    $count = count($entries);
    if ($count < $slots) {
        foreach ($entries as $i => $entry) $groups[(int)floor(($i + 0.5) * $slots / $count)][] = $entry;
    } else {
        $offset = 0;
        for ($i = 0; $i < $slots; $i++) {
            $size = intdiv($count, $slots) + ($i < $count % $slots ? 1 : 0);
            $groups[$i] = array_slice($entries, $offset, $size);
            $offset += $size;
        }
    }
    return $groups;
}

function memorySlides(string $dir, array &$photos, array $ordered): array {
    $slides = [];
    foreach ($ordered as $entry) {
        $nick = escape($entry['nickname']);
        $text = trim($entry['text']) === '' ? '' : '<div class="memory-text' . (mb_strlen($entry['text'], 'UTF-8') < 100 ? ' short' : '') . '"><p class="fragment memory-blur">' . escape($entry['text']) . '</p></div>';
        $images = '';
        foreach ($entry['photos'] as $path) {
            $base = realpath("$dir/media/memories");
            $image = realpath("$dir/$path");
            if (!$base || !$image || !str_starts_with($image, $base . DIRECTORY_SEPARATOR) || !is_file($image) || !is_readable($image) || hash_file('sha256', $image) !== pathinfo($path, PATHINFO_FILENAME)) fail('Brak lub uszkodzone zdjęcie wspomnienia');
            $name = 'memory-' . basename($path);
            $photos[$name] = $image;
            $images .= '<img src="media/' . $name . '" alt="">';
        }
        $header = '<header data-id="memory-header">' . memoryAvatarHtml($dir, $entry['nickname']) . '<h2>' . $nick . '</h2></header>';
        $animation = $text !== '' && $images !== '' ? ' data-auto-animate data-auto-animate-id="memory-' . hash('sha256', $entry['nickname']) . '"' : '';
        if ($text !== '') $slides[] = '<section class="memory"' . $animation . '><div class="memory-layout">' . $header . $text . '</div></section>';
        if ($images !== '') $slides[] = '<section class="memory"' . $animation . '><div class="memory-layout">' . $header . '<div class="memory-photos only">' . $images . '</div></div></section>';
    }
    return $slides;
}
