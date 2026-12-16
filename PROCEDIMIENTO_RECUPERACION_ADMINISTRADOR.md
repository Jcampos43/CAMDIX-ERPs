# Revisión y recuperación controlada de administradores empresariales

## Estado

Este documento define una revisión segura y el flujo de control requerido para una eventual recuperación. No existe un flujo de recuperación implementado: no ejecutar escrituras SQL manuales ni intentar que el aprovisionamiento ordinario repare una empresa sin administrador válido.

`ProteccionAdministradorService` rechaza la operación antes del callback cuando el conteo inicial es cero. `ProvisionarRolesInicialesService::paraEmpresaExistente()` también rechaza empresas sin un administrador Spatie válido. Esta separación es intencional: la recuperación requiere un flujo explícito, trazable y aprobado.

## Definición de administrador válido

Para la empresa `E`, se cuenta cada usuario una sola vez cuando existe una asignación que satisface todas estas condiciones:

- `model_has_roles.empresa_id = E.id`.
- `model_has_roles.model_type` coincide con el morph class real de `App\Models\User` (actualmente `App\Models\User`).
- `model_has_roles.model_id` identifica al usuario de la asignación.
- `roles.id = model_has_roles.role_id` y `roles.empresa_id = E.id`.
- `roles.codigo_sistema = 'administrador'` y `roles.guard_name = 'web'`.
- Existe `empresa_usuario` para el mismo usuario y empresa, con `activo = 1`.

El campo legado `empresa_usuario.rol` no determina autorización ni se usa en el conteo.

## Revisión de solo lectura

1. Abrir un incidente o ticket con empresa, solicitante, motivo y responsable de autorización. No incluir contraseñas, tokens ni datos de acceso.
2. Confirmar que se está consultando el esquema correcto con el procedimiento de operación vigente. Usar una cuenta de base de datos de solo lectura cuando esté disponible.
3. Ejecutar el siguiente `SELECT`. No requiere ni debe acompañarse de `UPDATE`, `INSERT`, `DELETE`, rollback o comandos de limpieza.

```sql
SELECT
    e.id AS empresa_id,
    e.razon_social,
    e.activo AS empresa_activa,
    e.deleted_at AS empresa_eliminada_at,
    COUNT(DISTINCT CASE WHEN r.id IS NOT NULL THEN eu.user_id END) AS administradores_validos
FROM empresas AS e
LEFT JOIN empresa_usuario AS eu
    ON eu.empresa_id = e.id
   AND eu.activo = 1
LEFT JOIN model_has_roles AS mhr
    ON mhr.empresa_id = e.id
   AND mhr.model_id = eu.user_id
   AND mhr.model_type = 'App\\Models\\User'
LEFT JOIN roles AS r
    ON r.id = mhr.role_id
   AND r.empresa_id = e.id
   AND r.codigo_sistema = 'administrador'
   AND r.guard_name = 'web'
GROUP BY e.id, e.razon_social, e.activo, e.deleted_at
HAVING COUNT(DISTINCT CASE WHEN r.id IS NOT NULL THEN eu.user_id END) = 0
ORDER BY e.id;
```

El resultado identifica empresas con cero administradores válidos según el esquema actual. Incluye empresas activas, inactivas y eliminadas lógicamente para que el estado no oculte una situación que deba revisarse. Si el morph map de `User` cambia, sustituir el literal SQL por el valor real de `(new App\Models\User)->getMorphClass()` antes de interpretar el resultado. La consulta es para MariaDB y puede usarse como diagnóstico; no demuestra concurrencia ni autoriza cambios.

4. Para una empresa reportada, revisar de solo lectura la fila de `empresas`, las membresías del usuario candidato, el rol de sistema, las asignaciones Teams y el estado de borrado lógico. Confirmar la identidad del candidato por un canal previamente verificado con la empresa. No deducir autorización de `empresa_usuario.rol` ni de un nombre visible como `administrador`.
5. Si la consulta devuelve al menos un administrador válido, no usar recuperación. Corregir la incidencia mediante los flujos ordinarios protegidos y revisar el contexto Teams.

## Recuperación eventual

La recuperación no está habilitada hasta que exista un flujo separado con pruebas y auditoría. Mientras tanto, escalar el caso al responsable de seguridad y al representante empresarial autorizado; no cambiar membresías o roles directamente en la base de datos.

Antes de implementar o ejecutar una recuperación puntual, exigir todos estos controles:

1. Aprobación documentada de la empresa y de un responsable de plataforma autorizado, con empresa, usuario objetivo y motivo identificados.
2. Verificación de destino, versión del esquema y respaldo lógico reciente, con finalización, tamaño y SHA-256 comprobados. Ensayar primero en una copia aislada autorizada.
3. Un flujo independiente de `ProteccionAdministradorService` que reciba IDs explícitos, no haga barridos ni reparaciones masivas y escriba una auditoría inmutable con operador, empresa, usuario, motivo y resultado. Si el esquema de auditoría actual no representa esta acción, proponer una migración aditiva antes de usarla.
4. Una transacción en la misma conexión que bloquee la fila de la empresa con `lockForUpdate()` antes de modificar datos. Volver a contar administradores bajo el bloqueo para evitar una decisión obsoleta; serializar el flujo con todas las demás modificaciones protegidas de esa empresa.
5. Requerir que la empresa exista y que el usuario objetivo tenga una membresía activa comprobada. Si no hay una membresía activa o no se pudo verificar la identidad, detenerse; no activar, crear ni invitar usuarios como efecto implícito de la recuperación.
6. Asignar únicamente el rol de sistema de esa empresa con `codigo_sistema = 'administrador'`, `guard_name = 'web'`, Teams establecido a la empresa y permisos empresariales del catálogo aprobado. Nunca conceder `plataforma.*`.
7. Después de asignar, validar dentro de la transacción el mismo predicado de administrador válido usado por `ProteccionAdministradorService`; registrar la auditoría en esa transacción. Cualquier fallo debe hacer rollback.
8. Tras el commit, repetir la consulta de solo lectura, verificar `can()` en el contexto de esa empresa y confirmar que el usuario no recibió acceso en otras empresas. Registrar evidencia y resultado en el ticket; no guardar tokens ni secretos.

## Verificación y límites

- Las pruebas SQLite verifican reglas de aplicación y rollback, pero no prueban bloqueos concurrentes reales de MariaDB/InnoDB.
- Una recuperación real requeriría una prueba específica en el esquema MariaDB aislado ya autorizado, con conexiones independientes y sin borrar sus fixtures. No crear esquemas ni usar la base de desarrollo para ensayos destructivos.
- No existe actualmente un comando o endpoint de recuperación. No anunciar esta función como disponible ni ejecutar un cambio manual hasta implementar y aprobar el flujo explícito descrito arriba.
