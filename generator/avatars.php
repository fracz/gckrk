<?php
declare(strict_types=1);

function avatarMime(string $contents): ?string {
    $info = @getimagesizefromstring($contents);
    $mime = $info['mime'] ?? null;
    return in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) ? $mime : null;
}

function downloadAvatar(string $url): ?string {
    for ($redirects = 0; $redirects <= 2; $redirects++) {
        $parts = parse_url($url);
        $allowedHost = ($parts['host'] ?? '') === 'img.geocaching.com'
            || (($parts['host'] ?? '') === 's3.amazonaws.com' && str_starts_with($parts['path'] ?? '', '/gs-geo-images/'))
            || (($parts['host'] ?? '') === 'www.geocaching.com' && ($parts['path'] ?? '') === '/images/default_avatar.png');
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !$allowedHost || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
        $contents = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$contents): int {
                if (strlen($contents) + strlen($chunk) > 2 * 1024 * 1024) return 0;
                $contents .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $redirect = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        curl_close($curl);
        if (!$ok) return null;
        if ($status === 200) return avatarMime($contents) !== null ? $contents : null;
        if (!in_array($status, [301, 302, 303, 307, 308], true) || !is_string($redirect) || $redirect === '') return null;
        $url = $redirect;
    }
    return null;
}

function refreshAvatars(string $year, string $config, bool $memoriesOnly = false, ?string $eventCode = null): void {
    [$dir] = edition($year);
    $people = [];
    foreach (($memoriesOnly || $eventCode !== null) ? [] : statisticsDefinitions($dir) as $id => $definition) {
        if (!in_array($definition['source']['kind'], ['project-gc-top-finders', 'project-gc-profile-ranking'], true)) continue;
        $path = "$dir/snapshots/$id.json";
        if (!is_file($path)) {
            fwrite(STDERR, "$id: brak snapshotu rankingu\n");
            continue;
        }
        $snapshot = jsonFile($path);
        $rows = $snapshot['rows'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) fail("Niepoprawny snapshot $id");
        foreach (array_slice($rows, 0, $definition['display']['top']) as $row) {
            if (!is_int($row['id'] ?? null) || $row['id'] < 1 || !is_string($row['name'] ?? null) || $row['name'] === '') fail("Niepoprawna osoba w rankingu $id");
            if (isset($people[$row['id']]) && $people[$row['id']] !== $row['name']) fail('Sprzeczne nazwy profilu w snapshotach');
            $people[$row['id']] = $row['name'];
        }
    }
    if ($eventCode !== null) {
        $gc = code($eventCode);
        $event = jsonFile("$dir/events/$gc.json");
        foreach (strings($event['organizers'] ?? null, "$gc.organizers") as $nickname) $people['memory-' . hash('sha256', $nickname)] = $nickname;
        $quotes = $event['quotes'] ?? [];
        if (!is_array($quotes) || !array_is_list($quotes)) fail("$gc.quotes musi być tablicą cytatów");
        foreach ($quotes as $quote) {
            if (!is_array($quote)) fail("Niepoprawny cytat $gc");
            $nickname = text($quote['author'] ?? null, "$gc.quotes.author");
            $people['memory-' . hash('sha256', $nickname)] = $nickname;
        }
    } else {
        foreach (memorySnapshot($dir) as $memory) {
            $people['memory-' . hash('sha256', $memory['nickname'])] = $memory['nickname'];
        }
    }
    if (!$people) fail('Brak osób do pobrania avatarów');
    $pdo = db($config);
    $urls = [];
    try {
        $query = $pdo->prepare('SELECT username, avatar_url FROM geopulse_user WHERE username = ?');
        foreach ($people as $id => $name) {
            $query->execute([$name]);
            $user = $query->fetch(PDO::FETCH_ASSOC);
            if ($user && $user['username'] === $name && is_string($user['avatar_url']) && $user['avatar_url'] !== '') $urls[$id] = $user['avatar_url'];
        }
        $pdo->rollBack();
    } catch (Throwable $e) { fail('Nie udało się odczytać avatarów z GeoPulse'); }
    $legacy = require dirname(ROOT) . '/user_avatars.php';
    if (!is_array($legacy)) fail('Niepoprawny archiwalny spis avatarów');
    foreach ($people as $id => $name) {
        if (is_string($id) && str_starts_with($id, 'memory-') && !isset($urls[$id]) && is_string($legacy[$name] ?? null)) {
            $urls[$id] = $legacy[$name];
        }
    }
    $avatarDir = "$dir/media/avatars";
    if (!is_dir($avatarDir) && !mkdir($avatarDir, 0775, true) && !is_dir($avatarDir)) fail('Nie można utworzyć katalogu avatarów');
    $saved = 0;
    foreach ($people as $id => $name) {
        $url = $urls[$id] ?? null;
        if ($url === null) {
            echo "$name: brak adresu w GeoPulse\n";
            continue;
        }
        $contents = downloadAvatar($url);
        if ($contents === null) {
            fwrite(STDERR, "$name: nie udało się pobrać obrazu; zachowano poprzedni, jeśli istnieje\n");
            continue;
        }
        $tmp = tempnam($avatarDir, '.avatar-');
        if ($tmp === false) fail('Nie można przygotować avatara');
        try {
            if (file_put_contents($tmp, $contents) !== strlen($contents) || !rename($tmp, "$avatarDir/$id.img")) fail("Nie można zapisać avatara $name");
        } finally { if (is_file($tmp)) unlink($tmp); }
        $saved++;
    }
    echo "Zapisano $saved avatarów z " . count($people) . " osób. Braki pozostają bez zmian w GeoPulse.\n";
}

function avatarHtml(string $dir, int $id): string {
    $path = "$dir/media/avatars/$id.img";
    if (!is_file($path)) return '<span class="avatar placeholder" aria-hidden="true"></span>';
    $contents = file_get_contents($path);
    $mime = is_string($contents) ? avatarMime($contents) : null;
    if ($mime === null) fail("Niepoprawny lokalny avatar profilu $id");
    return '<span class="avatar"><img src="data:' . $mime . ';base64,' . base64_encode($contents) . '" alt=""></span>';
}

function memoryAvatarHtml(string $dir, string $nickname): string {
    $path = "$dir/media/avatars/memory-" . hash('sha256', $nickname) . '.img';
    if (is_file($path)) {
        $contents = file_get_contents($path);
        $mime = is_string($contents) ? avatarMime($contents) : null;
        if ($mime === null) fail('Niepoprawny lokalny avatar autora wspomnienia');
        return '<span class="avatar"><img src="data:' . $mime . ';base64,' . base64_encode($contents) . '" alt=""></span>';
    }
    foreach (statisticsDefinitions($dir) as $id => $definition) {
        if (!in_array($definition['source']['kind'], ['project-gc-top-finders', 'project-gc-profile-ranking'], true) || !is_file("$dir/snapshots/$id.json")) continue;
        $snapshot = jsonFile("$dir/snapshots/$id.json");
        foreach (($snapshot['rows'] ?? []) as $row) {
            if (($row['name'] ?? null) === $nickname && is_int($row['id'] ?? null) && $row['id'] > 0) return avatarHtml($dir, $row['id']);
        }
    }
    return '<span class="avatar placeholder" aria-hidden="true"></span>';
}
