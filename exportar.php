<?php
/**
 * exportar.php
 * ============
 * Exporta reportes en formato Excel (.xls) con estilo real —
 * encabezado con color, filas alternadas, badges de estado, bordes —
 * en vez del CSV plano de antes. Truco sin dependencias: Excel abre
 * perfectamente una tabla HTML guardada con extensión .xls y aplica
 * los estilos igual que si fuera un archivo nativo.
 *
 * Solo accesible para administradores.
 *
 * ?tipo=socios (default) | pagos | caja
 * ?filtro=todos|activo|por_vencer|vencido   (solo aplica a "socios")
 * ?desde=YYYY-MM-DD&hasta=YYYY-MM-DD         (solo aplica a "pagos"/"caja")
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';

require_role('admin');

$tipo = $_GET['tipo'] ?? '';

// Sin tipo elegido todavía: mostrar la pantalla de selección
if (!in_array($tipo, ['socios', 'pagos', 'caja'], true)) {
    require_once 'includes/nav.php';
    $config = obtener_configuracion($pdo);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8">
      <title>Exportar — <?= e($config['nombre_gym'] ?? 'GO Fitness Box') ?></title>
      <link rel="stylesheet" href="css/premium.css">
    </head>
    <body>
      <div class="layout">
        <?php navBar('exportar'); ?>
        <main class="main-content">
          <div class="topbar">
            <div class="topbar-left">
              <h1 class="topbar-title">📥 Exportar a Excel</h1>
              <div class="topbar-sub">Reportes con formato — se abren directo en Excel/Sheets</div>
            </div>
          </div>

          <div class="grid-3">
            <div class="card">
              <div class="card-title">👥 Socios</div>
              <p class="text-sm text-muted mb-2">Listado completo con estado, vencimiento y días restantes.</p>
              <form method="GET" action="exportar.php">
                <input type="hidden" name="tipo" value="socios">
                <div class="form-group">
                  <label class="form-label">Filtro</label>
                  <select class="form-input" name="filtro">
                    <option value="todos">Todos</option>
                    <option value="activo">Activos</option>
                    <option value="por_vencer">Por vencer</option>
                    <option value="vencido">Vencidos</option>
                  </select>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">📥 Descargar Excel</button>
              </form>
            </div>

            <div class="card">
              <div class="card-title">💰 Pagos</div>
              <p class="text-sm text-muted mb-2">Historial de altas y renovaciones, con monto y método.</p>
              <form method="GET" action="exportar.php">
                <input type="hidden" name="tipo" value="pagos">
                <div class="form-group">
                  <label class="form-label">Desde</label>
                  <input class="form-input" type="date" name="desde" value="<?= date('Y-m-01') ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Hasta</label>
                  <input class="form-input" type="date" name="hasta" value="<?= date('Y-m-d') ?>">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">📥 Descargar Excel</button>
              </form>
            </div>

            <div class="card">
              <div class="card-title">🧾 Caja</div>
              <p class="text-sm text-muted mb-2">Resumen diario: apertura, cierre e ingresos por método.</p>
              <form method="GET" action="exportar.php">
                <input type="hidden" name="tipo" value="caja">
                <div class="form-group">
                  <label class="form-label">Desde</label>
                  <input class="form-input" type="date" name="desde" value="<?= date('Y-m-01') ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Hasta</label>
                  <input class="form-input" type="date" name="hasta" value="<?= date('Y-m-d') ?>">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">📥 Descargar Excel</button>
              </form>
            </div>
          </div>
        </main>
      </div>
    </body>
    </html>
    <?php
    exit;
}

$config     = obtener_configuracion($pdo);
$nombreGym  = $config['nombre_gym'] ?? 'GO Fitness Box';
$fechaHoy   = fecha_es(date('Y-m-d'));

// ── Estilos compartidos de la planilla ────────────────────────────────
$ESTILOS = '
<style>
  body{font-family:Calibri,Arial,sans-serif}
  table{border-collapse:collapse;width:100%}
  .titulo{font-size:16pt;font-weight:bold;color:#0a0c10}
  .subtitulo{font-size:9pt;color:#666}
  th{background:#0a0c10;color:#f5f86a;font-weight:bold;font-size:10pt;padding:8px 10px;border:1px solid #0a0c10;text-align:left}
  td{padding:6px 10px;border:1px solid #ddd;font-size:10pt;color:#111}
  tr.par td{background:#f7f7f7}
  tr.impar td{background:#ffffff}
  td.num{mso-number-format:"\\#\\,\\#\\#0\\.00";text-align:right}
  td.centro{text-align:center}
  .badge-activo{background:#d9f7e6;color:#0a7a3f;font-weight:bold;text-align:center;border-radius:4px}
  .badge-por_vencer{background:#fff2cc;color:#8a6d00;font-weight:bold;text-align:center;border-radius:4px}
  .badge-vencido{background:#fde0e0;color:#a30000;font-weight:bold;text-align:center;border-radius:4px}
  .total-row td{background:#e8e8e8;font-weight:bold;border-top:2px solid #0a0c10}
</style>';

function xls_headers(string $nombreArchivo): void
{
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    echo "\xEF\xBB\xBF"; // BOM UTF-8
}

// =====================================================================
// SOCIOS
// =====================================================================
if ($tipo === 'socios') {
    $filtro = $_GET['filtro'] ?? 'todos';
    if (!in_array($filtro, ['todos', 'activo', 'por_vencer', 'vencido'], true)) $filtro = 'todos';

    if ($filtro !== 'todos') {
        $stmt = $pdo->prepare("SELECT * FROM clientes WHERE estado = ? ORDER BY estado DESC, fecha_vencimiento ASC");
        $stmt->execute([$filtro]);
    } else {
        $stmt = $pdo->query("SELECT * FROM clientes ORDER BY estado DESC, fecha_vencimiento ASC");
    }
    $socios = $stmt->fetchAll();

    xls_headers('socios_' . $filtro . '_' . date('d-m-Y') . '.xls');
    echo "<html><head><meta charset='UTF-8'>{$ESTILOS}</head><body>";
    echo "<div class='titulo'>{$nombreGym} — Listado de socios</div>";
    echo "<div class='subtitulo'>Filtro: " . ucfirst(str_replace('_', ' ', $filtro)) . " · Generado el {$fechaHoy} · " . count($socios) . " socios</div><br>";
    echo "<table><thead><tr>
        <th>Nombre</th><th>Teléfono</th><th>Email</th><th>DNI</th><th>Plan</th><th>Categoría</th>
        <th>Días que asiste</th><th>Día de pago</th><th>Fecha inicio</th>
        <th>Vencimiento</th><th>Estado</th><th>Días</th><th>Avisos</th><th>Registrado</th>
    </tr></thead><tbody>";

    $i = 0;
    foreach ($socios as $s) {
        $diff = dias_entre($s['fecha_vencimiento'], date('Y-m-d'));
        switch ($s['estado']) {
            case 'vencido':    $dl = "Hace {$diff} días"; break;
            case 'por_vencer': $dl = 'En ' . abs($diff) . ' días'; break;
            default:           $dl = abs($diff) . ' días';
        }
        $fila = (++$i % 2 === 0) ? 'par' : 'impar';
        echo "<tr class='{$fila}'>
            <td>" . e($s['nombre']) . "</td>
            <td>" . e($s['telefono']) . "</td>
            <td>" . e($s['email'] ?? '') . "</td>
            <td>" . e($s['dni'] ?? '') . "</td>
            <td>" . ucfirst($s['plan']) . "</td>
            <td>" . e($s['plan']==='mensual' ? (CATEGORIAS_MENSUAL[$s['categoria']] ?? '—') : '—') . "</td>
            <td class='centro'>" . e($s['dias_asiste'] ?? '') . "</td>
            <td class='centro'>" . e((string)($s['dia_pago'] ?? '')) . "</td>
            <td class='centro'>" . fecha_es($s['fecha_inicio']) . "</td>
            <td class='centro'>" . fecha_es($s['fecha_vencimiento']) . "</td>
            <td class='badge-{$s['estado']}'>" . ucfirst(str_replace('_',' ',$s['estado'])) . "</td>
            <td class='centro'>{$dl}</td>
            <td class='centro'>" . (int)($s['aviso_conteo'] ?? 0) . "</td>
            <td class='centro'>" . fecha_es($s['fecha_registro'], 'd/m/Y H:i') . "</td>
        </tr>";
    }
    echo "</tbody></table></body></html>";
    exit;
}

// =====================================================================
// PAGOS
// =====================================================================
if ($tipo === 'pagos') {
    $desde = $_GET['desde'] ?? date('Y-m-01');
    $hasta = $_GET['hasta'] ?? date('Y-m-d');

    $stmt = $pdo->prepare("
        SELECT p.*, c.nombre AS socio_nombre
        FROM pagos p
        JOIN clientes c ON c.id = p.cliente_id
        WHERE DATE(p.fecha) BETWEEN ? AND ?
        ORDER BY p.fecha DESC
    ");
    $stmt->execute([$desde, $hasta]);
    $pagos = $stmt->fetchAll();
    $totalGeneral = array_sum(array_column($pagos, 'monto'));

    xls_headers('pagos_' . $desde . '_a_' . $hasta . '.xls');
    echo "<html><head><meta charset='UTF-8'>{$ESTILOS}</head><body>";
    echo "<div class='titulo'>{$nombreGym} — Historial de pagos</div>";
    echo "<div class='subtitulo'>Del " . fecha_es($desde) . " al " . fecha_es($hasta) . " · Generado el {$fechaHoy} · " . count($pagos) . " pagos</div><br>";
    echo "<table><thead><tr>
        <th>Fecha</th><th>Socio</th><th>Tipo</th><th>Plan</th><th>Categoría</th><th>Método</th><th>Monto</th>
    </tr></thead><tbody>";

    $i = 0;
    foreach ($pagos as $p) {
        $fila = (++$i % 2 === 0) ? 'par' : 'impar';
        echo "<tr class='{$fila}'>
            <td class='centro'>" . fecha_es($p['fecha'], 'd/m/Y H:i') . "</td>
            <td>" . e($p['socio_nombre']) . "</td>
            <td class='centro'>" . ucfirst($p['tipo']) . "</td>
            <td class='centro'>" . ucfirst($p['plan']) . "</td>
            <td class='centro'>" . e($p['categoria'] ? (CATEGORIAS_MENSUAL[$p['categoria']] ?? $p['categoria']) : '—') . "</td>
            <td class='centro'>" . ucfirst($p['metodo_pago']) . "</td>
            <td class='num'>" . number_format((float)$p['monto'], 2, ',', '.') . "</td>
        </tr>";
    }
    echo "<tr class='total-row'><td colspan='5'>TOTAL</td><td class='num'>" . number_format($totalGeneral, 2, ',', '.') . "</td></tr>";
    echo "</tbody></table></body></html>";
    exit;
}

// =====================================================================
// CAJA
// =====================================================================
if ($tipo === 'caja') {
    $desde = $_GET['desde'] ?? date('Y-m-01');
    $hasta = $_GET['hasta'] ?? date('Y-m-d');

    $stmt = $pdo->prepare("SELECT * FROM caja_dias WHERE fecha BETWEEN ? AND ? ORDER BY fecha DESC");
    $stmt->execute([$desde, $hasta]);
    $dias = $stmt->fetchAll();

    $totalApertura = array_sum(array_column($dias, 'saldo_inicial'));
    $totalCierre   = array_sum(array_column($dias, 'saldo_final_real'));

    xls_headers('caja_' . $desde . '_a_' . $hasta . '.xls');
    echo "<html><head><meta charset='UTF-8'>{$ESTILOS}</head><body>";
    echo "<div class='titulo'>{$nombreGym} — Resumen de caja</div>";
    echo "<div class='subtitulo'>Del " . fecha_es($desde) . " al " . fecha_es($hasta) . " · Generado el {$fechaHoy} · " . count($dias) . " días</div><br>";
    echo "<table><thead><tr>
        <th>Fecha</th><th>Estado</th><th>Apertura</th><th>Cierre (real)</th><th>Diferencia</th>
    </tr></thead><tbody>";

    $i = 0;
    foreach ($dias as $d) {
        $fila = (++$i % 2 === 0) ? 'par' : 'impar';
        $inicial = (float) $d['saldo_inicial'];
        $final   = (float) ($d['saldo_final_real'] ?? 0);
        $dif     = $final - $inicial;
        echo "<tr class='{$fila}'>
            <td class='centro'>" . fecha_es($d['fecha']) . "</td>
            <td class='centro'>" . ucfirst($d['estado']) . "</td>
            <td class='num'>" . number_format($inicial, 2, ',', '.') . "</td>
            <td class='num'>" . number_format($final, 2, ',', '.') . "</td>
            <td class='num'>" . number_format($dif, 2, ',', '.') . "</td>
        </tr>";
    }
    echo "<tr class='total-row'><td colspan='2'>TOTAL</td>
        <td class='num'>" . number_format($totalApertura, 2, ',', '.') . "</td>
        <td class='num'>" . number_format($totalCierre, 2, ',', '.') . "</td>
        <td class='num'>" . number_format($totalCierre - $totalApertura, 2, ',', '.') . "</td></tr>";
    echo "</tbody></table></body></html>";
    exit;
}
