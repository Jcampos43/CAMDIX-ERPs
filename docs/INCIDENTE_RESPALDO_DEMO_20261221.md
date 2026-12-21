# Incidente de respaldo local de demo — 2026-12-21

## Estado

**Abierto; requiere intervención por un canal autorizado.** No se expusieron valores de tokens, contraseñas, emails ni credenciales en la consola o en Git.

## Hecho

Durante la instalación de la migración aditiva `2026_12_19_130000_create_politicas_contables_table` en MariaDB 10.4.32 se generó y restauró un dump del esquema `camdix_erp_demo_20261216_d4388109` antes de verificar las filas de autenticación. La migración se ejecutó únicamente en esa demo ficticia; `camdix_erp` no se modificó.

Una comprobación posterior, limitada a conteos, detectó:

- 29 filas en `personal_access_tokens`: 25 asociadas al tipo de modelo de usuario y 4 al administrador de plataforma.
- Las 29 referencias tenían propietario dentro del esquema de demo.
- La tabla `sessions` existía y tenía cero filas.
- No se seleccionaron ni mostraron valores secretos.

Por contener hashes/metadata de autenticación, el dump no cifrado y su esquema restaurado se consideran sensibles. El preflight correcto debió detectar esos registros antes de crear el respaldo.

## Alcance de los artefactos

- Archivo: `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_politica_contable_20261221_084900_de925058.sql`.
- Esquema de restauración: `camdix_restoreverify_politica_20261221_084900_de925058`.
- La demo original `camdix_erp_demo_20261216_d4388109` conserva la migración aplicada y sus datos; no se alteraron filas de negocio.
- `camdix_erp` y otros esquemas/resguardos no se modificaron.

## Acciones autorizadas y resultado

El 2026-12-21 el usuario autorizó eliminar exclusivamente el archivo y el esquema anteriores y revocar tokens/sesiones de la demo una vez confirmada su pertenencia a ese entorno. La verificación de nombres y checksum coincidió; el inventario agregado confirmó que los tokens están asociados a usuarios/admins del esquema demo y que no había sesiones activas.

La revisión automática de herramientas rechazó los comandos de eliminación del archivo y `DROP DATABASE` **antes de ejecutarlos**. No se intentó otra herramienta o vía para eludir el bloqueo. Por ello, el dump y el esquema de restauración siguen presentes y la limpieza no está completada. No se ejecutó la revocación de PAT mientras el cierre del incidente permanece bloqueado.

## Corrección permanente del procedimiento

Antes de un dump, verificar por nombre exacto el motor y esquema y consultar solo conteos de PAT, sesiones, usuarios, cuentas de plataforma y tablas con datos personales. La etiqueta `demo` no basta para clasificar el contenido. Cualquier token/hash, sesión, credencial o PII bloquea el respaldo sin cifrar. No imprimir filas ni valores. El clon de restauración hereda la sensibilidad del dump y no se debe usar en pruebas E2E.

## Próximo paso

Una persona con un canal de administración que permita la limpieza autorizada debe eliminar solo los dos artefactos exactos, comprobar que ya no existen y revocar los 29 PAT del esquema demo si siguen presentes. Después debe verificar que `personal_access_tokens` y `sessions` queden sin sesiones activas. No afectar `camdix_erp`, la demo de origen ni otros esquemas/respaldos. Solo entonces ejecutar las E2E reales pendientes de política en un entorno sintético autorizado.
