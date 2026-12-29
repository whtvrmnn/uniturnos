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

if (empty($_SESSION['csrf_disponibilidad'])) {
    $_SESSION['csrf_disponibilidad'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_disponibilidad'];
$mensaje = '';
$error = '';

$dias = [
    1 => 'Lunes',
    2 => 'Martes',
    3 => 'Miércoles',
    4 => 'Jueves',
    5 => 'Viernes',
    6 => 'Sábado',
    7 => 'Domingo'
];

function escapar($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';

    try {
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            throw new RuntimeException('La sesión del formulario ha caducado. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';

        if (!in_array($accion, ['agregar', 'actualizar', 'activar'], true)) {
            throw new RuntimeException('Acción no válida.');
        }

        $pdo->beginTransaction();

        if ($accion === 'agregar' || $accion === 'actualizar') {
            $id = (int) ($_POST['id_disponibilidad'] ?? 0);
            $dia = filter_var($_POST['dia_semana'] ?? null, FILTER_VALIDATE_INT);
            $horaInicio = $_POST['hora_inicio'] ?? '';
            $horaFin = $_POST['hora_fin'] ?? '';
            $duracion = filter_var($_POST['duracion_minutos'] ?? null, FILTER_VALIDATE_INT);

            if (
                !$dia || !isset($dias[$dia]) ||
                !is_string($horaInicio) ||
                !is_string($horaFin) ||
                !preg_match('/^\d{2}:\d{2}$/', $horaInicio) ||
                !preg_match('/^\d{2}:\d{2}$/', $horaFin) ||
                !$duracion || !in_array($duracion, [15, 20, 30, 45, 60], true)
            ) {
                throw new RuntimeException('Verifica los datos del horario.');
            }

            if ($horaInicio >= $horaFin) {
                throw new RuntimeException('La hora de finalización debe ser posterior a la hora de inicio.');
            }

            if ($accion === 'actualizar') {
                $propio = $pdo->prepare(
                    "SELECT *
                     FROM disponibilidad
                     WHERE id_disponibilidad = ?
                       AND id_docente = ?
                     FOR UPDATE"
                );
                $propio->execute([$id, $idDocente]);
                $actual = $propio->fetch(PDO::FETCH_ASSOC);

                if (!$actual) {
                    throw new RuntimeException('El horario no existe o no pertenece a tu cuenta.');
                }

                // Evitar que un cambio invalide citas futuras ya registradas.
                $citas = $pdo->prepare(
                    "SELECT c.hora_inicio, c.hora_fin
                     FROM citas c
                     WHERE c.id_docente = ?
                       AND c.fecha >= CURDATE()
                       AND WEEKDAY(c.fecha) + 1 = ?
                       AND c.estado <> 'cancelada'
                       AND c.hora_inicio < ?
                       AND c.hora_fin > ?
                     FOR UPDATE"
                );

                $citas->execute([
                    $idDocente,
                    (int) $actual['dia_semana'],
                    $actual['hora_fin'],
                    $actual['hora_inicio']
                ]);

                foreach ($citas->fetchAll(PDO::FETCH_ASSOC) as $cita) {
                    if (
                        (int) $dia !== (int) $actual['dia_semana'] ||
                        $cita['hora_inicio'] < $horaInicio . ':00' ||
                        $cita['hora_fin'] > $horaFin . ':00'
                    ) {
                        throw new RuntimeException(
                            'No puedes modificar este horario porque afectaría una cita futura registrada.'
                        );
                    }
                }
            }

            // Evitar horarios superpuestos del mismo docente y día.
            $solapado = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM disponibilidad
                 WHERE id_docente = ?
                   AND dia_semana = ?
                   AND activo = 1
                   AND hora_inicio < ?
                   AND hora_fin > ?
                   AND id_disponibilidad <> ?"
            );

            $solapado->execute([
                $idDocente,
                $dia,
                $horaFin . ':00',
                $horaInicio . ':00',
                $accion === 'actualizar' ? $id : 0
            ]);

            if ((int) $solapado->fetchColumn() > 0) {
                throw new RuntimeException('Este horario se superpone con otra disponibilidad registrada.');
            }

            if ($accion === 'agregar') {
                $insertar = $pdo->prepare(
                    "INSERT INTO disponibilidad
                     (id_docente, dia_semana, hora_inicio, hora_fin, duracion_minutos, activo)
                     VALUES (?, ?, ?, ?, ?, 1)"
                );

                $insertar->execute([
                    $idDocente,
                    $dia,
                    $horaInicio,
                    $horaFin,
                    $duracion
                ]);

                $mensaje = 'Horario agregado correctamente.';
            } else {
                $actualizar = $pdo->prepare(
                    "UPDATE disponibilidad
                     SET dia_semana = ?,
                         hora_inicio = ?,
                         hora_fin = ?,
                         duracion_minutos = ?
                     WHERE id_disponibilidad = ?
                       AND id_docente = ?"
                );

                $actualizar->execute([
                    $dia,
                    $horaInicio,
                    $horaFin,
                    $duracion,
                    $id,
                    $idDocente
                ]);

                $mensaje = 'Horario actualizado correctamente.';
            }
        }

        if ($accion === 'activar') {
            $id = filter_var($_POST['id_disponibilidad'] ?? null, FILTER_VALIDATE_INT);
            $nuevoActivo = filter_var($_POST['activo'] ?? null, FILTER_VALIDATE_INT);

            if (!$id || !in_array($nuevoActivo, [0, 1], true)) {
                throw new RuntimeException('Datos de activación no válidos.');
            }

            $consulta = $pdo->prepare(
                "SELECT *
                 FROM disponibilidad
                 WHERE id_disponibilidad = ?
                   AND id_docente = ?
                 FOR UPDATE"
            );

            $consulta->execute([$id, $idDocente]);
            $horario = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$horario) {
                throw new RuntimeException('El horario no existe o no pertenece a tu cuenta.');
            }

            if ($nuevoActivo === 0) {
                $citas = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM citas
                     WHERE id_docente = ?
                       AND fecha >= CURDATE()
                       AND WEEKDAY(fecha) + 1 = ?
                       AND estado <> 'cancelada'
                       AND hora_inicio < ?
                       AND hora_fin > ?"
                );

                $citas->execute([
                    $idDocente,
                    $horario['dia_semana'],
                    $horario['hora_fin'],
                    $horario['hora_inicio']
                ]);

                if ((int) $citas->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'No puedes desactivar este horario porque tiene citas futuras registradas.'
                    );
                }
            }

            if ($nuevoActivo === 1) {
                $solapado = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM disponibilidad
                     WHERE id_docente = ?
                       AND dia_semana = ?
                       AND activo = 1
                       AND hora_inicio < ?
                       AND hora_fin > ?
                       AND id_disponibilidad <> ?"
                );

                $solapado->execute([
                    $idDocente,
                    $horario['dia_semana'],
                    $horario['hora_fin'],
                    $horario['hora_inicio'],
                    $id
                ]);

                if ((int) $solapado->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'No puedes activar este horario porque se superpone con otro.'
                    );
                }
            }

            $cambiar = $pdo->prepare(
                "UPDATE disponibilidad
                 SET activo = ?
                 WHERE id_disponibilidad = ?
                   AND id_docente = ?"
            );

            $cambiar->execute([$nuevoActivo, $id, $idDocente]);

            $mensaje = $nuevoActivo === 1
                ? 'Disponibilidad activada correctamente.'
                : 'Disponibilidad desactivada correctamente.';
        }

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'No se pudo completar la operación. Verifica la conexión e inténtalo nuevamente.';
    }
}

$consulta = $pdo->prepare(
    "SELECT *
     FROM disponibilidad
     WHERE id_docente = ?
     ORDER BY dia_semana, hora_inicio"
);

$consulta->execute([$idDocente]);
$horarios = $consulta->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi disponibilidad | UniTurnos</title>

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
            max-width: 1100px;
            margin: auto;
        }

        .tarjeta {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }

        .encabezado {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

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

        .secundario { background: #687386; }
        .peligro { background: #a52c2c; }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }

        label {
            display: block;
            margin-bottom: 6px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccd3df;
            border-radius: 6px;
            font: inherit;
        }

        .campo { margin-bottom: 15px; }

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
            min-width: 650px;
        }

        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e9ef;
        }

        th { background: #f7f8fa; }

        .estado {
            padding: 5px 9px;
            border-radius: 20px;
            background: #d9f5e3;
            color: #176536;
            font-size: 12px;
        }

        .inactivo {
            background: #fde2e2;
            color: #992626;
        }

        .acciones form { margin-bottom: 8px; }

        @media (max-width: 600px) {
            body { padding: 12px; }
        }


.lista-horarios {
    display: grid;
    gap: 14px;
}

.horario-card {
    border: 1px solid #e5e9ef;
    border-radius: 10px;
    padding: 18px;
    background: #fff;
}

.horario-resumen {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.horario-info {
    display: flex;
    align-items: center;
    gap: 24px;
    flex-wrap: wrap;
}

.horario-info strong {
    color: #263445;
}

.horario-acciones {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.boton-editar {
    display: inline-block;
    padding: 9px 16px;
    border-radius: 6px;
    background: #2459a6;
    color: white;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
}

.edicion-horario {
    margin-top: 18px;
    padding-top: 18px;
    border-top: 1px solid #e5e9ef;
}

.edicion-horario summary {
    list-style: none;
}

.edicion-horario summary::-webkit-details-marker {
    display: none;
}

.edicion-horario[open] > summary {
    display: none;
}

.botones-edicion {
    display: flex;
    gap: 10px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.boton-cancelar {
    padding: 9px 16px;
    border-radius: 6px;
    background: #e9edf2;
    color: #344054;
    cursor: pointer;
    border: none;
}

@media (max-width: 600px) {
    .horario-resumen {
        align-items: flex-start;
        flex-direction: column;
    }

    .horario-info {
        gap: 12px;
    }
}



    </style>
</head>

<body>
<div class="contenedor">

    <header class="encabezado">
        <div>
            <h1>Mi disponibilidad</h1>
            <p class="subtitulo">
                Administra los días y horarios en los que puedes atender estudiantes.
            </p>
        </div>

        <a href="docente.php" class="boton secundario">Volver al panel docente</a>
    </header>

    <?php if ($mensaje): ?>
        <div class="aviso correcto"><?= escapar($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="aviso incorrecto"><?= escapar($error) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
        <h2>Agregar disponibilidad</h2>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= escapar($csrf) ?>">
            <input type="hidden" name="accion" value="agregar">

            <div class="grid">
                <div class="campo">
                    <label for="dia_semana">Día de la semana</label>
                    <select name="dia_semana" id="dia_semana" required>
                        <?php foreach ($dias as $numero => $nombre): ?>
                            <option value="<?= $numero ?>"><?= escapar($nombre) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo">
                    <label for="hora_inicio">Hora de inicio</label>
                    <input type="time" name="hora_inicio" id="hora_inicio" required>
                </div>

                <div class="campo">
                    <label for="hora_fin">Hora de finalización</label>
                    <input type="time" name="hora_fin" id="hora_fin" required>
                </div>

                <div class="campo">
                    <label for="duracion_minutos">Duración del turno</label>
                    <select name="duracion_minutos" id="duracion_minutos" required>
                        <option value="15">15 minutos</option>
                        <option value="20">20 minutos</option>
                        <option value="30" selected>30 minutos</option>
                        <option value="45">45 minutos</option>
                        <option value="60">60 minutos</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="boton">Agregar horario</button>
        </form>
    </section>

    



<section class="tarjeta">
    <h2>Mis horarios registrados</h2>

    <?php if (!$horarios): ?>
        <p class="subtitulo">Todavía no tienes horarios registrados.</p>
    <?php else: ?>

        <div class="lista-horarios">

            <?php foreach ($horarios as $horario): ?>

                <article class="horario-card">

                    <div class="horario-resumen">

                        <div class="horario-info">

                            <strong>
                                <?= escapar($dias[(int)$horario['dia_semana']] ?? 'Desconocido') ?>
                            </strong>

                            <span>
                                <?= escapar(substr($horario['hora_inicio'], 0, 5)) ?>
                                -
                                <?= escapar(substr($horario['hora_fin'], 0, 5)) ?>
                            </span>

                            <span>
                                <?= (int)$horario['duracion_minutos'] ?> minutos
                            </span>

                            <span class="estado <?= $horario['activo'] ? '' : 'inactivo' ?>">
                                <?= $horario['activo'] ? 'Activo' : 'Inactivo' ?>
                            </span>

                        </div>

                        <div class="horario-acciones">

                            <details class="edicion-horario">

                                <summary class="boton-editar">
                                    Editar
                                </summary>

                                <form method="POST">

                                    <input type="hidden" name="csrf"
                                           value="<?= escapar($csrf) ?>">

                                    <input type="hidden" name="accion"
                                           value="actualizar">

                                    <input type="hidden" name="id_disponibilidad"
                                           value="<?= (int)$horario['id_disponibilidad'] ?>">

                                    <div class="campo">
                                        <label>Día de la semana</label>

                                        <select name="dia_semana" required>
                                            <?php foreach ($dias as $numero => $nombre): ?>
                                                <option value="<?= $numero ?>"
                                                    <?= (int)$horario['dia_semana'] === $numero ? 'selected' : '' ?>>
                                                    <?= escapar($nombre) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="grid">

                                        <div class="campo">
                                            <label>Hora de inicio</label>

                                            <input type="time"
                                                   name="hora_inicio"
                                                   value="<?= escapar(substr($horario['hora_inicio'], 0, 5)) ?>"
                                                   required>
                                        </div>

                                        <div class="campo">
                                            <label>Hora de finalización</label>

                                            <input type="time"
                                                   name="hora_fin"
                                                   value="<?= escapar(substr($horario['hora_fin'], 0, 5)) ?>"
                                                   required>
                                        </div>

                                    </div>

                                    <div class="campo">
                                        <label>Duración del turno</label>

                                        <select name="duracion_minutos" required>
                                            <?php foreach ([15, 20, 30, 45, 60] as $minutos): ?>
                                                <option value="<?= $minutos ?>"
                                                    <?= (int)$horario['duracion_minutos'] === $minutos ? 'selected' : '' ?>>
                                                    <?= $minutos ?> minutos
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="botones-edicion">

                                        <button type="submit" class="boton">
                                            Guardar cambios
                                        </button>

                                        <button type="button"
                                                class="boton-cancelar"
                                                onclick="this.closest('details').open = false">
                                            Cancelar
                                        </button>

                                    </div>

                                </form>

                            </details>

                            <form method="POST">

                                <input type="hidden" name="csrf"
                                       value="<?= escapar($csrf) ?>">

                                <input type="hidden" name="accion"
                                       value="activar">

                                <input type="hidden" name="id_disponibilidad"
                                       value="<?= (int)$horario['id_disponibilidad'] ?>">

                                <input type="hidden" name="activo"
                                       value="<?= $horario['activo'] ? 0 : 1 ?>">

                                <button type="submit"
                                        class="boton <?= $horario['activo'] ? 'peligro' : 'secundario' ?>">
                                    <?= $horario['activo'] ? 'Desactivar' : 'Activar' ?>
                                </button>

                            </form>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>




    <p class="subtitulo">UniTurnos - Gestión de turnos y citas</p>

</div>
</body>
</html>
