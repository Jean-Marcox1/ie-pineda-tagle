<?php
/**
 * ============================================================
 *  BACKEND PHP — Consulta SIS (Seguro Integral de Salud)
 *  I.E. Victor Armando Pineda Tagle
 * ============================================================
 *  USO:   GET consulta_sis.php?dni=12345678
 *  Devuelve JSON con estado real del asegurado SIS
 * ============================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Cache-Control: no-cache');

// ── Validar DNI ──────────────────────────────────────────
$dni = isset($_GET['dni']) ? trim($_GET['dni']) : '';

if (!$dni || !ctype_digit($dni) || strlen($dni) < 7 || strlen($dni) > 8) {
    echo json_encode([
        'ok'    => false,
        'error' => 'DNI invalido. Debe tener 7 u 8 digitos numericos.',
    ]);
    exit;
}

$resultado = consultarSIS($dni);
echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;


// ═══════════════════════════════════════════════════════════
//  PASO 1: Obtener sesión + token del portal SIS
// ═══════════════════════════════════════════════════════════
function obtenerSesionSIS(): array {
    $cookieFile = sys_get_temp_dir() . '/sis_session.txt';
    $urlBase    = 'https://app.sis.gob.pe/consultaAfiliado/verificarAsegurado.action';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $urlBase,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_HTTPHEADER     => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: es-PE,es;q=0.9',
        ],
    ]);
    $html    = curl_exec($ch);
    $errCurl = curl_error($ch);
    curl_close($ch);

    if ($errCurl) return ['ok' => false, 'error' => 'No se pudo conectar al portal SIS: ' . $errCurl];
    if (!$html)   return ['ok' => false, 'error' => 'Portal SIS no respondio al cargar sesion.'];

    // Extraer token CSRF si existe en el formulario
    $token = '';
    if (preg_match('/name=["\']_token["\'][^>]*value=["\'](.*?)["\']/i', $html, $m)) {
        $token = $m[1];
    } elseif (preg_match('/name=["\'](struts\.token|token)["\'][^>]*value=["\'](.*?)["\']/i', $html, $m)) {
        $token = $m[2];
    }

    return ['ok' => true, 'cookieFile' => $cookieFile, 'token' => $token];
}


// ═══════════════════════════════════════════════════════════
//  PASO 2: Enviar consulta con el DNI
// ═══════════════════════════════════════════════════════════
function consultarSIS(string $dni): array {

    // Obtener sesion primero
    $sesion = obtenerSesionSIS();
    if (!$sesion['ok']) return $sesion;

    $cookieFile = $sesion['cookieFile'];
    $token      = $sesion['token'];

    // Armar POST
    $postFields = ['numDocumento' => $dni, 'tipoDocumento' => '01'];
    if ($token) $postFields['_token'] = $token;
    $postData = http_build_query($postFields);

    $urlConsulta = 'https://app.sis.gob.pe/consultaAfiliado/verificarAsegurado.action';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $urlConsulta,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postData,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_ENCODING       => 'gzip, deflate',
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: es-PE,es;q=0.9',
            'Referer: https://app.sis.gob.pe/consultaAfiliado/verificarAsegurado.action',
            'Origin: https://app.sis.gob.pe',
        ],
    ]);

    $html     = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errCurl  = curl_error($ch);
    curl_close($ch);

    if ($errCurl) return ['ok' => false, 'error' => 'Error cURL: ' . $errCurl];
    if ($httpCode !== 200) return ['ok' => false, 'error' => 'Portal SIS HTTP ' . $httpCode];
    if (!$html) return ['ok' => false, 'error' => 'Respuesta vacia del portal SIS.'];

    return parsearRespuestaSIS($html, $dni);
}


// ═══════════════════════════════════════════════════════════
//  PASO 3: Parsear HTML y extraer datos
// ═══════════════════════════════════════════════════════════
function parsearRespuestaSIS(string $html, string $dni): array {

    $texto = strtolower(strip_tags($html));

    // ── Detectar NO asegurado ─────────────────────────────
    $frasesSinSeguro = [
        'no se encontr', 'no esta afiliado', 'no afiliado',
        'no tiene cobertura', 'sin cobertura', 'no registra',
        'no cuenta con', 'no figura', 'no presenta',
    ];
    foreach ($frasesSinSeguro as $f) {
        if (strpos($texto, $f) !== false) {
            return [
                'ok'        => true,
                'asegurado' => false,
                'dni'       => $dni,
                'seguro'    => 'SIS',
                'mensaje'   => 'El DNI ' . $dni . ' no figura como asegurado activo en el SIS.',
            ];
        }
    }

    // ── Parsear con DOMDocument ───────────────────────────
    libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    $xpath = new DOMXPath($doc);

    $datos = [
        'ok'        => true,
        'asegurado' => false,
        'dni'       => $dni,
        'seguro'    => 'SIS',
        'fuente'    => 'portal_sis',
    ];

    // Recorrer TODAS las filas de tablas buscando label→valor
    $filas = $xpath->query('//tr');
    foreach ($filas as $fila) {
        $celdas = $xpath->query('.//td|.//th', $fila);
        if ($celdas->length >= 2) {
            $label = normalizar($celdas->item(0)->textContent);
            $valor = trim($celdas->item(1)->textContent);
            $valor = preg_replace('/\s+/', ' ', $valor);

            if (contiene($label, ['nombre','apellido','asegurado','beneficiario'])) {
                $datos['nombre']    = strtoupper($valor);
                $datos['asegurado'] = true;
            }
            if (contiene($label, ['estado','condicion','situacion'])) {
                $datos['estado'] = strtoupper($valor);
            }
            if (contiene($label, ['tipo regimen','regimen','modalidad','tipo seguro'])) {
                $datos['tipoRegimen'] = strtoupper($valor);
            }
            if (contiene($label, ['establecimiento','ipress','centro salud'])) {
                $datos['establecimiento'] = strtoupper($valor);
            }
            if (contiene($label, ['inicio','vigencia desde','fecha inicio'])) {
                $datos['inicioCobertura'] = $valor;
            }
            if (contiene($label, ['fin','vence','hasta','fecha fin'])) {
                $datos['finCobertura'] = $valor;
            }
            if (contiene($label, ['ubigeo','distrito','departamento','region'])) {
                $datos['ubigeo'] = strtoupper($valor);
            }
            if (contiene($label, ['fecha nacimiento','nacimiento'])) {
                $datos['fechaNacimiento'] = $valor;
            }
        }
    }

    // ── También buscar en elementos con class/id conocidos ─
    // El portal SIS a veces usa spans o divs con IDs específicos
    $mapeoIds = [
        'nombreAsegurado'    => 'nombre',
        'estadoAfiliacion'   => 'estado',
        'tipoRegimen'        => 'tipoRegimen',
        'ipress'             => 'establecimiento',
        'vigenciaDesde'      => 'inicioCobertura',
        'vigenciaHasta'      => 'finCobertura',
    ];
    foreach ($mapeoIds as $idHtml => $campo) {
        $el = $doc->getElementById($idHtml);
        if ($el) {
            $v = trim(preg_replace('/\s+/', ' ', $el->textContent));
            if ($v) {
                $datos[$campo]      = strtoupper($v);
                $datos['asegurado'] = true;
            }
        }
    }

    // ── Si encontramos nombre → confirmado asegurado ───────
    if (!empty($datos['nombre'])) {
        $datos['asegurado'] = true;
        if (empty($datos['estado'])) $datos['estado'] = 'ACTIVO';
        return $datos;
    }

    // ── Fallback: detectar palabra ACTIVO/VIGENTE en HTML ──
    if (strpos($texto, 'activo') !== false || strpos($texto, 'vigente') !== false) {
        return [
            'ok'        => true,
            'asegurado' => true,
            'dni'       => $dni,
            'seguro'    => 'SIS',
            'estado'    => 'ACTIVO',
            'nota'      => 'Asegurado detectado. Para datos completos revise directamente el portal SIS.',
            'portal'    => 'https://app.sis.gob.pe',
        ];
    }

    // ── No se pudo determinar — devolver para depurar ──────
    return [
        'ok'           => false,
        'error'        => 'No se pudo leer la respuesta del portal SIS. El portal pudo haber cambiado su estructura o activado CAPTCHA.',
        'sugerencia'   => 'Verificar manualmente en https://app.sis.gob.pe',
        'portal'       => 'https://app.sis.gob.pe',
        // Descomentar solo en desarrollo para depurar:
        // 'html_preview' => substr(strip_tags($html), 0, 800),
    ];
}


// ── Helpers ──────────────────────────────────────────────
function normalizar(string $t): string {
    $t = mb_strtolower(trim($t), 'UTF-8');
    $t = preg_replace('/\s+/', ' ', $t);
    $t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return $t;
}

function contiene(string $texto, array $palabras): bool {
    foreach ($palabras as $p) {
        if (strpos($texto, $p) !== false) return true;
    }
    return false;
}
