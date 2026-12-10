<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

/**
 * Sugerencias mientras se escribe (las consulta app.js; respuesta JSON, sin caché).
 *
 * GET /sugerencias/animales?q=A-01[&sexo=HEMBRA|MACHO][&todos=1&excluir=ID]
 *     Animales por DIIO, número interno o EID. Por defecto, los activos del
 *     predio actual. Con todos=1 busca en toda la organización y en cualquier
 *     estado: sirve para avisar, al dar de alta, que un número ya existe.
 *
 * GET /sugerencias/valores?campo=raza&q=An
 *     Textos ya cargados para un campo que se repite (raza, comprador,
 *     transportista…), los más usados primero. Algunos traen los datos que
 *     suelen ir juntos (el RUT y la patente de un transportista) en «completa».
 *
 * Cada campo exige el permiso de la pantalla donde se usa: los datos de
 * terceros de una salida solo los ve quien puede registrar salidas.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const MAXIMO_SUGERENCIAS = 8;

/**
 * Campo => [permiso, fuentes [tabla, columna, condición extra], campos que completa].
 */
const FUENTES_VALORES = [
    'raza'              => ['ver_hacienda', [['animales', 'raza', '']], []],
    'causa'             => ['ver_hacienda', [['mortalidades', 'causa_presunta', '']], []],
    'motivo'            => ['ver_corrales', [['movimientos_hacienda', 'motivo', " AND tipo = 'TRASLADO_INTERNO'"]], []],
    'diagnostico'       => ['ver_sanidad', [['tratamientos', 'diagnostico', '']], []],
    'comprador'         => ['registrar_venta', [['salidas', 'comprador', ''], ['ventas_hacienda', 'comprador', '']], []],
    'transportista'     => ['registrar_venta', [['salidas', 'transportista', '']], ['transportista_rut', 'patente']],
    'transportista_rut' => ['registrar_venta', [['salidas', 'transportista_rut', '']], ['transportista', 'patente']],
    'patente'           => ['registrar_venta', [['salidas', 'patente', '']], ['transportista', 'transportista_rut']],
    'destino_rup'       => ['registrar_venta', [['salidas', 'destino_rup', '']], ['destino_nombre', 'destino_comuna']],
    'destino_nombre'    => ['registrar_venta', [['salidas', 'destino_nombre', '']], ['destino_rup', 'destino_comuna']],
    'destino_comuna'    => ['registrar_venta', [['salidas', 'destino_comuna', '']], []],
    'principio_activo'  => ['ver_insumos', [['insumos', 'principio_activo', '']], []],
    'comuna'            => ['gestionar_predios', [['establecimientos', 'comuna', '']], ['region']],
    'region'            => ['gestionar_predios', [['establecimientos', 'region', '']], []],
];

function responder_sugerencias(array $cuerpo, int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Lo escrito, como patrón LIKE literal: % y _ no actúan como comodines. */
function patron_like(string $texto): string
{
    return '%' . strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

$org = organizacion_actual();
$crudo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

/* ---------- Valores que se repiten ---------- */
if (ruta_actual() === '/sugerencias/valores') {
    $campo = is_string($_GET['campo'] ?? null) ? $_GET['campo'] : '';
    if (!isset(FUENTES_VALORES[$campo]) || !puede(FUENTES_VALORES[$campo][0])) {
        responder_sugerencias(['valores' => []], isset(FUENTES_VALORES[$campo]) ? 403 : 404);
    }
    $texto = mb_strtoupper(mb_substr($crudo, 0, 60));
    if ($texto === '') {
        responder_sugerencias(['valores' => []]);
    }

    [, $fuentes, $completa] = FUENTES_VALORES[$campo];
    $conteo = [];
    foreach ($fuentes as [$tabla, $columna, $condicion]) {
        // $tabla, $columna y $condicion vienen de la lista fija de arriba, nunca del pedido.
        foreach (filas(
            "SELECT $columna AS valor, COUNT(*) AS veces FROM $tabla
              WHERE organizacion_id = ? AND $columna IS NOT NULL AND $columna <> ''
                AND UPPER($columna) LIKE ? ESCAPE '!'$condicion
              GROUP BY $columna",
            [$org, patron_like($texto)],
        ) as $fila) {
            $valor = trim((string) $fila['valor']);
            $conteo[$valor] = ($conteo[$valor] ?? 0) + (int) $fila['veces'];
        }
    }

    // Primero los que empiezan con lo escrito, después los más usados.
    uksort($conteo, static function (string $a, string $b) use ($conteo, $texto): int {
        $ea = str_starts_with(mb_strtoupper($a), $texto);
        $eb = str_starts_with(mb_strtoupper($b), $texto);
        return [$eb, $conteo[$b], $a] <=> [$ea, $conteo[$a], $b];
    });

    $valores = [];
    foreach (array_slice(array_keys($conteo), 0, MAXIMO_SUGERENCIAS) as $valor) {
        $item = ['valor' => $valor, 'veces' => $conteo[$valor]];
        if ($completa !== []) {
            // Lo que acompañó a ese valor la última vez (el RUT y la patente de un transportista).
            [$tabla, $columna] = $fuentes[0];
            $ultima = fila(
                'SELECT ' . implode(', ', $completa) . " FROM $tabla WHERE organizacion_id = ? AND $columna = ? ORDER BY id DESC LIMIT 1",
                [$org, $valor],
            );
            $item['completa'] = array_filter($ultima ?? [], static fn ($v): bool => $v !== null && $v !== '');
        }
        $valores[] = $item;
    }
    responder_sugerencias(['valores' => $valores]);
}

/* ---------- Animales ---------- */
if (!puede('ver_hacienda')) {
    responder_sugerencias(['animales' => []], 403);
}

$texto = mb_substr(preg_replace('/\s+/u', '', mb_strtoupper($crudo)) ?? '', 0, 40);
if ($texto === '') {
    responder_sugerencias(['animales' => []]);
}

$todos = ($_GET['todos'] ?? '') === '1';
$parametros = [$org, patron_like($texto), patron_like($texto), patron_like($texto)];
$filtro = '';
if (!$todos) {
    $filtro .= " AND a.estado = 'ACTIVO'";
    if (($predio = predio_actual()) !== null) {
        $filtro .= ' AND a.establecimiento_id = ?';
        $parametros[] = $predio;
    }
}
$sexo = (string) ($_GET['sexo'] ?? '');
if ($sexo === 'HEMBRA' || $sexo === 'MACHO') {
    $filtro .= ' AND a.sexo = ?';
    $parametros[] = $sexo;
}
if (ctype_digit((string) ($_GET['excluir'] ?? ''))) {
    $filtro .= ' AND a.id <> ?';
    $parametros[] = (int) $_GET['excluir'];
}

$filas = filas(
    "SELECT a.id, a.caravana_visual, a.numero_interno, a.eid, a.sexo, a.categoria, a.estado,
            c.nombre AS corral, e.nombre AS predio
       FROM animales a
       LEFT JOIN corrales c ON c.id = a.corral_actual_id
       LEFT JOIN establecimientos e ON e.id = a.establecimiento_id
      WHERE a.organizacion_id = ?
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
        'id'        => (int) $a['id'],
        'valor'     => $coincide ?? (string) ($identificaciones[0] ?? $a['id']),
        'diio'      => $a['caravana_visual'],
        'interno'   => $a['numero_interno'],
        'categoria' => legible($a['categoria']),
        'sexo'      => legible($a['sexo']),
        'corral'    => $a['corral'],
        'predio'    => $a['predio'],
        'estado'    => $a['estado'] === 'ACTIVO' ? null : legible($a['estado']),
        'exacto'    => $coincide !== null && mb_strtoupper($coincide) === $texto,
        'empieza'   => $coincide !== null && str_starts_with(mb_strtoupper($coincide), $texto),
    ];
}, $filas);

// Primero el número exacto, después los que empiezan con lo escrito.
usort($animales, static fn (array $x, array $y): int => [$y['exacto'], $y['empieza'], $x['valor']] <=> [$x['exacto'], $x['empieza'], $y['valor']]);

responder_sugerencias(['animales' => array_map(
    static fn (array $a): array => array_diff_key($a, ['empieza' => true]),
    array_slice($animales, 0, MAXIMO_SUGERENCIAS),
)]);
