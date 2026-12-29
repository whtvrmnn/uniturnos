# UniTurnos

Sistema web de gestión de turnos y citas académicas desarrollado como proyecto de bases de datos y programación.

## Descripción

UniTurnos permite gestionar las solicitudes de citas entre estudiantes y docentes, administrar la disponibilidad horaria y controlar los estados de las citas mediante un historial de cambios.

## Funcionalidades

- Inicio de sesión y control de acceso por roles.
- Gestión de usuarios: registro, consulta, edición y activación o desactivación.
- Solicitud de citas por parte de los estudiantes.
- Consulta y gestión de citas por parte de los docentes.
- Administración de disponibilidad horaria.
- Historial de cambios de estado.
- Notificaciones relacionadas con las citas.
- Panel de administración.

## Tecnologías

- PHP 8.5
- MariaDB 11.8
- HTML y CSS
- GNU/Linux
- Apache HTTP Server

## Base de datos

Nombre: `uniturnos`.

La base de datos contiene las tablas necesarias para gestionar usuarios, roles, asignaturas, disponibilidad, citas, historial y notificaciones.

## Instalación

1. Instalar Apache, PHP y las extensiones necesarias para MariaDB.
2. Instalar y configurar MariaDB.
3. Crear la base de datos `uniturnos`.
4. Importar el archivo SQL de la base de datos.
5. Configurar la conexión mediante el archivo privado `database.php`.
6. Colocar los archivos del proyecto en el directorio web de Apache.
7. Acceder a la aplicación desde el navegador.

## Seguridad

- Contraseñas almacenadas mediante funciones de hash.
- Consultas preparadas con PDO.
- Protección CSRF en operaciones administrativas.
- Control de acceso según el rol del usuario.
- Validación de datos de entrada.

## Estado del proyecto

Aplicación funcional en entorno local. Las operaciones principales de gestión de usuarios, citas y disponibilidad han sido probadas.
