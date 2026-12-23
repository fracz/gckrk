<?php
declare(strict_types=1);

// Explicitly promote one gallery or local image into immutable edition media.
function prepareEventPhoto(string $year, string $gc, string $input, bool $local): void {
    [$dir] = edition($year);
    $gc = code($gc);
    if (!is_file("$dir/events/$gc.json")) {
        [, $events] = edition($year);
        $found = false;
        foreach (seriesDefinitions($dir, $events) as $series) {
            if (in_array($gc, $series['members'], true)) $found = true;
        }
        if (!$found) fail("Brak konfiguracji eventu lub członkostwa w serii: $gc");
    }
    $metadata = [];
    if ($local) {
        $source = $input;
        $metadata = ['description' => basename($input)];
    } else {
        $gallery = ROOT . "/cache/galleries/$year/$gc";
        $manifest = jsonFile("$gallery/manifest.json");
        $matches = array_values(array_filter($manifest['photos'] ?? [], fn($item) => ($item['id'] ?? null) === $input));
        if (count($matches) !== 1 || !isset($matches[0]['file']) || basename($matches[0]['file']) !== $matches[0]['file']) fail("Nie znaleziono zdjęcia $input w galerii $gc");
        $item = $matches[0];
        $source = "$gallery/{$item['file']}";
        foreach (['id', 'source', 'log', 'author', 'description'] as $key) {
            if (isset($item[$key]) && is_string($item[$key])) $metadata[$key] = $item[$key];
        }
        if (!is_file($source) || !isset($item['sha256']) || hash_file('sha256', $source) !== $item['sha256']) fail('Brak zdjęcia lub suma kontrolna nie zgadza się z manifestem; ponów pobieranie galerii');
    }
    $bytes = @file_get_contents($source);
    if ($bytes === false) fail('Nie można odczytać zdjęcia');
    $jpeg = prepareMemoryPhoto($bytes);
    $hash = hash('sha256', $jpeg);
    $relative = "media/events/$gc/$hash.jpg";
    $target = "$dir/$relative";
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) fail('Nie można utworzyć katalogu zdjęć');
    if (is_file($target)) {
        if (hash_file('sha256', $target) !== $hash) fail("Uszkodzony istniejący plik: $relative");
    } elseif (file_put_contents($target, $jpeg, LOCK_EX) !== strlen($jpeg)) {
        @unlink($target);
        fail('Nie można zapisać wybranego zdjęcia');
    }
    $entry = ['path' => $relative] + $metadata;
    echo "Dodaj do konfiguracji eventu:\n" . json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
}

function eventPhotoHtml(string $dir, string $gc, mixed $entry, array &$photos): string {
    if (!is_array($entry) || array_is_list($entry)) fail("Zdjęcie $gc musi być obiektem");
    $path = text($entry['path'] ?? null, "$gc.photos.path");
    $fit = $entry['fit'] ?? 'contain';
    if (!in_array($fit, ['contain', 'cover'], true)) fail("Niepoprawne dopasowanie zdjęcia $gc (contain lub cover)");
    $position = $entry['position'] ?? '50% 50%';
    if (!is_string($position) || !preg_match('/^(100|[0-9]{1,2})% (100|[0-9]{1,2})%$/D', $position)) fail("Niepoprawne kadrowanie zdjęcia $gc: użyj np. 50% 50%");
    foreach (['id', 'source', 'log', 'author', 'description'] as $key) if (isset($entry[$key])) text($entry[$key], "$gc.photos.$key", false);
    $media = realpath("$dir/media");
    $image = realpath("$dir/$path");
    if (!$media || !$image || !str_starts_with($image, $media . DIRECTORY_SEPARATOR) || !is_file($image) || !is_readable($image)) fail("Brak lokalnego zdjęcia $gc w katalogu media: $path");
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($image);
    $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if (!$extension) fail("Nieobsługiwany format zdjęcia $gc");
    $name = $gc . '-' . hash_file('sha256', $image) . '.' . $extension;
    $photos[$name] = $image;
    $credit = trim($entry['author'] ?? '');
    $caption = $credit === '' ? '' : '<figcaption>' . escape($credit) . '</figcaption>';
    return '<figure><img src="media/' . $name . '" alt="" style="object-fit:' . $fit . ';object-position:' . $position . '">' . $caption . '</figure>';
}

function eventPhotoSlides(string $dir, string $gc, array $event, array &$photos, string $coverCopy, array $intros = []): array {
    $cover = eventPhotoHtml($dir, $gc, $event['cover'], $photos);
    $headerPosition = $event['header_position'] ?? 'top';
    if (!in_array($headerPosition, ['top', 'bottom'], true)) fail("$gc.header_position musi być top lub bottom");
    $groups = $event['photo_sequence'] ?? [];
    if (!is_array($groups) || !array_is_list($groups)) fail("$gc.photo_sequence musi być tablicą grup zdjęć");
    $offset = count($intros);
    $sequence = '';
    foreach ($intros as $index => $intro) $sequence .= '<div class="event-series-intro fragment" data-fragment-index="' . $index . '">' . $intro . '</div>';
    foreach ($groups as $index => $group) {
        if (!is_array($group) || !array_is_list($group) || count($group) < 1 || count($group) > 3) fail("Grupa zdjęć $gc musi zawierać od jednego do trzech zdjęć");
        $images = '';
        foreach ($group as $entry) $images .= eventPhotoHtml($dir, $gc, $entry, $photos);
        $sequence .= '<div class="event-sequence fragment" data-fragment-index="' . ($index + $offset) . '">' . $images . '</div>';
    }
    $quotes = $event['quotes'] ?? [];
    if (!is_array($quotes) || !array_is_list($quotes)) fail("$gc.quotes musi być tablicą cytatów");
    $quoteCards = [];
    foreach ($quotes as $quote) {
        if (!is_array($quote) || array_is_list($quote)) fail("Cytat $gc musi być obiektem");
        $author = text($quote['author'] ?? null, "$gc.quotes.author");
        $body = text($quote['text'] ?? null, "$gc.quotes.text");
        $log = text($quote['log'] ?? null, "$gc.quotes.log");
        if (!preg_match('~^https://coord\.info/GL[0-9A-Z]+$~D', $log)) fail("Niepoprawny link do logu $gc");
        $quoteCards[] = '<article class="event-quote-card"><blockquote>„' . nl2br(escape($body)) . '”</blockquote><a class="event-quote-author" href="' . escape($log) . '">' . memoryAvatarHtml($dir, $author) . '<span>' . escape($author) . '</span></a></article>';
    }
    foreach (array_chunk($quoteCards, 3) as $index => $cards) {
        $sequence .= '<div class="event-quotes fragment" data-fragment-index="' . (count($groups) + $index + $offset) . '">' . implode('', $cards) . '</div>';
    }
    if (!preg_match('/src="(media\/[^"]+)"/', $cover, $match)) fail("Nie można przygotować okładki $gc");
    $fit = $event['cover']['fit'] ?? 'cover';
    $position = $event['cover']['position'] ?? '50% 50%';
    return ['<section data-background-image="' . $match[1] . '" data-background-size="' . $fit . '" data-background-position="' . $position . '"><div class="event-cover header-' . $headerPosition . '">' . $cover . $sequence . '<div class="cover-copy">' . $coverCopy . '</div></div></section>'];
}
