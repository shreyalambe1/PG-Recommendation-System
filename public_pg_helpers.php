<?php

function publicPgColumnExists(mysqli $conn, string $table, string $column): bool
{
    $tableEscaped = $conn->real_escape_string($table);
    $columnEscaped = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `$tableEscaped` LIKE '$columnEscaped'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function publicPgExplodeList(?string $value): array
{
    $value = trim((string) $value);
    if ($value === '') {
        return [];
    }

    $decoded = json_decode($value, true);
    if (is_array($decoded)) {
        return array_values(array_filter(array_map(static function ($item) {
            return trim((string) $item);
        }, $decoded), static function ($item) {
            return $item !== '';
        }));
    }

    return array_values(array_filter(array_map('trim', explode(',', $value)), static function ($item) {
        return $item !== '';
    }));
}

function publicPgUploadUrl(?string $file): string
{
    $file = trim((string) $file);
    if ($file === '') {
        return 'https://via.placeholder.com/1200x800?text=PG+Image';
    }

    $file = str_replace('\\', '/', $file);
    $file = preg_replace('#^/?uploads/#', '', $file);
    $segments = array_map('rawurlencode', array_values(array_filter(explode('/', $file), static function ($segment) {
        return $segment !== '';
    })));

    if (!$segments) {
        return 'https://via.placeholder.com/1200x800?text=PG+Image';
    }

    return 'uploads/' . implode('/', $segments);
}

function publicPgCollectImages(array $pg, array $rooms = []): array
{
    $images = [];

    foreach (['pg_images', 'pg_image', 'image'] as $field) {
        $images = array_merge($images, publicPgExplodeList((string) ($pg[$field] ?? '')));
    }

    foreach ($rooms as $room) {
        foreach (['room_images', 'image'] as $field) {
            $images = array_merge($images, publicPgExplodeList((string) ($room[$field] ?? '')));
        }
    }

    return array_values(array_unique(array_filter(array_map('trim', $images), static function ($item) {
        return $item !== '';
    })));
}

function publicPgFacilities(array ...$sources): array
{
    $items = [];
    foreach ($sources as $source) {
        foreach (['facilities', 'room_facilities'] as $field) {
            if (isset($source[$field])) {
                $items = array_merge($items, publicPgExplodeList((string) $source[$field]));
            }
        }
    }

    return array_values(array_unique(array_filter(array_map(static function ($item) {
        $item = trim((string) $item);
        $normalized = ucwords(strtolower($item));
        $map = [
            'Wifi' => 'WiFi',
            'Ac' => 'AC',
            'Cctv' => 'CCTV'
        ];
        return $map[$normalized] ?? $normalized;
    }, $items), static function ($item) {
        return $item !== '';
    })));
}

function publicPgGenderLabel(array $pg): string
{
    $raw = trim((string) (($pg['gender_allowed'] ?? '') ?: ($pg['pg_type'] ?? '') ?: ($pg['gender'] ?? '')));
    $normalized = strtolower($raw);

    if (in_array($normalized, ['boys', 'male'], true)) {
        return 'Male';
    }
    if (in_array($normalized, ['girls', 'female'], true)) {
        return 'Female';
    }
    if (in_array($normalized, ['both', 'other', 'mixed'], true)) {
        return 'Other';
    }

    return $raw !== '' ? ucfirst($raw) : 'Other';
}

function publicPgRuleList(array $pg): array
{
    $rules = [];

    if (!empty($pg['gate_time'])) {
        $rules[] = 'Gate time: ' . trim((string) $pg['gate_time']);
    }
    if (!empty($pg['visitors_allowed'])) {
        $rules[] = 'Visitors allowed: ' . trim((string) $pg['visitors_allowed']);
    }
    if (!empty($pg['food_available'])) {
        $rules[] = 'Food available: ' . trim((string) $pg['food_available']);
    }

    if (!$rules) {
        $rules = [
            'Carry valid ID proof during move-in.',
            'Maintain quiet hours and shared-space cleanliness.',
            'Booking remains subject to owner approval.'
        ];
    }

    return $rules;
}

function publicPgStarsPlaceholder(): array
{
    return ['rating' => '4.7', 'count' => '128'];
}

function publicPgNormalizeLocationKey(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/i', ' ', $value);
    $tokens = array_values(array_filter(array_map('trim', explode(' ', $value)), static function ($token) {
        return $token !== '' && !in_array($token, ['india', 'maharashtra', 'near', 'phase'], true);
    }));

    return implode(' ', $tokens);
}

function publicPgCoordinatesValid($lat, $lon): bool
{
    return is_numeric($lat) && is_numeric($lon) && abs((float) $lat) > 0 && abs((float) $lon) > 0;
}

function publicPgSeedLocations(): array
{
    return [
        ['label' => 'Hinjewadi Pune', 'lat' => 18.5913, 'lon' => 73.7389],
        ['label' => 'Wakad Pune', 'lat' => 18.5995, 'lon' => 73.7637],
        ['label' => 'Kharadi Pune', 'lat' => 18.5519, 'lon' => 73.9477],
        ['label' => 'Baner Pune', 'lat' => 18.5590, 'lon' => 73.7868],
        ['label' => 'Balewadi Pune', 'lat' => 18.5700, 'lon' => 73.7742],
        ['label' => 'Viman Nagar Pune', 'lat' => 18.5679, 'lon' => 73.9143],
        ['label' => 'Hadapsar Pune', 'lat' => 18.5089, 'lon' => 73.9260],
        ['label' => 'Magarpatta Pune', 'lat' => 18.5157, 'lon' => 73.9282],
        ['label' => 'Kothrud Pune', 'lat' => 18.5074, 'lon' => 73.8077],
        ['label' => 'Shivajinagar Pune', 'lat' => 18.5308, 'lon' => 73.8475],
        ['label' => 'Pimple Saudagar Pune', 'lat' => 18.5998, 'lon' => 73.7910],
        ['label' => 'Yerawada Pune', 'lat' => 18.5525, 'lon' => 73.8787],
    ];
}

function publicPgAddSuggestionEntry(array &$dataset, string $label, $lat = null, $lon = null, string $source = 'db'): void
{
    $label = trim($label);
    if ($label === '') {
        return;
    }

    $key = publicPgNormalizeLocationKey($label);
    if ($key === '') {
        return;
    }

    $hasCoordinates = publicPgCoordinatesValid($lat, $lon);

    if (!isset($dataset[$key])) {
        $dataset[$key] = [
            'key' => $key,
            'label' => $label,
            'lat' => $hasCoordinates ? (float) $lat : null,
            'lon' => $hasCoordinates ? (float) $lon : null,
            'source' => $source
        ];
        return;
    }

    if ($hasCoordinates && !publicPgCoordinatesValid($dataset[$key]['lat'] ?? null, $dataset[$key]['lon'] ?? null)) {
        $dataset[$key]['lat'] = (float) $lat;
        $dataset[$key]['lon'] = (float) $lon;
    }

    if (strlen($label) > strlen($dataset[$key]['label'])) {
        $dataset[$key]['label'] = $label;
    }
}

function publicPgSuggestionDataset(mysqli $conn): array
{
    $dataset = [];

    foreach (publicPgSeedLocations() as $seed) {
        publicPgAddSuggestionEntry($dataset, $seed['label'], $seed['lat'], $seed['lon'], 'seed');
    }

    $selectColumns = ['city', 'area', 'location'];
    if (publicPgColumnExists($conn, 'pg_listings', 'area_name')) {
        $selectColumns[] = 'area_name';
    }
    if (publicPgColumnExists($conn, 'pg_listings', 'landmark')) {
        $selectColumns[] = 'landmark';
    }
    if (publicPgColumnExists($conn, 'pg_listings', 'formatted_address')) {
        $selectColumns[] = 'formatted_address';
    }
    if (publicPgColumnExists($conn, 'pg_listings', 'latitude')) {
        $selectColumns[] = 'latitude';
    }
    if (publicPgColumnExists($conn, 'pg_listings', 'longitude')) {
        $selectColumns[] = 'longitude';
    }

    $sql = "SELECT " . implode(', ', array_unique($selectColumns)) . " FROM pg_listings";
    if (publicPgColumnExists($conn, 'pg_listings', 'status')) {
        $sql .= " WHERE COALESCE(NULLIF(status, ''), 'Active') = 'Active'";
    }

    $result = $conn->query($sql);
    if (!$result instanceof mysqli_result) {
        return array_values($dataset);
    }

    while ($row = $result->fetch_assoc()) {
        $lat = $row['latitude'] ?? null;
        $lon = $row['longitude'] ?? null;

        $labels = [];
        $areaName = trim((string) ($row['area_name'] ?? ''));
        $area = trim((string) ($row['area'] ?? ''));
        $city = trim((string) ($row['city'] ?? ''));
        $location = trim((string) ($row['location'] ?? ''));
        $landmark = trim((string) ($row['landmark'] ?? ''));
        $formattedAddress = trim((string) ($row['formatted_address'] ?? ''));

        if ($areaName !== '') {
            $labels[] = $areaName;
            $labels[] = trim(implode(' ', array_filter([$areaName, $city])));
        }
        if ($area !== '') {
            $labels[] = $area;
            $labels[] = trim(implode(' ', array_filter([$area, $city])));
        }
        if ($location !== '') {
            $labels[] = $location;
        }
        if ($formattedAddress !== '') {
            $labels[] = $formattedAddress;
        }
        if ($landmark !== '') {
            $labels[] = trim(implode(' ', array_filter([$landmark, $area, $city])));
        }

        foreach (array_unique(array_filter($labels)) as $label) {
            publicPgAddSuggestionEntry($dataset, $label, $lat, $lon, 'db');
        }
    }

    $entries = array_values($dataset);
    usort($entries, static function (array $a, array $b): int {
        return strcasecmp($a['label'], $b['label']);
    });

    return $entries;
}

function publicPgSuggestionLabels(array $dataset): array
{
    return array_values(array_map(static function (array $entry): string {
        return (string) ($entry['label'] ?? '');
    }, $dataset));
}

function publicPgResolveWorkLocation(array $dataset, string $input): ?array
{
    $input = trim($input);
    if ($input === '') {
        return null;
    }

    $inputKey = publicPgNormalizeLocationKey($input);
    if ($inputKey === '') {
        return null;
    }

    $inputTokens = array_values(array_filter(explode(' ', $inputKey)));
    $bestMatch = null;
    $bestScore = 0;

    foreach ($dataset as $entry) {
        $label = trim((string) ($entry['label'] ?? ''));
        $entryKey = publicPgNormalizeLocationKey((string) ($entry['key'] ?? $label));

        if ($entryKey === '' || !publicPgCoordinatesValid($entry['lat'] ?? null, $entry['lon'] ?? null)) {
            continue;
        }

        $score = 0;
        if ($entryKey === $inputKey) {
            $score = 1000;
        } elseif (str_contains($entryKey, $inputKey) || str_contains($inputKey, $entryKey)) {
            $score = 700 + min(strlen($entryKey), strlen($inputKey));
        } else {
            $entryTokens = array_values(array_filter(explode(' ', $entryKey)));
            foreach ($inputTokens as $token) {
                if (in_array($token, $entryTokens, true)) {
                    $score += 120;
                } elseif (str_contains($entryKey, $token)) {
                    $score += 60;
                }
            }
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestMatch = [
                'label' => $label,
                'lat' => (float) $entry['lat'],
                'lon' => (float) $entry['lon']
            ];
        }
    }

    return $bestScore > 0 ? $bestMatch : null;
}

function publicPgDistanceKm($lat1, $lon1, $lat2, $lon2): ?float
{
    if (!publicPgCoordinatesValid($lat1, $lon1) || !publicPgCoordinatesValid($lat2, $lon2)) {
        return null;
    }

    $earthRadius = 6371;
    $latDelta = deg2rad((float) $lat2 - (float) $lat1);
    $lonDelta = deg2rad((float) $lon2 - (float) $lon1);

    $a = sin($latDelta / 2) * sin($latDelta / 2) +
        cos(deg2rad((float) $lat1)) * cos(deg2rad((float) $lat2)) *
        sin($lonDelta / 2) * sin($lonDelta / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return round($earthRadius * $c, 2);
}

function publicPgDistanceLine(?float $distanceKm, string $label = 'your workplace'): string
{
    if ($distanceKm === null) {
        return 'Distance estimate available after work location match';
    }

    return number_format($distanceKm, 1) . ' KM from ' . $label;
}

function publicPgTravelEstimate(?float $distanceKm): string
{
    if ($distanceKm === null) {
        return 'Travel estimate becomes available after matching your work location.';
    }

    $walkMinutes = (int) max(4, round($distanceKm * 12));
    $driveMinutes = (int) max(3, round($distanceKm * 4));

    if ($distanceKm <= 2) {
        return $walkMinutes . ' min walk or ' . $driveMinutes . ' min ride';
    }

    return $driveMinutes . ' min ride from your workplace';
}

function publicPgLocationSummary(array $pg): string
{
    $formattedAddress = trim((string) ($pg['formatted_address'] ?? ''));
    if ($formattedAddress !== '') {
        return $formattedAddress;
    }

    $parts = array_filter([
        trim((string) ($pg['area_name'] ?? '')),
        trim((string) ($pg['area'] ?? '')),
        trim((string) ($pg['city'] ?? '')),
        trim((string) ($pg['location'] ?? ''))
    ]);

    $parts = array_values(array_unique(array_filter($parts, static function ($part) {
        return $part !== '';
    })));

    return $parts ? implode(', ', $parts) : 'Location not added';
}

function publicPgNearbyLandmarks(array $pg): array
{
    $landmarks = array_filter([
        trim((string) ($pg['landmark'] ?? '')),
        trim((string) ($pg['area_name'] ?? '')),
        trim((string) ($pg['area'] ?? '')),
        trim((string) ($pg['city'] ?? ''))
    ]);

    return array_values(array_unique(array_filter($landmarks, static function ($item) {
        return $item !== '';
    })));
}
