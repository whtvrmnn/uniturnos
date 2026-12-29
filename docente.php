<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('America/Santo_Domingo');

require_once '/etc/uniturnos/database.php';

if (!isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}

$usuario = $_SESSION['usuario'];

if (($usuario['rol'] ?? '') !== 'Docente') {
    http_response_code(403);
    exit('Acceso denegado. Este módulo es exclusivo para docentes.');
}

$idDocente = (int) $usuario['id'];

if (empty($_SESSION['csrf_docente'])) {
    $_SESSION['csrf_docente'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_docente'];
$mensaje = '';
$error = '';

$transiciones = [
    'pendiente' => ['aceptada', 'cancelada'],
    'aceptada' => ['atendida', 'inasistencia', 'cancelada'],
    'reprogramada' => ['aceptada', 'cancelada'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';

    if (!is_string($token) || !hash_equals($csrf, $token)) {
        $error = 'La sesión del formulario ha caducado. Recarga la página.';
    } else {
        $idCita = filter_input(INPUT_POST, 'id_cita', FILTER_VALIDATE_INT);
        $nuevoEstado = $_POST['estado'] ?? '';
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        if (!$idCita || !is_string($nuevoEstado)) {
            $error = 'Los datos enviados no son válidos.';
        } else {
            try {
                $pdo->beginTransaction();

                $consulta = $pdo->prepare(
                    "SELECT id_cita, id_estudiante, estado
                     FROM citas
                     WHERE id_cita = :id_cita
                       AND id_docente = :id_docente
                     FOR UPDATE"
                );

                $consulta->execute([
                    ':id_cita' => $idCita,
                    ':id_docente' => $idDocente,
                ]);

                $cita = $consulta->fetch(PDO::FETCH_ASSOC);

                if (!$cita) {
                    throw new RuntimeException('La cita no existe o no pertenece a tu cuenta.');
                }

                $estadoAnterior = $cita['estado'];

                if (
                    !isset($transiciones[$estadoAnterior]) ||
                    !in_array($nuevoEstado, $transiciones[$estadoAnterior], true)
                ) {
                    throw new RuntimeException('No está permitido realizar ese cambio de estado.');
                }

                $actualizar = $pdo->prepare(
                    "UPDATE citas
                     SET estado = :estado
                     WHERE id_cita = :id_cita
                       AND id_docente = :id_docente"
                );

                $actualizar->execute([
                    ':estado' => $nuevoEstado,
                    ':id_cita' => $idCita,
                    ':id_docente' => $idDocente,
                ]);

                $historial = $pdo->prepare(
                    "INSERT INTO historial_citas
                     (id_cita, id_usuario, estado_anterior, estado_nuevo, observaciones)
                     VALUES (:id_cita, :id_usuario, :anterior, :nuevo, :observaciones)"
                );

                $historial->execute([
                    ':id_cita' => $idCita,
                    ':id_usuario' => $idDocente,
                    ':anterior' => $estadoAnterior,
                    ':nuevo' => $nuevoEstado,
                    ':observaciones' => $observaciones !== '' ? $observaciones : null,
                ]);

                $notificacion = $pdo->prepare(
                    "INSERT INTO notificaciones (id_usuario, id_cita, mensaje)
                     VALUES (:id_usuario, :id_cita, :mensaje)"
                );

                $notificacion->execute([
                    ':id_usuario' => $cita['id_estudiante'],
                    ':id_cita' => $idCita,
                    ':mensaje' => "El estado de tu cita #{$idCita} cambió de {$estadoAnterior} a {$nuevoEstado}.",
                ]);

                $pdo->commit();
                $mensaje = "La cita #{$idCita} fue actualizada correctamente.";
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'No se pudo actualizar la cita. Verifica la conexión e inténtalo nuevamente.';
            }
        }
    }
}

$consulta = $pdo->prepare(
    "SELECT
        c.id_cita,
        c.fecha,
        c.hora_inicio,
        c.hora_fin,
        c.estado,
        c.observaciones,
        e.nombre AS estudiante,
        e.correo AS correo_estudiante,
        t.nombre AS tipo_cita,
        a.nombre AS asignatura
     FROM citas c
     INNER JOIN usuarios e ON e.id_usuario = c.id_estudiante
     LEFT JOIN tipos_cita t ON t.id_tipo = c.id_tipo
     LEFT JOIN asignaturas a ON a.id_asignatura = c.id_asignatura
     WHERE c.id_docente = :id_docente
     ORDER BY c.fecha DESC, c.hora_inicio DESC"
);

$consulta->execute([':id_docente' => $idDocente]);
$citas = $consulta->fetchAll(PDO::FETCH_ASSOC);

function escapar($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel docente | UniTurnos</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 25px;
            background: #f3f5f9;
            color: #202938;
            font-family: Arial, sans-serif;
        }
        .contenedor {
            max-width: 1150px;
            margin: auto;
        }
        .encabezado {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }
        h1 { margin-bottom: 5px; }
        .subtitulo { color: #687386; }
        .boton {
            display: inline-block;
            padding: 10px 15px;
            border: 0;
            border-radius: 7px;
            background: #2457a7;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }
        .tarjeta {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 18px;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }
        .aviso {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }
        .correcto { background: #d9f5e3; color: #176536; }
        .incorrecto { background: #fde2e2; color: #992626; }
        .tabla-contenedor { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e9ef;
            vertical-align: top;
        }
        th { background: #f7f8fa; }
        .estado {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #e8edf5;
            font-size: 12px;
        }
        form { min-width: 190px; }
        select, textarea {
            width: 100%;
            padding: 8px;
            margin-bottom: 8px;
            border: 1px solid #ccd3df;
            border-radius: 6px;
            font: inherit;
        }
        textarea { resize: vertical; }
        .sin-citas {
            padding: 25px;
            text-align: center;
            color: #687386;
        }
    </style>
</head>
<body>
<div class="contenedor">
    <header class="encabezado">
        <div>
            <h1>Panel docente</h1>
            <div class="subtitulo">
                Bienvenido/a, <?= escapar($usuario['nombre']) ?>.
                Aquí puedes administrar tus citas.
            </div>
        </div>

        
<a class="boton" href="disponibilidad.php">Gestionar disponibilidad</a>
<a class="boton" href="index.php">Volver al inicio</a>


    </header>

    <?php if ($mensaje): ?>
        <div class="aviso correcto"><?= escapar($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="aviso incorrecto"><?= escapar($error) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
        <h2>Mis citas</h2>
        <p>Total de citas registradas: <strong><?= count($citas) ?></strong></p>

        <?php if (!$citas): ?>
            <div class="sin-citas">Todavía no tienes citas registradas.</div>
        <?php else: ?>
            <div class="tabla-contenedor">
                <table>
                    <thead>
                    <tr>
                        <th>Estudiante</th>
                        <th>Fecha y horario</th>
                        <th>Tipo</th>
                        <th>Asignatura</th>
                        <th>Estado</th>
                        <th>Actualizar estado</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($citas as $cita): ?>
                        <tr>
                            <td>
                                <strong><?= escapar($cita['estudiante']) ?></strong><br>
                                <small><?= escapar($cita['correo_estudiante']) ?></small>
                            </td>
                            <td>
                                <?= escapar($cita['fecha']) ?><br>
                                <?= escapar(substr($cita['hora_inicio'], 0, 5)) ?>
                                -
                                <?= escapar(substr($cita['hora_fin'], 0, 5)) ?>
                            </td>
                            <td><?= escapar($cita['tipo_cita'] ?? 'No especificado') ?></td>
                            <td><?= escapar($cita['asignatura'] ?? 'No especificada') ?></td>
                            <td>
                                <span class="estado"><?= escapar($cita['estado']) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($transiciones[$cita['estado']])): ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf" value="<?= escapar($csrf) ?>">
                                        <input type="hidden" name="id_cita" value="<?= (int) $cita['id_cita'] ?>">

                                        <select name="estado" required>
                                            <option value="">Seleccionar estado</option>
                                            <?php foreach ($transiciones[$cita['estado']] as $estado): ?>
                                                <option value="<?= escapar($estado) ?>">
                                                    <?= escapar(ucfirst($estado)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <textarea name="observaciones" rows="2"
                                            placeholder="Observaciones (opcional)"></textarea>

                                        <button class="boton" type="submit">
                                            Guardar cambio
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="subtitulo">Sin acciones disponibles</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <p class="subtitulo">
        UniTurnos - Gestión de turnos y citas
    </p>
</div>
</body>
</html>
