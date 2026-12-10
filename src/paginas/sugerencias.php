<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

/**
 * Sugerencias de animales mientras se escribe en un campo de identificación.
 *
 * GET /sugerencias/animales?q=A-01[&sexo=HEMBRA]
 *
 * Busca entre los animales activos del predio actual por DIIO, número interno o
 * EID, y devuelve como máximo 8, primero los que empiezan con lo escrito. Lo
 * consulta app.js; la respuesta es JSON y no se guarda en caché.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!puede('ver_hacienda')) {
    http_response_code(403);
    echo json_encode(['animales' => []]);
    exit;
}

const MAXIMO_SUGERENCIAS = 8;

$texto = is_string($_GET['q'] ?? null) ? mb_strtoupper(trim($_GET['q'])) : '';
$texto = mb_substr(preg_replace('/\s+/u', '', $texto) ?? '', 0, 40);
if ($texto === '') {
    echo json_encode(['animales' => []]);
    exit;
}

// Lo escrito va como texto literal: % y _ no actúan como comodines.
$patron = '%' . strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
$parametros = [organizacion_actual(), $patron, $patron, $patron];
$filtro = '';
if (($predio = predio_actual()) !== null) {
    $filtro .= ' AND a.establecimiento_id = ?';
    $parametros[] = $predio;
}
if (($_GET['sexo'] ?? '') === 'HEMBRA') {
    $filtro .= " AND a.sexo = 'HEMBRA'";
}

$filas = filas(
    "SELECT a.id, a.caravana_visual, a.numero_interno, a.eid, a.sexo, a.categoria, c.nombre AS corral
       FROM animales a
       LEFT JOIN corrales c ON c.id = a.corral_actual_id
      WHERE a.organizacion_id = ? AND a.estado = 'ACTIVO'
        AND (UPPER(a.caravana_visual) LIKE ? ESCAPE '!'
             OR UPPER(a.numero_interno) LIKE ? ESCAPE '!'
             OR REPLACE(a.eid, ' ', '') LIKE ? ESCAPE '!')" . $filtro . '
      ORDER BY a.caravana_visual, a.numero_interno
      LIMIT 40',
    $parametros,
);

$animales = array_map(static function (array $a) use ($texto): array {
    $identificaciones = array_values(array_filter([
        $a['caravana_visual'], $a['numero_interno'], $a['eid'] !== null ? str_replace(' ', '', (string) $a['eid']) : null,
    ], static fn ($v): bool => $v !== null && $v !== ''));
    // Lo que se escribe en el campo: la identificación que coincidió, prefiriendo el DIIO.
    $coincide = null;
    foreach ($identificaciones as $valor) {
        if (str_contains(mb_strtoupper((string) $valor), $texto)) {
            $coincide = (string) $valor;
            break;
        }
    }
    return [
        'valor'     => $coincide ?? (string) ($identificaciones[0] ?? $a['id']),
        'diio'      => $a['caravana_visual'],
        'interno'   => $a['numero_interno'],
        'categoria' => legible($a['categoria']),
        'sexo'      => legible($a['sexo']),
        'corral'    => $a['corral'],
        'empieza'   => $coincide !== null && str_starts_with(mb_strtoupper($coincide), $texto),
    ];
}, $filas);

// Primero los que empiezan con lo escrito; después, los que lo contienen.
usort($animales, static fn (array $x, array $y): int => [$y['empieza'], $x['valor']] <=> [$x['empieza'], $y['valor']]);

echo json_encode(
    ['animales' => array_map(
        static fn (array $a): array => array_diff_key($a, ['empieza' => true]),
        array_slice($animales, 0, MAXIMO_SUGERENCIAS),
    )],
    JSON_UNESCAPED_UNICODE,
);
exit;
