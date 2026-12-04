<?php

function ambilDataWilayah($url)
{
    $response = null;

    if (function_exists('curl_init')) {
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Jalo-Web/1.0'],
        ]);
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($response === false || $httpCode !== 200) {
            return null;
        }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 10,
                'header' => "Accept: application/json\r\nUser-Agent: Jalo-Web/1.0\r\n",
            ],
        ]);
        $response = @file_get_contents($url, false, $context);
    }

    if ($response === null) {
        return null;
    }

    $json = json_decode($response, true);
    return isset($json['data']) && is_array($json['data']) ? $json['data'] : null;
}

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'] ?? '';
    $data = null;

    if ($action === 'provinces') {
        $data = ambilDataWilayah('https://wilayah.id/api/provinces.json');
    } elseif ($action === 'regencies') {
        $provinceCode = $_GET['province_code'] ?? '';
        if (preg_match('/^\d{2}$/', $provinceCode)) {
            $data = ambilDataWilayah('https://wilayah.id/api/regencies/' . $provinceCode . '.json');
        }
    }

    if ($data === null) {
        http_response_code(502);
        echo json_encode(['error' => 'API wilayah tidak dapat dihubungi']);
        exit;
    }

    echo json_encode(['data' => $data]);
}
