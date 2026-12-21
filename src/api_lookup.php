<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Nicht eingeloggt']);
    exit;
}

$q = trim($_GET['q'] ?? '');
$type = $_GET['type'] ?? 'title'; // 'title' oder 'ean'

if ($q === '') {
    echo json_encode(['error' => 'Suchbegriff fehlt']);
    exit;
}

function http_get(string $url, array $headers = []): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'BoardgameVault/1.0 (Self-Hosted)',
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($res !== false && $code >= 200 && $code < 300) ? $res : null;
}

$result = [
    'title' => null,
    'description' => null,
    'ean' => ($type === 'ean' ? $q : null),
    'min_players' => null,
    'max_players' => null,
    'playtime' => null,
    'cover_url' => null,
    'source' => null,
];

// 1. Bei EAN zuerst BGDB API versuchen
if ($type === 'ean') {
    $headers = [];
    if (BGDB_API_KEY !== '') {
        $headers[] = 'Authorization: Bearer ' . BGDB_API_KEY;
    }
    $bgdbJson = http_get('https://api.boardgamedb.io/v1/games?ean=' . urlencode($q), $headers);
    if ($bgdbJson) {
        $data = json_decode($bgdbJson, true);
        $game = $data['data'][0] ?? $data[0] ?? null;
        if ($game) {
            $result['title'] = $game['name'] ?? $game['title'] ?? null;
            $result['description'] = $game['description'] ?? null;
            $result['min_players'] = $game['min_players'] ?? null;
            $result['max_players'] = $game['max_players'] ?? null;
            $result['playtime'] = $game['playtime'] ?? $game['playing_time'] ?? null;
            $result['cover_url'] = $game['image_url'] ?? $game['cover'] ?? null;
            $result['source'] = 'BGDB';
        }
    }
}

// 2. Fallback / Standard: BoardGameGeek XML API2 (Suche nach Titel)
$searchTerm = $result['title'] ?: $q;
if (!$result['source'] || !$result['description']) {
    $searchXml = http_get('https://boardgamegeek.com/xmlapi2/search?type=boardgame&query=' . urlencode($searchTerm));
    if ($searchXml) {
        $xml = @simplexml_load_string($searchXml);
        if ($xml && isset($xml->item[0]['id'])) {
            $bggId = (string)$xml->item[0]['id'];
            $detailXml = http_get('https://boardgamegeek.com/xmlapi2/thing?id=' . urlencode($bggId));
            if ($detailXml) {
                $dXml = @simplexml_load_string($detailXml);
                if ($dXml && isset($dXml->item[0])) {
                    $item = $dXml->item[0];
                    $primaryName = '';
                    foreach ($item->name as $n) {
                        if ((string)$n['type'] === 'primary') {
                            $primaryName = (string)$n['value'];
                            break;
                        }
                    }
                    $desc = html_entity_decode((string)$item->description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $desc = trim(preg_replace('/\s+/', ' ', strip_tags($desc)));
                    if (mb_strlen($desc) > 500) {
                        $desc = mb_substr($desc, 0, 500) . '...';
                    }

                    $result['title'] = $result['title'] ?: $primaryName;
                    $result['description'] = $result['description'] ?: $desc;
                    $result['min_players'] = $result['min_players'] ?: ((int)$item->minplayers['value'] ?: null);
                    $result['max_players'] = $result['max_players'] ?: ((int)$item->maxplayers['value'] ?: null);
                    $result['playtime'] = $result['playtime'] ?: ((int)$item->playingtime['value'] ?: null);
                    $result['cover_url'] = $result['cover_url'] ?: ((string)$item->image ?: null);
                    $result['source'] = $result['source'] ? $result['source'] . ' + BGG' : 'BGG';
                }
            }
        }
    }
}

if (!$result['title']) {
    echo json_encode(['error' => 'Nichts gefunden. Probiere einen anderen Suchbegriff oder trage es manuell ein.']);
    exit;
}

echo json_encode($result);