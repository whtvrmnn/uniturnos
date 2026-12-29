<?php
session_start();

require_once '/etc/uniturnos/database.php';

if (!isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}

if ($_SESSION['usuario']['rol'] !== 'Administrador') {
    http_response_code(403);
    exit('Acceso denegado.');
}

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje = '';
$error = '';



if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'La solicitud no es válida. Recarga la página.';
    } else {
        $accion = $_POST['accion'] ?? 'registrar';

        try {
            if ($accion === 'registrar') {
                $nombre = trim($_POST['nombre'] ?? '');
                $correo = trim($_POST['correo'] ?? '');
                $password = $_POST['password'] ?? '';
                $id_rol = filter_input(INPUT_POST, 'id_rol', FILTER_VALIDATE_INT);

                if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Introduce un nombre y un correo válido.');
                }

                if (strlen($password) < 8) {
                    throw new RuntimeException('La contraseña debe tener al menos 8 caracteres.');
                }

                if (!$id_rol) {
                    throw new RuntimeException('Selecciona un rol válido.');
                }

                $consulta = $pdo->prepare('SELECT id_rol FROM roles WHERE id_rol = ?');
                $consulta->execute([$id_rol]);

                if (!$consulta->fetch()) {
                    throw new RuntimeException('El rol seleccionado no existe.');
                }

                $consulta = $pdo->prepare(
                    'INSERT INTO usuarios
                    (nombre, correo, password_hash, id_rol, activo)
                    VALUES (?, ?, ?, ?, 1)'
                );

                $consulta->execute([
                    $nombre,
                    $correo,
                    password_hash($password, PASSWORD_DEFAULT),
                    $id_rol
                ]);

                $mensaje = 'Usuario registrado correctamente.';

            } elseif ($accion === 'actualizar') {
                $id_usuario = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
                $nombre = trim($_POST['nombre'] ?? '');
                $correo = trim($_POST['correo'] ?? '');
                $password = $_POST['password'] ?? '';
                $id_rol = filter_input(INPUT_POST, 'id_rol', FILTER_VALIDATE_INT);

                if (!$id_usuario || $nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Los datos del usuario no son válidos.');
                }

                if (!$id_rol) {
                    throw new RuntimeException('Selecciona un rol válido.');
                }

                if ($password !== '' && strlen($password) < 8) {
                    throw new RuntimeException('La nueva contraseña debe tener al menos 8 caracteres.');
                }

                $consulta = $pdo->prepare('SELECT id_rol FROM roles WHERE id_rol = ?');
                $consulta->execute([$id_rol]);

                if (!$consulta->fetch()) {
                    throw new RuntimeException('El rol seleccionado no existe.');
                }

                if ($password !== '') {
                    $consulta = $pdo->prepare(
                        'UPDATE usuarios
                         SET nombre = ?, correo = ?, id_rol = ?, password_hash = ?
                         WHERE id_usuario = ?'
                    );

                    $consulta->execute([
                        $nombre,
                        $correo,
                        $id_rol,
                        password_hash($password, PASSWORD_DEFAULT),
                        $id_usuario
                    ]);
                } else {
                    $consulta = $pdo->prepare(
                        'UPDATE usuarios
                         SET nombre = ?, correo = ?, id_rol = ?
                         WHERE id_usuario = ?'
                    );

                    $consulta->execute([
                        $nombre,
                        $correo,
                        $id_rol,
                        $id_usuario
                    ]);
                }

                $mensaje = 'Usuario actualizado correctamente.';

            } elseif ($accion === 'cambiar_estado') {
                $id_usuario = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
                $activo = filter_input(INPUT_POST, 'activo', FILTER_VALIDATE_INT);

                if (!$id_usuario || !in_array($activo, [0, 1], true)) {
                    throw new RuntimeException('La solicitud de cambio de estado no es válida.');
                }

                if ($id_usuario === (int) $_SESSION['usuario']['id'] && $activo === 0) {
                    throw new RuntimeException('No puedes desactivar tu propia cuenta.');
                }

                $consulta = $pdo->prepare(
                    'UPDATE usuarios SET activo = ? WHERE id_usuario = ?'
                );
                $consulta->execute([$activo, $id_usuario]);

                $mensaje = $activo
                    ? 'Usuario activado correctamente.'
                    : 'Usuario desactivado correctamente.';

            } else {
                throw new RuntimeException('Acción no reconocida.');
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (RuntimeException $e) {
            $error = $e->getMessage();

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'Ese correo ya está registrado.';
            } else {
                error_log('Error en gestión de usuarios: ' . $e->getMessage());
                $error = 'No fue posible completar la operación.';
            }
        }
    }
}



$roles = $pdo->query(
    'SELECT id_rol, nombre FROM roles ORDER BY id_rol'
)->fetchAll();

$usuarios = $pdo->query(
    'SELECT u.id_usuario, u.nombre, u.correo, u.activo, r.nombre AS rol
     FROM usuarios u
     INNER JOIN roles r ON u.id_rol = r.id_rol
     ORDER BY u.id_usuario DESC'
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de usuarios | UniTurnos</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f3f6fb;
            color: #263247;
            font-family: Arial, sans-serif;
        }

        .contenedor {
            max-width: 1100px;
            margin: auto;
        }

        .encabezado {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .panel {
            background: white;
            padding: 25px;
            margin-bottom: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        h1, h2 {
            margin-top: 0;
        }

        label {
            display: block;
            margin: 15px 0 6px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccd4e0;
            border-radius: 7px;
            font-size: 15px;
        }

        button, .enlace {
            display: inline-block;
            padding: 11px 17px;
            border: 0;
            border-radius: 7px;
            background: #2457a7;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        button {
            margin-top: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #e3e8ef;
            text-align: left;
        }

        th {
            background: #f3f6fb;
        }

        .mensaje {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 7px;
            background: #e4f5e9;
            color: #176333;
        }

        .error {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 7px;
            background: #fde8e8;
            color: #a52222;
        }

        .estado {
            font-weight: bold;
        }

        @media (max-width: 700px) {
            body {
                padding: 15px;
            }

            .encabezado {
                align-items: flex-start;
                flex-direction: column;
            }

            .tabla {
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>

<div class="contenedor">

    <div class="encabezado">
        <div>
            <h1>Gestión de usuarios</h1>
            <p>Administración de las cuentas de UniTurnos.</p>
        </div>

        <a class="enlace" href="index.php">Volver al panel</a>
    </div>

    <section class="panel">
        <h2>Registrar usuario</h2>

        <?php if ($mensaje): ?>
            <div class="mensaje"><?= e($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <label for="nombre">Nombre completo</label>
            <input
                type="text"
                id="nombre"
                name="nombre"
                required
            >

            <label for="correo">Correo electrónico</label>
            <input
                type="email"
                id="correo"
                name="correo"
                required
            >

            <label for="password">Contraseña</label>
            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                required
            >

            <label for="id_rol">Rol</label>
            <select id="id_rol" name="id_rol" required>
                <option value="">Selecciona un rol</option>

                <?php foreach ($roles as $rol): ?>
                    <option value="<?= e($rol['id_rol']) ?>">
                        <?= e($rol['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Registrar usuario</button>
        </form>
    </section>

    <section class="panel">
        <h2>Usuarios registrados</h2>

        <div class="tabla">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>Correo</th>
                        <th>Rol</th>
                        <th>Estado</th>
			<th>Acciones</th>
                    </tr>
                </thead>

                <tbody>


<?php foreach ($usuarios as $usuario): ?>
    <tr>
        <td><?= e($usuario['id_usuario']) ?></td>
        <td><?= e($usuario['nombre']) ?></td>
        <td><?= e($usuario['correo']) ?></td>
        <td><?= e($usuario['rol']) ?></td>
        <td class="estado">
            <?= $usuario['activo'] ? 'Activo' : 'Inactivo' ?>
        </td>
        <td>
            <details>
                <summary>Editar</summary>

                <form method="POST">
                    <input type="hidden" name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="accion" value="actualizar">
                    <input type="hidden" name="id_usuario"
                           value="<?= e($usuario['id_usuario']) ?>">

                    <label>Nombre</label>
                    <input type="text" name="nombre"
                           value="<?= e($usuario['nombre']) ?>" required>

                    <label>Correo</label>
                    <input type="email" name="correo"
                           value="<?= e($usuario['correo']) ?>" required>

                    <label>Rol</label>
                    <select name="id_rol" required>
                        <?php foreach ($roles as $rol): ?>
                            <option value="<?= e($rol['id_rol']) ?>"
                                <?= $usuario['rol'] === $rol['nombre'] ? 'selected' : '' ?>>
                                <?= e($rol['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label>Nueva contraseña (opcional)</label>
                    <input type="password" name="password"
                           minlength="8"
                           placeholder="Dejar vacía para conservarla">

                    <button type="submit">Guardar cambios</button>
                </form>
            </details>

            <form method="POST">
                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="accion" value="cambiar_estado">
                <input type="hidden" name="id_usuario"
                       value="<?= e($usuario['id_usuario']) ?>">
                <input type="hidden" name="activo"
                       value="<?= $usuario['activo'] ? '0' : '1' ?>">

                <button type="submit">
                    <?= $usuario['activo'] ? 'Desactivar' : 'Activar' ?>
                </button>
            </form>
        </td>
    </tr>
<?php endforeach; ?>


                    <?php if (!$usuarios): ?>
                        <tr>
                           <td colspan="6">No hay usuarios registrados.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</div>

</body>
</html>
