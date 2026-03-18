<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Cache-Control: no-cache');

$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if (!$dni || !ctype_digit($dni) || strlen($dni) < 7 || strlen($dni) > 8) {
    echo json_encode([
        'ok'    => false,
        'error' => 'DNI invalido. Debe tener 7 u 8 digitos numericos.',
    ]);
    exit;
}

echo json_encode([
    'ok'         => true,
    'asegurado'  => null,
    'dni'        => $dni,
    'seguro'     => 'SIS',
    'modo'       => 'redireccion',
    'mensaje'    => 'Consulta disponible directamente en el portal oficial del SIS.',
    'portal_url' => 'https://app.sis.gob.pe/consultaAfiliado/verificarAsegurado.action',
    'nota'       => 'Ingresa el DNI ' . $dni . ' en el portal para verificar.',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;
