<?php
/**
 * rutinas.php
 * ===========
 * Rutinas de entrenamiento personalizadas.
 *  - Se pueden crear como "plantilla" (sin nadie asignado, para
 *    reutilizar según el objetivo) o asignarse directamente a UNO
 *    O VARIOS socios a la vez (un grupo comparte la misma rutina).
 *  - Una plantilla se puede "asignar" a un grupo de socios: se
 *    duplica una sola vez y ese grupo entero queda vinculado a esa
 *    copia (no se pisa la plantilla original).
 *  - "Ver rutina" abre una vista grande y guiada (para que el
 *    profesor/dueño vaya siguiendo mientras entrena a la persona),
 *    separada del formulario de edición.
 *  - Los ejercicios se agrupan por día (texto libre: "Día 1",
 *    "Lunes", lo que prefieran cargar).
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$user   = current_user();
$accion = $_GET['accion'] ?? 'lista';

/** Sincroniza la tabla rutina_socios con la lista de IDs recibida. */
function guardar_asignaciones(PDO $pdo, int $rutinaId, array $clienteIds): void
{
    $pdo->prepare('DELETE FROM rutina_socios WHERE rutina_id = ?')->execute([$rutinaId]);
    if (empty($clienteIds)) return;
    $stmt = $pdo->prepare('INSERT IGNORE INTO rutina_socios (rutina_id, cliente_id) VALUES (?, ?)');
    foreach ($clienteIds as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) $stmt->execute([$rutinaId, $cid]);
    }
}

// =====================================================================
// GUARDAR (alta o edición)
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar') {
    csrf_verify();

    $id          = (int) ($_POST['id'] ?? 0);
    $nombre      = trim($_POST['nombre'] ?? '');
    $objetivo    = $_POST['objetivo'] ?? 'general';
    $clienteIds  = array_map('intval', $_POST['cliente_ids'] ?? []);
    $esPlantilla = empty($clienteIds) ? 1 : 0;
    $notas       = trim($_POST['notas'] ?? '');
    $ejerciciosJson = $_POST['ejercicios_json'] ?? '[]';
    $ejercicios  = json_decode($ejerciciosJson, true) ?: [];

    if (!array_key_exists($objetivo, OBJETIVOS_RUTINA)) $objetivo = 'general';

    if ($nombre === '') {
        flash_set('error', 'El nombre de la rutina es obligatorio.');
        header('Location: rutinas.php?accion=' . ($id ? "editar&id={$id}" : 'nueva'));
        exit;
    }

    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $pdo->prepare("UPDATE rutinas SET nombre=?, objetivo=?, es_plantilla=?, notas=? WHERE id=?")
                ->execute([$nombre, $objetivo, $esPlantilla, $notas, $id]);
            $pdo->prepare("DELETE FROM rutina_ejercicios WHERE rutina_id=?")->execute([$id]);
            $rutinaId = $id;
        } else {
            $pdo->prepare("INSERT INTO rutinas (nombre, objetivo, es_plantilla, notas, creado_por) VALUES (?,?,?,?,?)")
                ->execute([$nombre, $objetivo, $esPlantilla, $notas, $user['id']]);
            $rutinaId = (int) $pdo->lastInsertId();
        }

        guardar_asignaciones($pdo, $rutinaId, $clienteIds);

        $stmtEj = $pdo->prepare("
            INSERT INTO rutina_ejercicios (rutina_id, dia, ejercicio, series, repeticiones, descanso, notas, orden)
            VALUES (?,?,?,?,?,?,?,?)
        ");
        foreach ($ejercicios as $i => $ej) {
            $dia = trim($ej['dia'] ?? 'Día 1');
            $nombreEj = trim($ej['ejercicio'] ?? '');
            if ($nombreEj === '') continue;
            $stmtEj->execute([
                $rutinaId, $dia ?: 'Día 1', $nombreEj,
                (int) ($ej['series'] ?? 0) ?: null,
                trim($ej['repeticiones'] ?? '') ?: null,
                trim($ej['descanso'] ?? '') ?: null,
                trim($ej['notas'] ?? '') ?: null,
                $i,
            ]);
        }

        $pdo->commit();
        flash_set('success', 'Rutina guardada correctamente.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[rutinas] ' . $e->getMessage());
        flash_set('error', 'No se pudo guardar la rutina.');
    }

    header('Location: rutinas.php?accion=ver&id=' . $rutinaId);
    exit;
}

// =====================================================================
// ASIGNAR PLANTILLA A UN GRUPO DE SOCIOS (duplica una vez, para todos)
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'asignar') {
    csrf_verify();
    $rutinaId   = (int) ($_POST['rutina_id'] ?? 0);
    $clienteIds = array_map('intval', $_POST['cliente_ids'] ?? []);

    $stmt = $pdo->prepare('SELECT * FROM rutinas WHERE id = ?');
    $stmt->execute([$rutinaId]);
    $original = $stmt->fetch();

    if (!$original || empty($clienteIds)) {
        flash_set('error', 'Elegí al menos un socio para asignar la rutina.');
        header('Location: rutinas.php');
        exit;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO rutinas (nombre, objetivo, es_plantilla, notas, creado_por) VALUES (?,?,0,?,?)")
            ->execute([$original['nombre'], $original['objetivo'], $original['notas'], $user['id']]);
        $nuevaId = (int) $pdo->lastInsertId();

        guardar_asignaciones($pdo, $nuevaId, $clienteIds);

        $ejs = $pdo->prepare('SELECT * FROM rutina_ejercicios WHERE rutina_id = ? ORDER BY orden');
        $ejs->execute([$rutinaId]);
        $stmtEj = $pdo->prepare("
            INSERT INTO rutina_ejercicios (rutina_id, dia, ejercicio, series, repeticiones, descanso, notas, orden)
            VALUES (?,?,?,?,?,?,?,?)
        ");
        foreach ($ejs as $ej) {
            $stmtEj->execute([$nuevaId, $ej['dia'], $ej['ejercicio'], $ej['series'], $ej['repeticiones'], $ej['descanso'], $ej['notas'], $ej['orden']]);
        }
        $pdo->commit();
        $n = count($clienteIds);
        flash_set('success', $n === 1 ? 'Rutina asignada al socio.' : "Rutina asignada a {$n} socios.");
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'No se pudo asignar la rutina.');
    }
    header("Location: rutinas.php?accion=ver&id={$nuevaId}");
    exit;
}

// =====================================================================
// ELIMINAR
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    csrf_verify();
    $id = (int) ($_POST['id'] ?? 0);
    $pdo->prepare('DELETE FROM rutinas WHERE id = ?')->execute([$id]);
    flash_set('success', 'Rutina eliminada.');
    header('Location: rutinas.php');
    exit;
}

$config = obtener_configuracion($pdo);

/** Trae los socios asignados a una rutina (id + nombre). */
function socios_de_rutina(PDO $pdo, int $rutinaId): array
{
    $stmt = $pdo->prepare("
        SELECT c.id, c.nombre FROM rutina_socios rs
        JOIN clientes c ON c.id = rs.cliente_id
        WHERE rs.rutina_id = ? ORDER BY c.nombre
    ");
    $stmt->execute([$rutinaId]);
    return $stmt->fetchAll();
}

// =====================================================================
// VISTA: GUIADA (solo lectura, para seguir mientras se entrena)
// =====================================================================
if ($accion === 'ver') {
    $stmt = $pdo->prepare('SELECT * FROM rutinas WHERE id = ?');
    $stmt->execute([(int) ($_GET['id'] ?? 0)]);
    $rutina = $stmt->fetch();

    if (!$rutina) {
        flash_set('error', 'Esa rutina no existe (o ya fue eliminada).');
        header('Location: rutinas.php');
        exit;
    }

    $stmt2 = $pdo->prepare('SELECT * FROM rutina_ejercicios WHERE rutina_id = ? ORDER BY orden');
    $stmt2->execute([$rutina['id']]);
    $ejercicios = $stmt2->fetchAll();
    $socios = socios_de_rutina($pdo, $rutina['id']);

    $porDia = [];
    foreach ($ejercicios as $ej) {
        $porDia[$ej['dia']][] = $ej;
    }
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8">
      <title><?= e($rutina['nombre']) ?> — Rutina</title>
      <link rel="stylesheet" href="css/premium.css">
      <style>
        .guia-dia{background:var(--surface2);border:1px solid var(--border);border-radius:16px;padding:1.5rem;margin-bottom:1.25rem}
        .guia-dia-tit{font-size:1.15rem;font-weight:800;color:var(--primary);margin-bottom:1rem;display:flex;align-items:center;gap:.5rem}
        .guia-ej{display:flex;align-items:flex-start;gap:1rem;padding:.9rem 0;border-bottom:1px solid var(--border)}
        .guia-ej:last-child{border-bottom:none}
        .guia-ej-num{width:32px;height:32px;border-radius:50%;background:var(--surface3);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.85rem;flex-shrink:0;color:var(--muted)}
        .guia-ej-nombre{font-weight:700;font-size:1.05rem;margin-bottom:.25rem}
        .guia-ej-datos{display:flex;gap:1rem;flex-wrap:wrap;font-size:.85rem;color:var(--text2)}
        .guia-ej-datos span{background:var(--surface3);padding:.2rem .65rem;border-radius:20px}
        .guia-ej-notas{font-size:.8rem;color:var(--muted);font-style:italic;margin-top:.35rem}
        .guia-socios{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.5rem}
        @media print {
          .no-print{display:none !important}
          body{background:#fff;color:#000}
          .guia-dia,.card{background:#fff;border-color:#ccc}
        }
      </style>
    </head>
    <body>
      <div class="layout">
        <div class="no-print"><?php navBar('rutinas'); ?></div>
        <main class="main-content">
          <div class="topbar no-print">
            <div class="topbar-left">
              <div class="topbar-title">▶️ <?= e($rutina['nombre']) ?></div>
              <div class="topbar-sub"><?= OBJETIVOS_RUTINA[$rutina['objetivo']] ?? $rutina['objetivo'] ?></div>
            </div>
            <div style="display:flex;gap:.5rem">
              <button onclick="window.print()" class="btn btn-outline">🖨️ Imprimir</button>
              <a href="rutinas.php?accion=editar&id=<?= $rutina['id'] ?>" class="btn btn-outline">✏️ Editar</a>
              <a href="rutinas.php" class="btn btn-outline">← Volver</a>
            </div>
          </div>

          <?php flash_render(); ?>

          <div class="card mb-3">
            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:1rem">
              <div>
                <div class="text-xs text-muted mb-1">ASIGNADA A</div>
                <?php if (empty($socios)): ?>
                  <span class="badge badge-purple">📄 Plantilla (sin asignar todavía)</span>
                <?php else: ?>
                  <div class="guia-socios">
                    <?php foreach ($socios as $s): ?>
                      <a href="perfil_socio.php?id=<?= $s['id'] ?>" class="badge badge-green"><?= e($s['nombre']) ?></a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
              <?php if ($rutina['notas']): ?>
                <div style="max-width:360px">
                  <div class="text-xs text-muted mb-1">NOTAS GENERALES</div>
                  <div class="text-sm"><?= nl2br(e($rutina['notas'])) ?></div>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <?php if (empty($porDia)): ?>
            <div class="card"><div class="empty-state">Esta rutina todavía no tiene ejercicios cargados.</div></div>
          <?php endif; ?>

          <?php foreach ($porDia as $dia => $ejsDia): ?>
            <div class="guia-dia">
              <div class="guia-dia-tit">📅 <?= e($dia) ?></div>
              <?php foreach ($ejsDia as $i => $ej): ?>
                <div class="guia-ej">
                  <div class="guia-ej-num"><?= $i + 1 ?></div>
                  <div style="flex:1">
                    <div class="guia-ej-nombre"><?= e($ej['ejercicio']) ?></div>
                    <div class="guia-ej-datos">
                      <?php if ($ej['series']): ?><span>🔁 <?= (int)$ej['series'] ?> series</span><?php endif; ?>
                      <?php if ($ej['repeticiones']): ?><span>🔢 <?= e($ej['repeticiones']) ?> reps</span><?php endif; ?>
                      <?php if ($ej['descanso']): ?><span>⏱️ <?= e($ej['descanso']) ?> descanso</span><?php endif; ?>
                    </div>
                    <?php if ($ej['notas']): ?><div class="guia-ej-notas">💬 <?= e($ej['notas']) ?></div><?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </main>
      </div>
    </body>
    </html>
    <?php
    exit;
}

// =====================================================================
// VISTA: FORMULARIO (nueva / editar)
// =====================================================================
if ($accion === 'nueva' || $accion === 'editar') {
    $rutina = ['id'=>0,'nombre'=>'','objetivo'=>'general','notas'=>''];
    $ejercicios = [];
    $asignadosIds = [];
    $preseleccionar = (int) ($_GET['cliente_id'] ?? 0);
    if ($preseleccionar) $asignadosIds[] = $preseleccionar;

    if ($accion === 'editar') {
        $stmt = $pdo->prepare('SELECT * FROM rutinas WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        $r = $stmt->fetch();
        if ($r) {
            $rutina = $r;
            $stmt2 = $pdo->prepare('SELECT * FROM rutina_ejercicios WHERE rutina_id = ? ORDER BY orden');
            $stmt2->execute([$r['id']]);
            $ejercicios = $stmt2->fetchAll();
            $asignadosIds = array_column(socios_de_rutina($pdo, $r['id']), 'id');
        }
    }

    $clientes = $pdo->query("SELECT id, nombre FROM clientes ORDER BY nombre")->fetchAll();
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8">
      <title>Rutinas — <?= e($config['nombre_gym'] ?? 'GO Fitness Box') ?></title>
      <link rel="stylesheet" href="css/premium.css">
      <style>
        .dia-grupo{background:var(--surface2);border:1px solid var(--border);border-radius:12px;padding:1rem;margin-bottom:1rem}
        .ej-row{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1.5fr auto;gap:.5rem;margin-bottom:.5rem;align-items:center}
        .ej-row input{padding:.5rem;border-radius:8px;border:1px solid var(--border);background:var(--surface);color:var(--text);font-size:.85rem}
        .ej-remove{background:transparent;border:none;color:var(--red);cursor:pointer;font-size:1.1rem}
        @media(max-width:800px){.ej-row{grid-template-columns:1fr 1fr}}
        .socios-picker{border:1px solid var(--border);border-radius:12px;background:var(--surface2);max-height:220px;overflow-y:auto;padding:.5rem}
        .socios-picker label{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:8px;cursor:pointer;font-size:.9rem}
        .socios-picker label:hover{background:var(--surface3)}
        .socios-count{font-size:.8rem;color:var(--muted);margin-top:.4rem}
      </style>
    </head>
    <body>
      <div class="layout">
        <?php navBar('rutinas'); ?>
        <main class="main-content">
          <div class="topbar">
            <div class="topbar-left">
              <div class="topbar-title">🏋️ <?= $rutina['id'] ? 'Editar rutina' : 'Nueva rutina' ?></div>
              <div class="topbar-sub">Agrupá los ejercicios por día — podés sumar todos los días que necesites</div>
            </div>
            <a href="rutinas.php" class="btn btn-outline">← Volver</a>
          </div>

          <?php flash_render(); ?>

          <form method="POST" action="rutinas.php" id="formRutina">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id" value="<?= (int) $rutina['id'] ?>">
            <input type="hidden" name="ejercicios_json" id="ejerciciosJson">

            <div class="card mb-3">
              <div class="card-title">Datos generales</div>
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Nombre de la rutina</label>
                  <input class="form-input" type="text" name="nombre" required
                         value="<?= e($rutina['nombre']) ?>" placeholder="Ej: Full body principiantes">
                </div>
                <div class="form-group">
                  <label class="form-label">Objetivo</label>
                  <select class="form-input" name="objetivo">
                    <?php foreach (OBJETIVOS_RUTINA as $k => $label): ?>
                      <option value="<?= $k ?>" <?= $rutina['objetivo']===$k?'selected':'' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">Asignar a uno o varios socios (grupo) — dejá todo sin marcar para que quede como plantilla reutilizable</label>
                <input type="text" class="form-input" id="buscarSocio" placeholder="🔎 Buscar socio para marcarlo..." style="margin-bottom:.5rem">
                <div class="socios-picker" id="sociosPicker">
                  <?php foreach ($clientes as $c): ?>
                    <label data-nombre="<?= e(mb_strtolower($c['nombre'])) ?>">
                      <input type="checkbox" name="cliente_ids[]" value="<?= $c['id'] ?>" <?= in_array($c['id'], $asignadosIds, true) ? 'checked' : '' ?>>
                      <?= e($c['nombre']) ?>
                    </label>
                  <?php endforeach; ?>
                </div>
                <div class="socios-count" id="sociosCount"></div>
              </div>
              <div class="form-group">
                <label class="form-label">Notas generales</label>
                <textarea class="form-input" name="notas" rows="2" placeholder="Ej: hacer siempre calentamiento de 10 min antes"><?= e($rutina['notas']) ?></textarea>
              </div>
            </div>

            <div class="card mb-3">
              <div class="card-title">Ejercicios por día</div>
              <div id="diasContainer"></div>
              <button type="button" class="btn btn-outline btn-sm" id="btnAgregarDia">➕ Agregar día</button>
            </div>

            <button type="submit" class="btn btn-primary">💾 Guardar rutina</button>
          </form>
        </main>
      </div>

      <template id="tplDia">
        <div class="dia-grupo" data-dia>
          <div style="display:flex;gap:.5rem;align-items:center;margin-bottom:.75rem">
            <input type="text" class="form-input dia-nombre" placeholder="Nombre del día (ej: Día 1 - Pecho/Tríceps)" style="flex:1">
            <button type="button" class="btn btn-outline btn-sm btn-quitar-dia">🗑️ Quitar día</button>
          </div>
          <div class="ej-row" style="font-size:.72rem;color:var(--muted);text-transform:uppercase">
            <div>Ejercicio</div><div>Series</div><div>Reps</div><div>Descanso</div><div>Notas</div><div></div>
          </div>
          <div class="ejercicios-lista"></div>
          <button type="button" class="btn btn-outline btn-sm btn-add-ejercicio">➕ Agregar ejercicio</button>
        </div>
      </template>

      <template id="tplEjercicio">
        <div class="ej-row">
          <input type="text" class="ej-nombre" placeholder="Ej: Press de banca">
          <input type="number" class="ej-series" placeholder="4">
          <input type="text" class="ej-reps" placeholder="8-12">
          <input type="text" class="ej-descanso" placeholder="60s">
          <input type="text" class="ej-notas" placeholder="Opcional">
          <button type="button" class="ej-remove" title="Quitar">✕</button>
        </div>
      </template>

      <script>
        // ---------- Buscador de socios en el picker ----------
        const buscarSocio = document.getElementById('buscarSocio');
        const sociosPicker = document.getElementById('sociosPicker');
        const sociosCount = document.getElementById('sociosCount');

        function actualizarContador() {
          const marcados = sociosPicker.querySelectorAll('input[type=checkbox]:checked').length;
          sociosCount.textContent = marcados === 0
            ? 'Sin socios marcados → se guarda como plantilla'
            : marcados + ' socio' + (marcados===1?'':'s') + ' marcado' + (marcados===1?'':'s');
        }
        sociosPicker.addEventListener('change', actualizarContador);
        actualizarContador();

        buscarSocio.addEventListener('input', () => {
          const q = buscarSocio.value.trim().toLowerCase();
          sociosPicker.querySelectorAll('label').forEach(label => {
            label.style.display = label.dataset.nombre.includes(q) ? '' : 'none';
          });
        });

        // ---------- Días y ejercicios ----------
        const diasContainer = document.getElementById('diasContainer');
        const tplDia = document.getElementById('tplDia');
        const tplEjercicio = document.getElementById('tplEjercicio');

        function agregarDia(nombreDia = '') {
          const nodo = tplDia.content.cloneNode(true);
          const grupo = nodo.querySelector('[data-dia]');
          grupo.querySelector('.dia-nombre').value = nombreDia;
          grupo.querySelector('.btn-quitar-dia').addEventListener('click', () => grupo.remove());
          grupo.querySelector('.btn-add-ejercicio').addEventListener('click', () => agregarEjercicio(grupo));
          diasContainer.appendChild(grupo);
          return diasContainer.lastElementChild;
        }

        function agregarEjercicio(grupo, datos = {}) {
          const nodo = tplEjercicio.content.cloneNode(true);
          const fila = nodo.querySelector('.ej-row');
          fila.querySelector('.ej-nombre').value = datos.ejercicio || '';
          fila.querySelector('.ej-series').value = datos.series || '';
          fila.querySelector('.ej-reps').value = datos.repeticiones || '';
          fila.querySelector('.ej-descanso').value = datos.descanso || '';
          fila.querySelector('.ej-notas').value = datos.notas || '';
          fila.querySelector('.ej-remove').addEventListener('click', () => fila.remove());
          grupo.querySelector('.ejercicios-lista').appendChild(fila);
        }

        document.getElementById('btnAgregarDia').addEventListener('click', () => {
          const grupo = agregarDia('Día ' + (diasContainer.children.length + 1));
          agregarEjercicio(grupo);
        });

        const ejerciciosExistentes = <?= json_encode($ejercicios) ?>;
        if (ejerciciosExistentes.length) {
          const porDia = {};
          ejerciciosExistentes.forEach(ej => {
            porDia[ej.dia] = porDia[ej.dia] || [];
            porDia[ej.dia].push(ej);
          });
          Object.entries(porDia).forEach(([dia, ejs]) => {
            const grupo = agregarDia(dia);
            ejs.forEach(ej => agregarEjercicio(grupo, ej));
          });
        } else {
          const grupo = agregarDia('Día 1');
          agregarEjercicio(grupo);
        }

        document.getElementById('formRutina').addEventListener('submit', (e) => {
          const ejercicios = [];
          diasContainer.querySelectorAll('[data-dia]').forEach(grupo => {
            const dia = grupo.querySelector('.dia-nombre').value.trim() || 'Día 1';
            grupo.querySelectorAll('.ej-row').forEach(fila => {
              const nombre = fila.querySelector('.ej-nombre')?.value?.trim();
              if (!nombre) return;
              ejercicios.push({
                dia,
                ejercicio: nombre,
                series: fila.querySelector('.ej-series').value,
                repeticiones: fila.querySelector('.ej-reps').value,
                descanso: fila.querySelector('.ej-descanso').value,
                notas: fila.querySelector('.ej-notas').value,
              });
            });
          });
          document.getElementById('ejerciciosJson').value = JSON.stringify(ejercicios);
        });
      </script>
    </body>
    </html>
    <?php
    exit;
}

// =====================================================================
// VISTA: LISTA
// =====================================================================
$filtroCliente  = (int) ($_GET['cliente_id'] ?? 0);
$filtroObjetivo = $_GET['objetivo'] ?? 'todos';
$soloPlantillas = isset($_GET['plantillas']);

$sql = "SELECT r.*,
        (SELECT COUNT(*) FROM rutina_ejercicios re WHERE re.rutina_id = r.id) AS total_ejercicios,
        (SELECT GROUP_CONCAT(c.nombre SEPARATOR ', ') FROM rutina_socios rs
            JOIN clientes c ON c.id = rs.cliente_id WHERE rs.rutina_id = r.id) AS socios_nombres,
        (SELECT COUNT(*) FROM rutina_socios rs WHERE rs.rutina_id = r.id) AS total_socios
        FROM rutinas r WHERE 1=1";
$params = [];
if ($filtroCliente) {
    $sql .= " AND EXISTS (SELECT 1 FROM rutina_socios rs WHERE rs.rutina_id = r.id AND rs.cliente_id = ?)";
    $params[] = $filtroCliente;
}
if ($soloPlantillas) { $sql .= " AND r.es_plantilla = 1"; }
if ($filtroObjetivo !== 'todos' && array_key_exists($filtroObjetivo, OBJETIVOS_RUTINA)) {
    $sql .= " AND r.objetivo = ?"; $params[] = $filtroObjetivo;
}
$sql .= " ORDER BY r.es_plantilla DESC, r.fecha_creacion DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rutinas = $stmt->fetchAll();

$clienteNombre = '';
if ($filtroCliente) {
    $stmt = $pdo->prepare('SELECT nombre FROM clientes WHERE id = ?');
    $stmt->execute([$filtroCliente]);
    $clienteNombre = $stmt->fetchColumn() ?: '';
}
$todosSocios = $pdo->query("SELECT id, nombre FROM clientes ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Rutinas — <?= e($config['nombre_gym'] ?? 'GO Fitness Box') ?></title>
  <link rel="stylesheet" href="css/premium.css">
  <style>
    .socios-picker{border:1px solid var(--border);border-radius:12px;background:var(--surface2);max-height:220px;overflow-y:auto;padding:.5rem}
    .socios-picker label{display:flex;align-items:center;gap:.6rem;padding:.4rem .5rem;border-radius:8px;cursor:pointer;font-size:.9rem}
    .socios-picker label:hover{background:var(--surface3)}
  </style>
</head>
<body>
  <div class="layout">
    <?php navBar('rutinas'); ?>
    <main class="main-content">
      <div class="topbar">
        <div class="topbar-left">
          <div class="topbar-title">🏋️ Rutinas<?= $clienteNombre ? ' — ' . e($clienteNombre) : '' ?></div>
          <div class="topbar-sub">Plantillas por objetivo + rutinas asignadas a socios o grupos</div>
        </div>
        <a href="rutinas.php?accion=nueva<?= $filtroCliente ? "&cliente_id={$filtroCliente}" : '' ?>" class="btn btn-primary">➕ Nueva rutina</a>
      </div>

      <?php flash_render(); ?>

      <div class="card mb-3">
        <form method="GET" action="rutinas.php" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end">
          <div class="form-group" style="margin:0">
            <label class="form-label">Objetivo</label>
            <select class="form-input" name="objetivo" onchange="this.form.submit()">
              <option value="todos" <?= $filtroObjetivo==='todos'?'selected':'' ?>>Todos</option>
              <?php foreach (OBJETIVOS_RUTINA as $k => $label): ?>
                <option value="<?= $k ?>" <?= $filtroObjetivo===$k?'selected':'' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="margin:0">
            <label class="form-label">Socio</label>
            <select class="form-input" name="cliente_id" onchange="this.form.submit()">
              <option value="">Todos</option>
              <?php foreach ($todosSocios as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $filtroCliente===(int)$c['id']?'selected':'' ?>><?= e($c['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;padding-bottom:.6rem">
            <input type="checkbox" name="plantillas" value="1" <?= $soloPlantillas?'checked':'' ?> onchange="this.form.submit()">
            Solo plantillas
          </label>
        </form>
      </div>

      <div class="table-wrap">
        <table>
          <thead><tr>
            <th>Nombre</th><th>Objetivo</th><th>Asignada a</th><th>Ejercicios</th><th>Creada</th><th></th>
          </tr></thead>
          <tbody>
            <?php if (empty($rutinas)): ?>
              <tr><td colspan="6"><div class="empty-state">Todavía no hay rutinas cargadas.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rutinas as $r): ?>
              <tr>
                <td><a href="rutinas.php?accion=ver&id=<?= $r['id'] ?>"><?= e($r['nombre']) ?></a></td>
                <td><?= OBJETIVOS_RUTINA[$r['objetivo']] ?? $r['objetivo'] ?></td>
                <td>
                  <?php if ($r['es_plantilla'] || (int)$r['total_socios'] === 0): ?>
                    <span class="badge badge-purple">📄 Plantilla</span>
                  <?php elseif ((int) $r['total_socios'] === 1): ?>
                    <span><?= e($r['socios_nombres']) ?></span>
                  <?php else: ?>
                    <span class="badge badge-green" title="<?= e($r['socios_nombres']) ?>">👥 Grupo (<?= (int)$r['total_socios'] ?>)</span>
                  <?php endif; ?>
                </td>
                <td style="text-align:center"><?= (int) $r['total_ejercicios'] ?></td>
                <td class="text-sm text-muted"><?= fecha_es($r['fecha_creacion']) ?></td>
                <td style="display:flex;gap:.4rem;flex-wrap:wrap">
                  <a href="rutinas.php?accion=ver&id=<?= $r['id'] ?>" class="btn btn-primary btn-sm">▶️ Ver rutina</a>
                  <a href="rutinas.php?accion=editar&id=<?= $r['id'] ?>" class="btn btn-outline btn-sm">✏️ Editar</a>
                  <button type="button" class="btn btn-outline btn-sm" onclick='abrirAsignar(<?= $r['id'] ?>, <?= json_encode($r['nombre']) ?>)'>👥 Asignar</button>
                  <form method="POST" action="rutinas.php" onsubmit="return confirm('¿Eliminar esta rutina?');" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn-outline btn-sm">🗑️</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </main>
  </div>

  <div class="modal-overlay" id="modalAsignar">
    <div class="modal-box">
      <div class="modal-icon">👥</div>
      <div class="modal-title">Asignar a uno o varios socios</div>
      <form method="POST" action="rutinas.php">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="asignar">
        <input type="hidden" name="rutina_id" id="asignarRutinaId">
        <div class="form-group">
          <label class="form-label" id="asignarNombreRutina"></label>
          <input type="text" class="form-input" id="asignarBuscar" placeholder="🔎 Buscar socio..." style="margin-bottom:.5rem">
          <div class="socios-picker" id="asignarPicker">
            <?php foreach ($todosSocios as $c): ?>
              <label data-nombre="<?= e(mb_strtolower($c['nombre'])) ?>">
                <input type="checkbox" name="cliente_ids[]" value="<?= $c['id'] ?>">
                <?= e($c['nombre']) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('modalAsignar').classList.remove('open')">Cancelar</button>
          <button type="submit" class="btn btn-primary">Asignar</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function abrirAsignar(id, nombre) {
      document.getElementById('asignarRutinaId').value = id;
      document.getElementById('asignarNombreRutina').textContent = 'Plantilla: ' + nombre;
      document.getElementById('modalAsignar').classList.add('open');
      document.querySelectorAll('#asignarPicker input[type=checkbox]').forEach(cb => cb.checked = false);
    }
    document.getElementById('asignarBuscar').addEventListener('input', function() {
      const q = this.value.trim().toLowerCase();
      document.querySelectorAll('#asignarPicker label').forEach(label => {
        label.style.display = label.dataset.nombre.includes(q) ? '' : 'none';
      });
    });
  </script>
</body>
</html>
