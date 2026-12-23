<?php
declare(strict_types=1);

// Series membership and editorial choices are explicit, durable edition inputs.
function seriesDefinitions(string $dir, array $editionEvents): array {
    $path = "$dir/series.json";
    if (!is_file($path)) return [];
    $definitions = jsonFile($path);
    $known = jsonFile("$dir/snapshots/series-events.json");
    $membersUsed = [];
    foreach ($definitions as $id => $series) {
        if (!is_string($id) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || !is_array($series) || array_is_list($series)) fail("Niepoprawna definicja serii: $id");
        text($series['title'] ?? null, "$id.title");
        text($series['date_label'] ?? null, "$id.date_label");
        text($series['description'] ?? null, "$id.description", false);
        strings($series['organizers'] ?? null, "$id.organizers");
        strings($series['points'] ?? null, "$id.points");
        if (isset($series['show_members']) && !is_bool($series['show_members'])) fail("$id.show_members musi być wartością logiczną");
        $members = strings($series['members'] ?? null, "$id.members");
        if (count($members) < 2) fail("Seria $id musi zawierać co najmniej dwa eventy");
        foreach ($members as $gc) {
            if (code($gc) !== $gc || !isset($known[$gc]) || !is_array($known[$gc])) fail("Nieznany członek serii $id: $gc");
            if (isset($membersUsed[$gc])) fail("Powtórzony członek serii $id: $gc (już w {$membersUsed[$gc]})");
            $membersUsed[$gc] = $id;
        }
        $before = $series['before'] ?? null;
        if ($before !== null && (!is_string($before) || !in_array($before, $editionEvents, true))) fail("Nieznana pozycja serii $id: before");
    }
    return $definitions;
}

function seriesSlide(string $dir, string $id, array $series, array &$photos): array {
    $organizers = strings($series['organizers'], "$id.organizers");
    $organizerHtml = implode(' ', array_map(fn($name) => '<a class="event-owner" href="https://www.geocaching.com/p/default.aspx?u=' . rawurlencode($name) . '">' . memoryAvatarHtml($dir, $name) . '<span>' . escape($name) . '</span></a>', $organizers));
    $copy = '<p class="eyebrow">' . escape($series['date_label']) . '</p><div class="event-heading"><h1>' . escape($series['title']) . '</h1></div>'
        . ($organizerHtml !== '' ? '<p class="event-owners">' . $organizerHtml . '</p>' : '')
        . ($series['description'] !== '' ? '<p>' . nl2br(escape($series['description'])) . '</p>' : '');
    $items = implode('', array_map(fn($point) => '<li>' . escape($point) . '</li>', $series['points']));
    if ($items !== '') $copy .= '<ul>' . $items . '</ul>';
    if (isset($series['cover'])) return eventPhotoSlides($dir, 'series-' . $id, $series, $photos, $copy);
    if (!empty($series['photo_sequence'])) fail("Dodaj okładkę serii $id przed sekwencją zdjęć");
    if (!empty($series['quotes'])) fail("Dodaj okładkę serii $id przed cytatami");
    return ['<section><div class="event no-photo"><div class="copy">' . $copy . '</div></div></section>'];
}

function collectSeriesGallery(string $year, string $id, string $config): void {
    [$dir, $events] = edition($year);
    $series = seriesDefinitions($dir, $events);
    if (!isset($series[$id])) fail("Nieznana seria: $id");
    $failed = [];
    foreach ($series[$id]['members'] as $gc) {
        echo "Galeria $gc:\n";
        try {
            collectGallery($year, $gc, $config);
        } catch (Throwable $e) {
            $failed[] = $gc;
            fwrite(STDERR, "$gc: {$e->getMessage()}\n");
        }
    }
    if ($failed) fail('Nie pobrano kompletnych galerii: ' . implode(', ', $failed));
}
