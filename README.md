# UniTurnos

**Sistema web de gestión de turnos y citas académicas**

UniTurnos es una aplicación web desarrollada como proyecto académico de bases de datos y programación. Su propósito es facilitar la gestión de citas entre estudiantes y docentes, permitiendo organizar la disponibilidad horaria, administrar solicitudes y mantener un registro de los cambios realizados.

## Descripción del proyecto

La aplicación centraliza el proceso de solicitud y administración de citas académicas. Cada usuario accede a las funcionalidades correspondientes a su rol, lo que permite organizar las actividades y mantener un control adecuado de las operaciones.

El sistema utiliza PHP para la lógica de aplicación y MariaDB para el almacenamiento y gestión de la información.

## Funcionalidades principales

- Inicio y cierre de sesión.
- Control de acceso según el rol del usuario.
- Registro, consulta, edición y activación o desactivación de usuarios.
- Solicitud de citas por parte de los estudiantes.
- Consulta y gestión de citas por parte de los docentes.
- Administración de disponibilidad horaria.
- Validación de horarios disponibles.
- Actualización de estados de las citas.
- Registro histórico de cambios realizados en las citas.
- Notificaciones relacionadas con las citas.
- Panel de administración.

## Roles del sistema

| Rol | Responsabilidades |
|---|---|
| Administrador | Gestionar usuarios y supervisar la administración del sistema. |
| Docente | Administrar su disponibilidad y gestionar las citas recibidas. |
| Estudiante | Consultar disponibilidad y solicitar citas académicas. |

## Tecnologías utilizadas

- **PHP 8.5:** lógica del lado del servidor.
- **MariaDB 11.8:** sistema gestor de bases de datos.
- **PDO:** conexión y ejecución de consultas preparadas.
- **HTML5 y CSS:** estructura y presentación de la interfaz.
- **Apache HTTP Server:** servidor web.
- **GNU/Linux:** entorno de desarrollo y ejecución.

## Base de datos

**Nombre:** `uniturnos`

La base de datos almacena la información necesaria para el funcionamiento de la aplicación mediante tablas relacionadas, entre ellas:

- `usuarios`
- `roles`
- `asignaturas`
- `disponibilidad`
- `citas`
- `historial_citas`
- `notificaciones`
- `tipos_cita`
- `espacios`

El diseño permite mantener organizados los datos de usuarios, disponibilidad horaria, solicitudes de citas y sus respectivos registros históricos.

## Requisitos de instalación

Para ejecutar UniTurnos se necesita:

- GNU/Linux u otro sistema compatible.
- Apache HTTP Server.
- PHP 8.5 o una versión compatible.
- MariaDB 11.8 o compatible.
- Extensiones PHP `PDO` y `pdo_mysql`.
- Navegador web moderno.

## Instalación y configuración

1. Instalar Apache, PHP y las extensiones necesarias para conectarse a MariaDB.
2. Instalar y configurar el servidor MariaDB.
3. Crear una base de datos llamada `uniturnos`.
4. Importar el esquema y los datos iniciales de la base de datos.
5. Configurar las credenciales de conexión en el archivo privado `database.php`.
6. Colocar los archivos del proyecto dentro del directorio web de Apache.
7. Configurar los permisos necesarios para que Apache pueda acceder a los archivos.
8. Iniciar los servicios correspondientes.
9. Abrir la aplicación desde el navegador utilizando la dirección local configurada.

**Importante:** el archivo de conexión y las credenciales de la base de datos deben mantenerse fuera del repositorio público. El proyecto no incluye credenciales reales ni volcados de la base de datos.

## Seguridad

UniTurnos incorpora mecanismos destinados a proteger la información y controlar las operaciones:

- Almacenamiento de contraseñas mediante funciones de hash.
- Consultas preparadas mediante PDO.
- Protección CSRF en operaciones administrativas.
- Control de acceso según el rol del usuario.
- Validación de datos recibidos.
- Restricción de operaciones según los permisos correspondientes.

## Estructura del proyecto

Los principales archivos de la aplicación son:

| Archivo | Descripción |
|---|---|
| `index.php` | Inicio de sesión y panel principal. |
| `usuarios.php` | Administración de usuarios. |
| `citas.php` | Solicitud de citas por estudiantes. |
| `docente.php` | Gestión de citas por docentes. |
| `disponibilidad.php` | Administración de horarios disponibles. |
| `database.php` | Configuración privada de conexión a la base de datos. |

También se incluyen archivos de documentación y configuración del repositorio, como `README.md`, `.gitignore` y `.env.example`.

## Estado del proyecto

UniTurnos se encuentra funcional en un entorno local. Se han probado las operaciones principales de administración de usuarios, solicitud y gestión de citas, disponibilidad horaria, historial de cambios y notificaciones.

El proyecto forma parte de una actividad académica orientada al desarrollo web, la administración de bases de datos y la implementación de mecanismos básicos de seguridad.

## Autoría

Proyecto académico desarrollado en equipo.

## Capturas de pantalla

A continuación se presentan algunas vistas de UniTurnos durante su ejecución en el entorno local.

### Inicio de sesión

![Inicio de sesión](assets/screenshots/01-inicio-sesion.png)

### Panel de administración

![Panel de administración](assets/screenshots/02-panel-administrador.png)

### Administración de usuarios

![Administración de usuarios](assets/screenshots/03-administracion-usuarios.png)

### Disponibilidad docente

![Disponibilidad docente](assets/screenshots/04-disponibilidad-docente.png)

### Solicitud de citas

![Solicitud de citas](assets/screenshots/05-solicitud-citas.png)

### Gestión de citas

![Gestión de citas](assets/screenshots/06-gestion-citas-docente.png)

### Notificaciones

![Notificaciones](assets/screenshots/08-notificaciones.png)

### Estructura de la base de datos

![Estructura de la base de datos](assets/screenshots/09-estructura-base-datos.png)
