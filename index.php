
<?php
session_start();

require_once '/etc/uniturnos/database.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$error = '';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'La sesión expiró. Recarga la página.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT u.*, r.nombre AS rol
             FROM usuarios u
             JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.correo = ? AND u.activo = 1
             LIMIT 1"
        );

        $stmt->execute([trim($_POST['correo'] ?? '')]);
        $user = $stmt->fetch();

        if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            session_regenerate_id(true);

            $_SESSION['usuario'] = [
                'id' => $user['id_usuario'],
                'nombre' => $user['nombre'],
                'correo' => $user['correo'],
                'rol' => $user['rol']
            ];

            header('Location: index.php');
            exit;
        }

        $error = 'Correo o contraseña incorrectos.';
    }
}

$user = $_SESSION['usuario'] ?? null;
$stats = [];
$records = [];
$notifications = [];

if ($user) {
    $id = (int)$user['id'];

    $stats['usuarios'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM usuarios WHERE activo = 1"
    )->fetchColumn();

    if ($user['rol'] === 'Administrador') {
        $stats['citas'] = (int)$pdo->query(
            "SELECT COUNT(*) FROM citas"
        )->fetchColumn();

        $stats['pendientes'] = (int)$pdo->query(
            "SELECT COUNT(*) FROM citas WHERE estado = 'pendiente'"
        )->fetchColumn();

        $sql = "SELECT c.*, e.nombre AS estudiante,
                       d.nombre AS docente, t.nombre AS tipo
                FROM citas c
                JOIN usuarios e ON e.id_usuario = c.id_estudiante
                JOIN usuarios d ON d.id_usuario = c.id_docente
                JOIN tipos_cita t ON t.id_tipo = c.id_tipo
                ORDER BY c.fecha DESC, c.hora_inicio DESC
                LIMIT 10";

        $records = $pdo->query($sql)->fetchAll();

    } else {
        $field = $user['rol'] === 'Docente'
            ? 'c.id_docente'
            : 'c.id_estudiante';

        $stmt = $pdo->prepare(
            "SELECT c.*, e.nombre AS estudiante,
                    d.nombre AS docente, t.nombre AS tipo
             FROM citas c
             JOIN usuarios e ON e.id_usuario = c.id_estudiante
             JOIN usuarios d ON d.id_usuario = c.id_docente
             JOIN tipos_cita t ON t.id_tipo = c.id_tipo
             WHERE $field = ?
             ORDER BY c.fecha DESC, c.hora_inicio DESC
             LIMIT 20"
        );

        $stmt->execute([$id]);
        $records = $stmt->fetchAll();

        $stats['citas'] = count($records);
        $stats['pendientes'] = count(array_filter(
            $records,
            fn($c) => $c['estado'] === 'pendiente'
        ));
    }

    $stmt = $pdo->prepare(
        "SELECT mensaje, fecha_envio, leida
         FROM notificaciones
         WHERE id_usuario = ?
         ORDER BY fecha_envio DESC LIMIT 5"
    );

    $stmt->execute([$id]);
    $notifications = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>UniTurnos | Gestión de citas académicas</title>

<style>
:root {
    --navy: #172554;
    --blue: #3156a3;
    --bg: #f3f6fc;
    --white: #fff;
    --text: #26344a;
    --muted: #748198;
    --border: #e5eaf2;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: Arial, sans-serif;
}

.login-page {
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 24px;
}

.login-card {
    background: white;
    width: 100%;
    max-width: 420px;
    padding: 38px;
    border-radius: 16px;
    box-shadow: 0 12px 45px #17255416;
}

.brand {
    color: var(--navy);
    font-size: 29px;
    font-weight: bold;
    margin-bottom: 8px;
}

.subtitle {
    color: var(--muted);
    margin-bottom: 28px;
}

label {
    display: block;
    margin: 17px 0 7px;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 15px;
}

button {
    border: 0;
    background: var(--blue);
    color: white;
    padding: 13px 18px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

.login-card button {
    width: 100%;
    margin-top: 24px;
}

.error {
    background: #fff0f0;
    color: #a52626;
    padding: 12px;
    border-radius: 8px;
    font-size: 14px;
}

.topbar {
    background: var(--navy);
    color: white;
    padding: 19px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.topbar strong {
    font-size: 23px;
}

.topbar a {
    color: white;
    text-decoration: none;
}

.topbar a:hover {
    text-decoration: underline;
}

.topbar-links {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.container {
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 22px;
}

.welcome {
    margin-bottom: 28px;
}

.welcome h1 {
    margin-bottom: 7px;
}

.muted {
    color: var(--muted);
}

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(190px,1fr));
    gap: 18px;
    margin-bottom: 28px;
}

.stat, .panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 22px;
}

.stat strong {
    display: block;
    font-size: 30px;
    color: var(--navy);
    margin-top: 9px;
}

.panel {
    margin-bottom: 24px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid var(--border);
    text-align: left;
    font-size: 14px;
}

th {
    color: var(--muted);
    font-weight: 600;
}

.status {
    font-weight: bold;
    color: var(--blue);
}

.notification {
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
}

footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 13px;
}

@media(max-width:600px) {
    .topbar {
        padding: 17px;
        flex-direction: column;
        align-items: flex-start;
    }

    .login-card {
        padding: 25px;
    }
}
</style>
</head>

<body>

<?php if (!$user): ?>

<div class="login-page">
    <div class="login-card">
        <div class="brand">UniTurnos</div>
        <div class="subtitle">Gestión de turnos y citas académicas</div>

        <?php if ($error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

            <label for="correo">Correo electrónico</label>
            <input type="email" id="correo" name="correo" required>

            <label for="password">Contraseña</label>
            <input type="password" id="password" name="password" required>

            <button type="submit" name="login">Iniciar sesión</button>
        </form>
    </div>
</div>

<?php else: ?>

<header class="topbar">
    <strong>UniTurnos</strong>

    <div class="topbar-links">
        <?= e($user['nombre']) ?> · <?= e($user['rol']) ?>

        <?php if ($user['rol'] === 'Administrador'): ?>
            <span>|</span>
            <a href="usuarios.php">Gestión de usuarios</a>
        <?php endif; ?>


<?php if ($user['rol'] === 'Docente'): ?>
    <a href="docente.php">Gestión de citas</a>
<?php endif; ?>

<?php if ($user['rol'] === 'Estudiante'): ?>
    <a href="citas.php">Solicitar cita</a>
<?php endif; ?>


        <span>|</span>
        <a href="?logout=1">Cerrar sesión</a>
    </div>
</header>

<main class="container">

    <section class="welcome">
        <h1>Panel de control</h1>

        <div class="muted">
            Bienvenido/a, <?= e($user['nombre']) ?>.
            Gestión de citas académicas.
        </div>
    </section>

    <section class="stats">

        <div class="stat">
            <span class="muted">Citas registradas</span>
            <strong><?= $stats['citas'] ?></strong>
        </div>

        <div class="stat">
            <span class="muted">Citas pendientes</span>
            <strong><?= $stats['pendientes'] ?></strong>
        </div>

        <?php if ($user['rol'] === 'Administrador'): ?>
        <div class="stat">
            <span class="muted">Usuarios activos</span>
            <strong><?= $stats['usuarios'] ?></strong>
        </div>
        <?php endif; ?>

    </section>

    <section class="panel">
        <h2>
            <?= $user['rol'] === 'Administrador'
                ? 'Citas recientes del sistema'
                : 'Mis citas' ?>
        </h2>

        <?php if (!$records): ?>
            <p class="muted">Todavía no hay citas registradas.</p>
        <?php else: ?>

        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Horario</th>
                    <th>Estudiante</th>
                    <th>Docente</th>
                    <th>Tipo de cita</th>
                    <th>Estado</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($records as $c): ?>
                <tr>
                    <td><?= e($c['fecha']) ?></td>
                    <td>
                        <?= e(substr($c['hora_inicio'], 0, 5)) ?>
                        -
                        <?= e(substr($c['hora_fin'], 0, 5)) ?>
                    </td>
                    <td><?= e($c['estudiante']) ?></td>
                    <td><?= e($c['docente']) ?></td>
                    <td><?= e($c['tipo']) ?></td>
                    <td class="status"><?= e(ucfirst($c['estado'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Mis notificaciones</h2>

        <?php if (!$notifications): ?>
            <p class="muted">No tienes notificaciones todavía.</p>
        <?php else: ?>

            <?php foreach ($notifications as $n): ?>
                <div class="notification">
                    <?= e($n['mensaje']) ?>
                    <div class="muted"><?= e($n['fecha_envio']) ?></div>
                </div>
            <?php endforeach; ?>

        <?php endif; ?>
    </section>

</main>

<?php endif; ?>

<footer>UniTurnos - Gestión de turnos y citas</footer>

</body>
</html>




