<?php
declare(strict_types=1);

// The gallery is a working cache, never an input to build().
function galleryRequest(string $url, string $cookie, ?array $post = null, bool $image = false, int $depth = 0): string {
    $host = parse_url($url, PHP_URL_HOST);
    $allowed = in_array($host, ['www.geocaching.com', 'img.geocaching.com'], true)
        || ($image && $host === 's3.amazonaws.com' && str_starts_with((string)parse_url($url, PHP_URL_PATH), '/gs-geo-images/'));
    if ($depth > 3 || parse_url($url, PHP_URL_SCHEME) !== 'https' || !$allowed) fail('Nieoczekiwany adres źródła galerii');
    $headers = ['Accept-Language: en-US'];
    if ($host === 'www.geocaching.com') $headers[] = 'Cookie: Culture=en-US; gspkauth=' . $cookie;
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Year-in-review gallery collector',
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $redirect = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
    curl_close($curl);
    if ($redirect && $post === null && !$image && $status === 301 && parse_url($redirect, PHP_URL_HOST) === 'www.geocaching.com' && str_starts_with((string)parse_url($redirect, PHP_URL_PATH), '/geocache/')) {
        return galleryRequest($redirect, $cookie, null, false, $depth + 1);
    }
    if ($redirect && $post === null && $image && in_array($status, [301, 302, 307, 308], true)) return galleryRequest($redirect, $cookie, null, true, $depth + 1);
    if ($body === false || $status !== 200) fail("Nie udało się pobrać " . ($image ? 'zdjęcia' : 'strony galerii') . " (HTTP $status); sprawdź sesję i dostępność źródła");
    return $body;
}

function galleryDocument(string $html): DOMDocument {
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$ok) fail('Nie można odczytać odpowiedzi galerii');
    return $doc;
}

function gallerySessions(string $config, string $gc): array {
    $pdo = db($config);
    try {
        $query = $pdo->prepare('SELECT cache_type FROM geopulse_cache WHERE gccode = ?');
        $query->execute([$gc]);
        $type = $query->fetchColumn();
        $rows = $pdo->query("SELECT name, value FROM geopulse_config WHERE name IN ('gspkauth_geopulse', 'gspkauth_geopulse_ok', 'gspkauth', 'gspkauth_ok')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $pdo->rollBack();
    } catch (Throwable $e) {
        fail('Nie można odczytać sesji GeoPulse; sprawdź uprawnienia bazy');
    }
    if ($type === false || !in_array((int)$type, [6, 13, 453, 3653, 1304], true)) fail("Nie znaleziono eventu $gc w bazie");
    $sessions = [];
    foreach (['gspkauth_geopulse', 'gspkauth'] as $name) {
        if (!empty($rows[$name . '_ok']) && !empty($rows[$name]) && !preg_match('/[\r\n;]/', $rows[$name])) $sessions[] = $rows[$name];
    }
    if (!$sessions) fail('Brak aktywnej sesji Geocaching.com w GeoPulse; odśwież ją dostępnym tam sposobem');
    return array_values(array_unique($sessions));
}

function gallerySave(string $dir, array $items, string $gc, bool $complete, string $message): void {
    ksort($items);
    $data = ['event' => $gc, 'complete' => $complete, 'report' => $message, 'photos' => array_values($items)];
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $temp = tempnam($dir, '.manifest-');
    if ($temp === false || file_put_contents($temp, $json) !== strlen($json) || !rename($temp, "$dir/manifest.json")) fail('Nie można zapisać metadanych galerii');
    $cards = '';
    foreach ($items as $item) {
        if (!isset($item['file'])) continue;
        $status = ($item['source_current'] ?? null) === false ? '<br>Brak w ostatniej pełnej galerii źródłowej' : '';
        $cards .= '<figure><a href="' . escape($item['file']) . '"><img loading="lazy" src="' . escape($item['file']) . '" alt=""></a><figcaption><code>' . escape($item['id']) . '</code><br>' . escape($item['description']) . $status . '</figcaption></figure>';
    }
    $html = '<!doctype html><html lang="pl"><meta charset="utf-8"><title>Galeria ' . escape($gc) . '</title><style>body{font-family:sans-serif;margin:2em}main{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1em}figure{margin:0}img{width:100%;height:180px;object-fit:contain;background:#ddd}code{overflow-wrap:anywhere}</style><h1>Galeria ' . escape($gc) . '</h1><p>' . escape($message) . '</p><main>' . $cards . '</main></html>';
    $temp = tempnam($dir, '.overview-');
    if ($temp === false || file_put_contents($temp, $html) !== strlen($html) || !rename($temp, "$dir/index.html")) fail('Nie można zapisać przeglądu galerii');
}

function collectGallery(string $year, string $gc, string $config, ?int $limit = null): void {
    edition($year);
    $gc = code($gc);
    $dir = ROOT . "/cache/galleries/$year/$gc";
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) fail('Nie można utworzyć cache galerii');
    $items = [];
    if (is_file("$dir/manifest.json")) {
        $old = jsonFile("$dir/manifest.json");
        foreach ($old['photos'] ?? [] as $item) if (isset($item['id']) && is_string($item['id'])) $items[$item['id']] = $item;
    }
    $pages = 0;
    $seen = [];
    $errors = 0;
    try {
        $listing = '';
        foreach (gallerySessions($config, $gc) as $candidate) {
            $listing = galleryRequest("https://www.geocaching.com/geocache/$gc", $candidate);
            if (str_contains($listing, '"isAuthenticated": true')) {
                $cookie = $candidate;
                break;
            }
        }
        if (!isset($cookie)) fail('Sesja Geocaching.com wygasła lub format odpowiedzi się zmienił');
        if (!preg_match('~gallery\\.aspx\\?guid=([0-9a-f-]{36})~i', $listing, $match)) fail('Nie znaleziono odnośnika do galerii wybranego eventu');
        $url = 'https://www.geocaching.com/seek/gallery.aspx?guid=' . strtolower($match[1]);
        $html = galleryRequest($url, $cookie);
        $expectedTotal = null;
        $expectedPages = null;
        do {
            $doc = galleryDocument($html);
            $xp = new DOMXPath($doc);
            $link = $xp->query('//*[@id="ctl00_ContentBody_GalleryItems_LinkVisit"]')->item(0);
            if (!$link || !preg_match('~/geocache/' . preg_quote($gc, '~') . '(?:[/?_]|$)~i', $link->getAttribute('href'))) fail('Odpowiedź nie jest galerią wskazanego eventu');
            $table = $xp->query('//*[@id="ctl00_ContentBody_GalleryItems_DataListGallery"]')->item(0);
            if (!$table && $pages === 0 && $xp->query('//p[normalize-space(.)="Sorry. There were no gallery images available."]')->length > 0) {
                $pages = 1;
                $expectedTotal = 0;
                break;
            }
            if (!$table) fail('Nie rozpoznano listy zdjęć; galeria może być niedostępna lub format się zmienił');
            $pages++;
            $plain = preg_replace('/\\s+/u', ' ', $doc->textContent);
            if (preg_match('/Total Records:\\s*([0-9,]+)\\s*-\\s*Page:\\s*(\\d+)\\s+of\\s+(\\d+)/i', $plain, $m)) {
                $total = (int)str_replace(',', '', $m[1]);
                $current = (int)$m[2];
                $last = (int)$m[3];
                if ($current !== $pages || ($expectedTotal !== null && ($expectedTotal !== $total || $expectedPages !== $last))) fail('Stronicowanie galerii zmieniło się podczas pobierania');
                $expectedTotal = $total;
                $expectedPages = $last;
            } else {
                if ($pages !== 1) fail('Brak informacji o dalszych stronach galerii');
                $last = 1;
            }
            foreach ($xp->query('.//a[contains(concat(" ", normalize-space(@class), " "), " imageLink ")]', $table) as $anchor) {
                $source = $anchor->getAttribute('href');
                if (!preg_match('~^https://img\\.geocaching\\.com/cache/(?:log/large/)?([0-9a-f-]{36})\\.(jpg|jpeg|png|gif|webp)$~i', $source, $im)) fail('Nieznany format adresu zdjęcia w galerii');
                $id = strtolower($im[1]);
                if (isset($seen[$id])) fail('Powtórzone zdjęcie podczas stronicowania; spróbuj ponownie');
                $seen[$id] = true;
                $descriptionNode = $xp->query('.//*[contains(concat(" ", normalize-space(@class), " "), " image-description ")]', $anchor->parentNode)->item(0);
                $item = ['id' => $id, 'source' => $source, 'description' => trim($descriptionNode?->textContent ?? '')];
                // The gallery's /log/large/ URL redirects to a 640px "_l" image.
                // The unsuffixed image is available through the canonical cache URL.
                $downloadSource = 'https://img.geocaching.com/cache/' . $im[1] . '.' . strtolower($im[2]);
                if (preg_match('~https://www\\.geocaching\\.com/seek/log\\.aspx\\?LUID=([0-9a-f-]{36})~i', $anchor->getAttribute('data-title'), $log)) $item['log'] = 'https://www.geocaching.com/seek/log.aspx?LUID=' . strtolower($log[1]);
                $file = $id . '.' . strtolower($im[2]);
                $existing = "$dir/$file";
                $priorHash = $items[$id]['sha256'] ?? null;
                $valid = ($items[$id]['download_source'] ?? null) === $downloadSource
                    && is_file($existing) && @getimagesize($existing) !== false
                    && ($priorHash === null || (is_string($priorHash) && hash_file('sha256', $existing) === $priorHash));
                if (!$valid) {
                    try {
                        $body = galleryRequest($downloadSource, $cookie, null, true);
                        if (@getimagesizefromstring($body) === false) fail('Odpowiedź nie jest poprawnym zdjęciem');
                        $temp = tempnam($dir, '.photo-');
                        if ($temp === false || file_put_contents($temp, $body) !== strlen($body) || !rename($temp, $existing)) fail('Nie można zapisać zdjęcia');
                    } catch (Throwable $e) {
                        $errors++;
                        fwrite(STDERR, "Nie pobrano zdjęcia $id: " . $e->getMessage() . "\n");
                        if (!isset($items[$id])) $items[$id] = $item;
                        gallerySave($dir, $items, $gc, false, 'Pobieranie w toku lub niepełne.');
                        continue;
                    }
                }
                $item['file'] = $file;
                $item['download_source'] = $downloadSource;
                $item['sha256'] = hash_file('sha256', $existing);
                $items[$id] = $item;
                gallerySave($dir, $items, $gc, false, 'Pobieranie w toku lub niepełne.');
                if ($limit !== null && count($seen) >= $limit) {
                    $message = "Pobrano do $limit zdjęć; galeria jest niepełna.";
                    gallerySave($dir, $items, $gc, false, $message);
                    echo "$message\nPrzegląd: $dir/index.html\n";
                    return;
                }
            }
            if ($pages < $last) {
                $target = null;
                foreach ($xp->query('//a[@href]') as $a) {
                    $label = trim($a->textContent);
                    if (($label === (string)($pages + 1) || $label === 'Next >') && preg_match("/^javascript:__doPostBack\\('([^']+)',\\s*''\\)$/", $a->getAttribute('href'), $next)) { $target = $next[1]; break; }
                }
                if ($target === null) fail('Nie znaleziono następnej strony galerii');
                $form = [];
                foreach ($xp->query('//form[@id="aspnetForm"]//input[@type="hidden"]') as $input) $form[$input->getAttribute('name')] = $input->getAttribute('value');
                if (!isset($form['__VIEWSTATE'])) fail('Brak danych formularza stronicowania');
                $form['__EVENTTARGET'] = $target;
                $form['__EVENTARGUMENT'] = '';
                $html = galleryRequest($url, $cookie, $form);
            }
        } while ($pages < $last);
        if ($expectedTotal !== null && count($seen) !== $expectedTotal) fail('Liczba zdjęć nie zgadza się z liczbą podaną przez galerię');
        if (!$seen && $expectedTotal === null) fail('Nie można potwierdzić pustej galerii ani jej kompletności');
        if ($errors) fail("Nie pobrano $errors zdjęć; ponów polecenie");
        $oldCount = 0;
        foreach ($items as $id => &$item) {
            $item['source_current'] = isset($seen[$id]);
            if (!$item['source_current']) $oldCount++;
        }
        unset($item);
        $message = 'Pobrano ' . count($seen) . " zdjęć ze stron: $pages. W cache zachowano $oldCount starszych zdjęć nieobecnych w aktualnym źródle. Źródło nie podaje autorów w widoku galerii; odnośniki do logów zapisano, gdy były dostępne. Dostępność zależy od uprawnień sesji.";
        gallerySave($dir, $items, $gc, true, $message);
        echo "$message\nPrzegląd: $dir/index.html\n";
    } catch (Throwable $e) {
        gallerySave($dir, $items, $gc, false, 'Wynik niepełny: ' . $e->getMessage());
        throw $e;
    }
}
