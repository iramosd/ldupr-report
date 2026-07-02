# Reporte de usuarios y cursos inscritos LearnDash

Plugin WordPress. Lista usuarios con cursos inscritos, iniciados, completados, % progreso, último acceso y fecha de registro. Exporta a CSV.

## Requisitos

- WordPress activo.
- Plugin **LearnDash LMS** activo (obligatorio, sin él no hay datos de cursos).
- Opcional: plugin **When Last Login** (v1.2.3 o v1.3.0 probado) para historial de últimos accesos completo. Sin él, plugin registra su propio "último acceso" solo desde su activación.

## Instalación

1. Copia carpeta `ldupr-report` (con `ldupr-report.php` dentro) a `wp-content/plugins/`.
   - O comprime carpeta en `.zip` y sube vía **Plugins → Añadir nuevo → Subir plugin**.
2. Instala y activa **LearnDash LMS** (requerido para datos de cursos).
3. Activa plugin "Reporte de usuarios y cursos inscritos LearnDash" en **Plugins**.
4. (Opcional) Instala y activa **When Last Login** para historial completo de últimos accesos.

## Uso

1. Ve a **Usuarios → Reporte LearnDash** en el admin de WordPress.
2. Requiere permiso `manage_options` (administrador).
3. Busca usuarios por nombre, usuario o email con el buscador.
4. Botón "Exportar CSV" descarga todos los resultados de la búsqueda actual (no solo la página visible).

## Notas

- Tabla se pagina de 20 en 20.
- Columna "Último acceso" usa dato de When Last Login si está activo; si no, fallback a registro propio del plugin.
