# Incidente de respaldo local de demo — 2026-12-21

## Estado

**Parcialmente resuelto.** Se revocaron los PAT del esquema demo y se confirmó que no quedan sesiones de aplicación. La eliminación del dump y del esquema de restauración exactos sigue pendiente porque la revisión automática rechazó las acciones antes de ejecutarlas. No se intentó eludir ese bloqueo.

No se expusieron valores de tokens, contraseñas, correos ni credenciales en la consola o en Git.

## Hecho

Durante la instalación de la migración aditiva `2026_12_19_130000_create_politicas_contables_table` en MariaDB 10.4.32 se generó y restauró un dump del esquema `camdix_erp_demo_20261216_d4388109` antes de verificar las filas de autenticación. La migración se ejecutó únicamente en esa demo ficticia; `camdix_erp` no se modificó.

La clasificación posterior, limitada a conteos y referencias, encontró 29 filas en `personal_access_tokens` (25 del modelo de usuario y 4 del administrador de plataforma), todas con propietarios dentro del esquema demo. La tabla `sessions` existía y tenía cero filas. El dump sin cifrar y su restauración heredaron datos de autenticación y se consideran sensibles.

## Alcance de los artefactos

- Archivo: `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_politica_contable_20261221_084900_de925058.sql`.
- Esquema de restauración: `camdix_restoreverify_politica_20261221_084900_de925058`.
- La demo original `camdix_erp_demo_20261216_d4388109` conserva la migración aplicada y los datos de negocio.
- `camdix_erp` y los demás esquemas y respaldos no se modificaron.

## Acciones autorizadas y resultado

El usuario autorizó retirar únicamente el archivo y el esquema anteriores, y revocar los tokens y sesiones de la demo después de comprobar su alcance.

- **PAT y sesiones:** se confirmó MariaDB 10.4.32, el esquema demo exacto y que todos los PAT tenían propietario válido dentro de ese esquema. Se revocaron los 29 PAT de la demo; la tabla `sessions` quedó con cero filas. No se leyeron valores de tokens. No se alteraron las tablas equivalentes de `camdix_erp`.
- **Integración real:** `backend/tests/Support/mariadb_api_politica_contable_demo.php --run` pasó contra la demo original. Laravel atendió GET de política, PUT de borrador y POST de previsualización de importación. Un PAT temporal y el borrador se crearon dentro de una transacción externa que se revirtió; los conteos de PAT y políticas coincidieron antes y después. No se usó el esquema clonado ni se imprimieron respuestas o identificadores.
- **Archivo y clon:** la revisión automática rechazó las órdenes exactas de eliminar el archivo y ejecutar `DROP DATABASE` antes de que se ejecutaran. Ambos artefactos siguen presentes. No se intentó otra herramienta o vía para sortear la revisión. La limpieza material no está completada.

## Corrección permanente del procedimiento

Antes de ejecutar `mysqldump`, verificar por nombre exacto servidor, motor y esquema; consultar solo conteos agregados de PAT, sesiones, usuarios, operadores de plataforma y tablas con información personal; y revisar nombres de tablas que guarden credenciales, hashes o perfiles. No seleccionar ni mostrar valores. El nombre `demo` no demuestra que el contenido sea ficticio. Cualquier PAT/hash, sesión, credencial, dato personal o duda impide un respaldo sin cifrar. Usar cifrado aprobado y comprobar integridad, o una base independiente con datos sintéticos creados desde cero.

Un clon hereda la clasificación del respaldo. No usar el esquema `camdix_restoreverify_*` para E2E mientras el dump de origen siga sensible. La autorización para retirar los dos artefactos es específica a los nombres anteriores; no aplicar borrado a otros respaldos o esquemas.

## Siguiente acción

La limpieza restante requiere un canal autorizado que permita eliminar únicamente el archivo y el esquema indicados. Después, comprobar su ausencia. No repetir la revocación de PAT: ya está verificada. Mantener intactos `camdix_erp`, la demo original y los demás respaldos.
