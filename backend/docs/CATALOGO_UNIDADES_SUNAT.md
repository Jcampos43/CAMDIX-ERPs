# Catálogo de unidades de medida SUNAT

La gestión de unidades no requiere que cada empresa vuelva a registrar el catálogo estándar. Al consultar `GET /api/unidades-medida`, CAMDIX incorpora automáticamente las entradas faltantes del Catálogo 03 para la empresa validada. Se hace una copia por empresa porque el esquema y las relaciones actuales son multiempresa.

La carga es idempotente: conserva las unidades existentes, no reemplaza descripciones ni estados, no cambia productos relacionados y mantiene las unidades particulares. Si un código interno ya está ocupado por una unidad existente, el registro precargado usa `SUNAT-{código}` (y sufijo numérico si fuera necesario) sin cambiar la asociación de esa unidad.

## Fuente y alcance

- La [página oficial de SUNAT de información de interés](https://orientacion.sunat.gob.pe/05-informacion-de-interes) identifica el Catálogo No. 03 como “Códigos de Tipo de Unidad Comercial” y ofrece una descarga dentro del detalle de catálogos del Anexo 8.
- El snapshot incluido en código se transcribió de la [Tabla 6 de códigos de unidad de medida del Anexo 3 de la Resolución de Superintendencia 169-2015/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2015/anexo3-rs169-2015.pdf), que contiene los códigos de esa tabla.
- La descarga enlazada actualmente desde la página de SUNAT no fue accesible desde este entorno. Por ello el catálogo local es un snapshot versionado, no una consulta web en tiempo real ni una afirmación de que se verificó el último byte publicado por SUNAT.

El esquema existente exige `simbolo`; el alta usa el código normalizado de SUNAT como valor inicial visible. La empresa puede mantener unidades personalizadas. Para CPE, CAMDIX conserva `codigo_sunat` por separado y no declara que el simple aprovisionamiento habilite emisión fiscal.

Para actualizar el snapshot, comparar la descarga vigente del Catálogo 03 con `CatalogoUnidadesSunatService`, agregar una prueba del nuevo conjunto y documentar la fecha y fuente. No borrar unidades históricas ni reasignar productos durante esa actualización.
