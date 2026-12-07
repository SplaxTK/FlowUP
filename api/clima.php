
<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// --- Coordenadas ---
$lat = isset($_GET['lat']) && is_numeric($_GET['lat'])
    ? floatval($_GET['lat'])
    : -26.3045;

$lon = isset($_GET['lon']) && is_numeric($_GET['lon'])
    ? floatval($_GET['lon'])
    : -48.8487;

// Validação das coordenadas
if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
    http_response_code(400);
    echo json_encode(['erro' => true, 'motivo' => 'Coordenadas inválidas']);
    exit;
}

// --- Cache local ---
$cacheKey = round($lat, 2) . '_' . round($lon, 2);
$cacheFile = sys_get_temp_dir() . "/clima_gps_{$cacheKey}_v4.json";

$cacheTime = 900; // 15 minutos
$cacheMaxAge = 86400; // 24 horas

$resposta = null;
$dados = null;
$veioCache = false;

// Verifica cache recente
if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTime) {
    $resposta = @file_get_contents($cacheFile);

    if ($resposta) {
        $dados = json_decode($resposta, true);

        if (isset($dados['current'])) {
            $veioCache = true;
        } else {
            $resposta = null;
            $dados = null;
        }
    }
}

// --- Busca na Open-Meteo ---
if (!$dados) {

    $url = "https://api.open-meteo.com/v1/forecast?"
        . "latitude={$lat}&longitude={$lon}"
        . "&current=temperature_2m,apparent_temperature,relative_humidity_2m,weather_code,is_day,wind_speed_10m"
        . "&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max"
        . "&hourly=temperature_2m,weather_code,precipitation_probability,wind_speed_10m"
        . "&timezone=auto"
        . "&forecast_days=7";

    $contexto = stream_context_create([
        'http' => [
            'timeout' => 8,
            'user_agent' => 'WidgetClimaPHP/2.0',
            'ignore_errors' => true
        ]
    ]);

    $resposta = @file_get_contents($url, false, $contexto);

    if ($resposta !== false) {
        $dados = json_decode($resposta, true);
    }

    // Verifica se a resposta é válida
    if (isset($dados['current'])) {

        // Salva cache atualizado
        @file_put_contents($cacheFile, $resposta, LOCK_EX);

        // Permite cache na CDN da Vercel por 15 minutos
        header('Cache-Control: public, s-maxage=900, stale-while-revalidate=3600');

    } else {

        // --- Recuperação de cache expirado ---
        $dados = null;

        if (
            file_exists($cacheFile) &&
            (time() - filemtime($cacheFile)) <= $cacheMaxAge
        ) {
            $cacheAntigo = @file_get_contents($cacheFile);

            if ($cacheAntigo) {
                $dadosAntigos = json_decode($cacheAntigo, true);

                if (isset($dadosAntigos['current'])) {
                    $dados = $dadosAntigos;
                    $veioCache = true;
                }
            }
        }
    }
}

// --- Resposta final ---
if (!$dados || !isset($dados['current'])) {
    http_response_code(503);

    header('Cache-Control: no-store');

    echo json_encode([
        'erro' => true,
        'motivo' => 'Serviço meteorológico temporariamente indisponível'
    ]);

    exit;
}

if (!$veioCache && isset($dados['current'])) {
    header('Cache-Control: public, s-maxage=900, stale-while-revalidate=3600');
}

// Mapeamento de códigos WMO para descrição e ícone
function infoClima($code, $isDay = true) {
    $base = './assets/img/clima/';
    $ceuLimpo = $base . ($isDay ? 'ceuLimpo-sol-icon.png' : 'ceuLimpo-lua-icon.png');
    $predominanteLimpo = $base . 'predominanteLimpo-icon.png';
    $pancada = $base . ($isDay ? 'solChuva-icon.png' : 'luaChuva-icon.png');
    $garoaFraca = $base . 'garoa-fraca-icon.png';
    $garoa = $base . 'garoa-icon.png';
    $garoaForte = $base . 'garoa-forte-icon.png';
    $chuvaFraca = $base . 'chuva-fraca-icon.png';
    $chuva = $base . 'chuva-icon.png';
    $chuvaForte = $base . 'chuva-forte-icon.png';
    $chuvaCongelante = $base . 'chuva-congelante-icon.png';
    $neve = $base . 'neve-icon.png';
    $neveForte = $base . 'neve-forte-icon.png';
    $granizo = $base . 'granizo-icon.png';
    $trovoada = $base . 'trovoada-icon.png';
    $nevoa = $base . 'nevoa-icon.png';
    $parcialmenteNublado = $base . 'parcialmenteNublado-icon.png';
    $nublado = $base . 'nublado-icon.png';

    $mapa = [
        0  => ['Céu limpo', $ceuLimpo],
        1  => ['Predominantemente limpo', $predominanteLimpo],
        2  => ['Parcialmente nublado', $parcialmenteNublado],
        3  => ['Nublado', $nublado],
        45 => ['Neblina', $nevoa],
        48 => ['Nevoeiro', $nevoa],
        51 => ['Garoa leve', $garoaFraca],
        53 => ['Garoa moderada', $garoa],
        55 => ['Garoa forte', $garoaForte],
        56 => ['Garoa congelante leve', $chuvaCongelante],
        57 => ['Garoa congelante forte', $chuvaCongelante],
        61 => ['Chuva leve', $chuvaFraca],
        63 => ['Chuva moderada', $chuva],
        65 => ['Chuva forte', $chuvaForte],
        66 => ['Chuva congelante leve', $chuvaCongelante],
        67 => ['Chuva congelante forte', $chuvaCongelante],
        71 => ['Neve leve', $neve],
        73 => ['Neve moderada', $neve],
        75 => ['Neve forte', $neveForte],
        77 => ['Grãos de neve', $neve],
        80 => ['Pancadas de chuva', $pancada],
        81 => ['Pancadas moderadas', $pancada],
        82 => ['Pancadas fortes', $pancada],
        85 => ['Pancadas de neve leves', $neve],
        86 => ['Pancadas de neve fortes', $neveForte],
        95 => ['Trovoada', $trovoada],
        96 => ['Trovoada com granizo leve', $granizo],
        99 => ['Trovoada com granizo forte', $granizo],
    ];

    return $mapa[$code] ?? ['Tempo variável', $nublado];
}

$atual = $dados['current'];
[$descricao, $icone] = infoClima($atual['weather_code'], $atual['is_day']);

// --- Processa dados diários ---
$diarios = [];
if (isset($dados['daily']['time'])) {
    foreach ($dados['daily']['time'] as $i => $data) {
        [$descDia, $iconeDia] = infoClima($dados['daily']['weather_code'][$i], true);
        $diarios[] = [
            'data'     => $data,
            'desc'     => $descDia,
            'icone'    => $iconeDia,
            'tempMax'  => round($dados['daily']['temperature_2m_max'][$i]),
            'tempMin'  => round($dados['daily']['temperature_2m_min'][$i]),
            'precip'   => $dados['daily']['precipitation_probability_max'][$i] ?? null,
        ];
    }
}

// --- Processa dados horários a partir da hora atual da localização ---
$horarios = [];
if (isset($dados['hourly']['time'])) {
    $indiceInicial = 0;
    if (isset($dados['current']['time'])) {
        $horaAtualApi = substr($dados['current']['time'], 0, 13);
        foreach ($dados['hourly']['time'] as $i => $timestamp) {
            if (substr($timestamp, 0, 13) >= $horaAtualApi) {
                $indiceInicial = $i;
                break;
            }
        }
    }

    for ($i = $indiceInicial; $i < count($dados['hourly']['time']) && count($horarios) < 12; $i++) {
        $horaTimestamp = (int)substr($dados['hourly']['time'][$i], 11, 2);
        [$descHora, $iconeHora] = infoClima($dados['hourly']['weather_code'][$i], true);
        $horarios[] = [
            'hora'   => $horaTimestamp . ':00',
            'temp'   => round($dados['hourly']['temperature_2m'][$i]),
            'icone'  => $iconeHora,
            'precip' => $dados['hourly']['precipitation_probability'][$i] ?? null,
            'vento'  => round($dados['hourly']['wind_speed_10m'][$i] ?? 0),
        ];
    }
}

echo json_encode([
    'temp'     => round($atual['temperature_2m']),
    'sensacao' => round($atual['apparent_temperature']),
    'umidade'  => $atual['relative_humidity_2m'],
    'vento'     => round($atual['wind_speed_10m'] ?? 0),
    'desc'     => $descricao,
    'icone'    => $icone,
    'isDay'    => (bool)$atual['is_day'],
    'daily'    => $diarios,
    'hourly'   => $horarios,
]);