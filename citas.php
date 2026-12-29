
<?php
session_start();
date_default_timezone_set('America/Santo_Domingo');

require_once '/etc/uniturnos/database.php';

function e($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}

$usuario = $_SESSION['usuario'];

if ($usuario['rol'] !== 'Estudiante') {
    http_response_code(403);
    exit('Este módulo está disponible para estudiantes.');
}

$estudiante = (int)$usuario['id'];

if (empty($_SESSION['csrf_citas'])) {
    $_SESSION['csrf_citas'] = bin2hex(random_bytes(32));
}

$mensaje = '';
$error = '';

if (isset($_SESSION['flash_citas'])) {
    $mensaje = $_SESSION['flash_citas'];
    unset($_SESSION['flash_citas']);
}

$docentes = $pdo->query("
    SELECT u.id_usuario, u.nombre
    FROM usuarios u
    JOIN roles r ON r.id_rol = u.id_rol
    WHERE r.nombre = 'Docente' AND u.activo = 1
    ORDER BY u.nombre
")->fetchAll();

$asignaturas = $pdo->query("
    SELECT id_asignatura, codigo, nombre
    FROM asignaturas
    ORDER BY nombre
")->fetchAll();

$tipos = $pdo->query("
    SELECT id_tipo, nombre
    FROM tipos_cita
    ORDER BY nombre
")->fetchAll();

$docenteSeleccionado = (int)($_GET['docente'] ?? $_POST['docente'] ?? 0);
$fechaSeleccionada = $_GET['fecha'] ?? $_POST['fecha'] ?? date('Y-m-d');

if ($docenteSeleccionado === 0 && !empty($docentes)) {
    $docenteSeleccionado = (int)$docentes[0]['id_usuario'];
}

function obtenerHorarios($pdo, $docente, $fecha) {
    $resultado = [];

    $fechaObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

    if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha) {
        return [];
    }

    if ($fecha < date('Y-m-d')) {
        return [];
    }

    // ISO: lunes = 1, domingo = 7.
    $dia = (int)$fechaObj->format('N');

    $stmt = $pdo->prepare("
        SELECT id_disponibilidad, hora_inicio, hora_fin, duracion_minutos
        FROM disponibilidad
        WHERE id_docente = ? AND dia_semana = ? AND activo = 1
        ORDER BY hora_inicio
    ");
    $stmt->execute([$docente, $dia]);

    foreach ($stmt->fetchAll() as $disponibilidad) {
        $inicio = new DateTimeImmutable($fecha . ' ' . $disponibilidad['hora_inicio']);
        $fin = new DateTimeImmutable($fecha . ' ' . $disponibilidad['hora_fin']);
        $duracion = (int)$disponibilidad['duracion_minutos'];

        if ($duracion <= 0) {
            continue;
        }

        while ($inicio->modify("+{$duracion} minutes") <= $fin) {
            $finTurno = $inicio->modify("+{$duracion} minutes");

            if ($fecha === date('Y-m-d') && $inicio <= new DateTimeImmutable()) {
                $inicio = $finTurno;
                continue;
            }

            $ocupado = $pdo->prepare("
                SELECT COUNT(*)
                FROM citas
                WHERE id_docente = ?
                  AND fecha = ?
                  AND estado <> 'cancelada'
                  AND hora_inicio < ?
                  AND hora_fin > ?
            ");

            $ocupado->execute([
                $docente,
                $fecha,
                $finTurno->format('H:i:s'),
                $inicio->format('H:i:s')
            ]);

            if ((int)$ocupado->fetchColumn() === 0) {
                $resultado[] = [
                    'inicio' => $inicio->format('H:i:s'),
                    'fin' => $finTurno->format('H:i:s')
                ];
            }

            $inicio = $finTurno;
        }
    }

    return $resultado;
}

// Registrar una solicitud.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !isset($_POST['csrf']) ||
            !hash_equals($_SESSION['csrf_citas'], $_POST['csrf'])
        ) {
            throw new Exception('La sesión del formulario expiró. Recarga la página.');
        }

        $docente = (int)($_POST['docente'] ?? 0);
        $tipo = (int)($_POST['tipo'] ?? 0);
        $asignatura = (int)($_POST['asignatura'] ?? 0);
        $fecha = $_POST['fecha'] ?? '';
        $hora = $_POST['hora'] ?? '';

        $fechaObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha || $fecha < date('Y-m-d')) {
            throw new Exception('Selecciona una fecha válida, igual o posterior a hoy.');
        }

        $docenteValido = $pdo->prepare("
            SELECT COUNT(*)
            FROM usuarios u
            JOIN roles r ON r.id_rol = u.id_rol
            WHERE u.id_usuario = ? AND r.nombre = 'Docente' AND u.activo = 1
        ");
        $docenteValido->execute([$docente]);

        if (!$docenteValido->fetchColumn()) {
            throw new Exception('El docente seleccionado no es válido.');
        }

        $tipoValido = $pdo->prepare("SELECT COUNT(*) FROM tipos_cita WHERE id_tipo = ?");
        $tipoValido->execute([$tipo]);

        if (!$tipoValido->fetchColumn()) {
            throw new Exception('Selecciona un tipo de cita válido.');
        }

        $asignaturaValida = $pdo->prepare("SELECT COUNT(*) FROM asignaturas WHERE id_asignatura = ?");
        $asignaturaValida->execute([$asignatura]);

        if (!$asignaturaValida->fetchColumn()) {
            throw new Exception('Selecciona una asignatura válida.');
        }

        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $hora)) {
            throw new Exception('Selecciona un horario válido.');
        }

        $pdo->beginTransaction();

        $dia = (int)$fechaObj->format('N');

        // Bloqueamos la disponibilidad para evitar reservas simultáneas.
        $stmt = $pdo->prepare("
            SELECT id_disponibilidad, hora_inicio, hora_fin, duracion_minutos
            FROM disponibilidad
            WHERE id_docente = ? AND dia_semana = ? AND activo = 1
            ORDER BY id_disponibilidad
            FOR UPDATE
        ");
        $stmt->execute([$docente, $dia]);
        $disponibilidades = $stmt->fetchAll();

        $slotValido = false;
        $horaFin = '';

        foreach ($disponibilidades as $d) {
            $inicioDisponible = new DateTimeImmutable($fecha . ' ' . $d['hora_inicio']);
            $finDisponible = new DateTimeImmutable($fecha . ' ' . $d['hora_fin']);
            $inicioTurno = new DateTimeImmutable($fecha . ' ' . $hora);
            $duracion = (int)$d['duracion_minutos'];
            $finTurno = $inicioTurno->modify("+{$duracion} minutes");

            if (
                $duracion > 0 &&
                $inicioTurno >= $inicioDisponible &&
                $finTurno <= $finDisponible &&
                $inicioTurno->format('i') % $duracion === 0
            ) {
                $slotValido = true;
                $horaFin = $finTurno->format('H:i:s');
                break;
            }
        }

        if (!$slotValido) {
            throw new Exception('El horario seleccionado no pertenece a la disponibilidad del docente.');
        }

        if ($fecha === date('Y-m-d') && new DateTimeImmutable($fecha . ' ' . $hora) <= new DateTimeImmutable()) {
            throw new Exception('No puedes solicitar un horario que ya pasó.');
        }

        $conflicto = $pdo->prepare("
            SELECT COUNT(*)
            FROM citas
            WHERE id_docente = ?
              AND fecha = ?
              AND estado <> 'cancelada'
              AND hora_inicio < ?
              AND hora_fin > ?
        ");
        $conflicto->execute([$docente, $fecha, $horaFin, $hora]);

        if ((int)$conflicto->fetchColumn() > 0) {
            throw new Exception('Ese horario acaba de ser ocupado. Selecciona otro.');
        }

        $turno = $pdo->prepare("
            SELECT COALESCE(MAX(numero_turno), 0) + 1
            FROM citas
            WHERE id_docente = ? AND fecha = ?
        ");
        $turno->execute([$docente, $fecha]);
        $numeroTurno = (int)$turno->fetchColumn();

        $insertar = $pdo->prepare("
            INSERT INTO citas (
                id_estudiante,
                id_docente,
                id_tipo,
                id_asignatura,
                fecha,
                hora_inicio,
                hora_fin,
                numero_turno,
                estado
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')
        ");

        $insertar->execute([
            $estudiante,
            $docente,
            $tipo,
            $asignatura,
            $fecha,
            $hora,
            $horaFin,
            $numeroTurno
        ]);

        $idCita = (int)$pdo->lastInsertId();

        // Primer registro del historial de la cita.
        $historial = $pdo->prepare("
            INSERT INTO historial_citas
            (id_cita, id_usuario, estado_anterior, estado_nuevo, observaciones)
            VALUES (?, ?, NULL, 'pendiente', 'Solicitud de cita registrada')
        ");
        $historial->execute([$idCita, $estudiante]);

        $pdo->commit();

        $_SESSION['flash_citas'] = "Solicitud registrada correctamente. Número de turno: {$numeroTurno}. Estado: pendiente.";
        header('Location: citas.php');
        exit;

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $ex instanceof PDOException
            ? 'No se pudo registrar la cita. Comprueba que el horario siga disponible.'
            : $ex->getMessage();
        $docenteSeleccionado = (int)($_POST['docente'] ?? 0);
        $fechaSeleccionada = $_POST['fecha'] ?? date('Y-m-d');
    }
}

$horarios = [];

if ($docenteSeleccionado > 0 && $fechaSeleccionada) {
    $horarios = obtenerHorarios($pdo, $docenteSeleccionado, $fechaSeleccionada);
}

$misCitas = $pdo->prepare("
    SELECT c.id_cita, c.fecha, c.hora_inicio, c.hora_fin,
           c.numero_turno, c.estado,
           d.nombre AS docente,
           t.nombre AS tipo,
           a.nombre AS asignatura
    FROM citas c
    JOIN usuarios d ON d.id_usuario = c.id_docente
    JOIN tipos_cita t ON t.id_tipo = c.id_tipo
    LEFT JOIN asignaturas a ON a.id_asignatura = c.id_asignatura
    WHERE c.id_estudiante = ?
    ORDER BY c.fecha DESC, c.hora_inicio DESC
");
$misCitas->execute([$estudiante]);
$citas = $misCitas->fetchAll();

$estados = [
    'pendiente' => 'Pendiente',
    'aceptada' => 'Aceptada',
    'reprogramada' => 'Reprogramada',
    'cancelada' => 'Cancelada',
    'atendida' => 'Atendida',
    'inasistencia' => 'Inasistencia'
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Solicitar cita | UniTurnos</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f3f5f9;
    color: #263247;
}
header {
    background: #172b4d;
    color: white;
    padding: 18px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
header a { color: white; text-decoration: none; }
main { max-width: 1050px; margin: 35px auto; padding: 0 20px; }
.card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,.06);
}
h1, h2 { margin-top: 0; }
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
}
label { display: block; font-weight: bold; margin-bottom: 7px; }
input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccd3df;
    border-radius: 7px;
    background: white;
}
button {
    border: 0;
    border-radius: 7px;
    padding: 12px 20px;
    background: #2457a6;
    color: white;
    cursor: pointer;
    font-weight: bold;
}
button:hover { background: #183e7b; }
.alert {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 18px;
}
.success { background: #e5f6eb; color: #176534; }
.error { background: #fdeaea; color: #9b2525; }
table { width: 100%; border-collapse: collapse; }
th, td { text-align: left; padding: 12px 9px; border-bottom: 1px solid #e6eaf0; }
th { background: #f4f6fa; }
.estado { font-weight: bold; }
.note { color: #68758a; font-size: 14px; }
@media(max-width:650px) {
    header { padding: 16px 20px; }
    .card { padding: 18px; overflow-x: auto; }
}
</style>
</head>
<body>

<header>
    <strong>UniTurnos</strong>
    <a href="index.php">Volver al panel</a>
</header>

<main>
    <h1>Gestión de citas</h1>
    <p>Solicita asesorías, tutorías y revisiones de exámenes.</p>

    <?php if ($mensaje): ?>
        <div class="alert success"><?= e($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Solicitar una nueva cita</h2>

        <?php if (!$docentes || !$asignaturas || !$tipos): ?>
            <p>No hay docentes, asignaturas o tipos de cita disponibles.</p>
        <?php else: ?>

        



<form method="get" action="citas.php">
    <div class="grid">
        <div>
            <label for="docente">Docente</label>
            <select id="docente" name="docente" required
                    onchange="this.form.submit()">
                <?php foreach ($docentes as $d): ?>
                    <option value="<?= (int)$d['id_usuario'] ?>"
                        <?= $docenteSeleccionado === (int)$d['id_usuario'] ? 'selected' : '' ?>>
                        <?= e($d['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="fecha">Fecha</label>
            <input type="date" id="fecha" name="fecha"
                   min="<?= date('Y-m-d') ?>"
                   value="<?= e($fechaSeleccionada) ?>"
                   onchange="this.form.submit()" required>
        </div>
    </div>
</form>






        <hr>

        <form method="post" action="citas.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_citas']) ?>">
            <input type="hidden" name="docente" value="<?= $docenteSeleccionado ?>">
            <input type="hidden" name="fecha" value="<?= e($fechaSeleccionada) ?>">

            <div class="grid">
                <div>
                    <label for="tipo">Tipo de cita</label>
                    <select name="tipo" id="tipo" required>
                        <option value="">Selecciona el tipo</option>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= (int)$t['id_tipo'] ?>"><?= e($t['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="asignatura">Asignatura</label>
                    <select name="asignatura" id="asignatura" required>
                        <option value="">Selecciona la asignatura</option>
                        <?php foreach ($asignaturas as $a): ?>
                            <option value="<?= (int)$a['id_asignatura'] ?>">
                                <?= e($a['codigo'] . ' - ' . $a['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="hora">Horario disponible</label>
                    <select name="hora" id="hora" required>
                        <option value="">Selecciona un horario</option>
                        <?php foreach ($horarios as $h): ?>
                            <option value="<?= e($h['inicio']) ?>">
                                <?= e(substr($h['inicio'], 0, 5) . ' - ' . substr($h['fin'], 0, 5)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if (!$horarios): ?>
                <p class="note">No hay horarios disponibles para la fecha seleccionada. Consulta otro día de lunes a viernes.</p>
            <?php else: ?>
                <p class="note">Los horarios se muestran según la disponibilidad registrada del docente.</p>
                <button type="submit">Enviar solicitud de cita</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Mis citas</h2>

        <?php if (!$citas): ?>
            <p>Todavía no tienes citas registradas.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Horario</th>
                        <th>Docente</th>
                        <th>Asignatura</th>
                        <th>Tipo</th>
                        <th>Turno</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($citas as $c): ?>
                    <tr>
                        <td><?= e($c['fecha']) ?></td>
                        <td><?= e(substr($c['hora_inicio'], 0, 5) . ' - ' . substr($c['hora_fin'], 0, 5)) ?></td>
                        <td><?= e($c['docente']) ?></td>
                        <td><?= e($c['asignatura'] ?? 'No especificada') ?></td>
                        <td><?= e($c['tipo']) ?></td>
                        <td><?= (int)$c['numero_turno'] ?></td>
                        <td class="estado"><?= e($estados[$c['estado']] ?? $c['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
