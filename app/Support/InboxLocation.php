<?php
declare(strict_types=1);

final class InboxLocation
{
    public static function fixed(mixed $value): ?array
    {
        if (!is_array($value)) return null;
        $latitude = self::coordinate($value['latitude'] ?? null, 90);
        $longitude = self::coordinate($value['longitude'] ?? null, 180);
        if ($latitude === null || $longitude === null) return null;

        $point = ['latitude' => $latitude, 'longitude' => $longitude];
        foreach (['name', 'address'] as $field) {
            if (is_string($value[$field] ?? null) && trim($value[$field]) !== '') {
                $point[$field] = mb_substr(trim($value[$field]), 0, 300);
            }
        }
        return $point;
    }

    private static function coordinate(mixed $value, int $limit): ?float
    {
        if (!is_numeric($value)) return null;
        $number = (float)$value;
        return is_finite($number) && abs($number) <= $limit ? $number : null;
    }

    public static function card(string $type, ?array $point, bool $english): string
    {
        $title = match ($type) {
            'live_location' => $english ? 'Live location' : 'Ubicación en tiempo real',
            default => $english ? 'Shared location' : 'Ubicación compartida'
        };
        $description = match ($type) {
            'live_location' => $english ? 'Live tracking is unavailable for this message.' : 'El seguimiento en tiempo real no está disponible para este mensaje.',
            'location_unsupported' => $english ? 'The provider marked this location as unsupported.' : 'El proveedor marcó esta ubicación como no compatible.',
            default => $english ? 'Coordinates unavailable.' : 'Coordenadas no disponibles.'
        };
        $linkLabel = $english ? 'Open in Google Maps' : 'Abrir en Google Maps';
        $mapLabel = $english ? 'Illustrative map' : 'Mapa ilustrativo';
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $detail = '';
        $map = '';
        $link = '';
        if ($point !== null) {
            $map = '<div class="inbox-location-map"><i class="fa-solid fa-location-dot" aria-hidden="true"></i><small>'.$mapLabel.'</small></div>';
            $detail = implode(' · ', array_unique(array_filter([$point['name'] ?? '', $point['address'] ?? ''], 'strlen')));
            $query = http_build_query(['api' => 1, 'query' => $point['latitude'].','.$point['longitude']], '', '&', PHP_QUERY_RFC3986);
            $link = '<a class="inbox-location-link" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?'.$escape($query).'"><i class="fa-solid fa-map" aria-hidden="true"></i> '.$linkLabel.'</a>';
        } else {
            $detail = $description;
        }
        return '<div class="inbox-location-card">'.$map
            .'<strong><i class="fa-solid fa-location-dot" aria-hidden="true"></i> '.$title.'</strong>'
            .($detail !== '' ? '<small>'.$escape($detail).'</small>' : '').$link.'</div>';
    }
}
