# Guía de demostración local

La demostración usa una base MariaDB independiente con datos ficticios. No utiliza `camdix_erp` como base de demostración.

Estado del esquema al 2026-12-26: `camdix_erp_demo_20261216_d4388109`, **119 migraciones Ran / 0 Pending**. El script de inicio no ejecuta migraciones ni recrea los datos.

## Iniciar

Abre PowerShell en `D:\CAMDIX-ERP\CAMDIX-ERP` y ejecuta primero el preflight:

```powershell
.\iniciar-camdix.ps1 -CheckOnly -BaseDatos 'camdix_erp_demo_20261216_d4388109'
```

Si la comprobación termina correctamente, inicia ambos servicios:

```powershell
.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'
```

- React: <http://127.0.0.1:5173>
- API Laravel: <http://127.0.0.1:8000>
- Salud del backend: <http://127.0.0.1:8000/up>
- Portal SaaS de plataforma: <http://127.0.0.1:5173/plataforma>

El script usa PHP 8.3.37 en `D:\tools\php83\php.exe`, comprueba Node y la conexión a MariaDB XAMPP, y no ejecuta migraciones. Para detener Laravel y React, presiona Ctrl+C en la ventana del script.

## Credenciales temporales

Las credenciales no están en Git. Se almacenan cifradas con DPAPI para la cuenta Windows que preparó la instancia, fuera del repositorio, en `%LOCALAPPDATA%\CAMDIX-ERP\demo`.

Para mostrar en la consola local la cuenta del administrador de la empresa demo y del operador SaaS, ejecuta de forma explícita:

```powershell
.\scripts\preparar-demo.ps1 -MostrarCredenciales
```

No pegues la salida en tickets, documentación ni Git. El descifrado depende del usuario Windows que creó el archivo DPAPI. La cuenta empresarial es `administrador@demo.camdix.test`; la cuenta de plataforma es `plataforma@demo.camdix.test`.

## Contenido y recorrido sugerido

La empresa principal `Empresa Demostrativa CAMDIX S.A.C.` tiene usuarios con roles diferentes, cliente/proveedor ficticios, productos y servicio, almacén y existencias, compra/recepción/factura, cotización/pedido/despacho/documento comercial, CxC/CxP, cobranza/pago, caja, banco, dashboard y suscripción activa. Los reportes consultan estos registros reales.

Recorrido recomendado:

1. Entra como administrador, selecciona la empresa demo y revisa Inicio.
2. Abre Administración para revisar usuarios, roles y permisos; la empresa contiene membresías de vendedor, almacenero, compras, contabilidad, supervisor, gerente y consulta. La guía no publica contraseñas de esas cuentas.
3. Desde Maestros revisa Terceros, Productos y servicios, Almacenes y Sucursales. Comercial contiene cotizaciones, pedidos, notas y documentos; Compras contiene órdenes, recepciones y facturas; Almacenes contiene existencias y kardex.
4. En Tesorería consulta cuotas y vencimientos, registra aplicaciones parciales, reembolsa una parte de una cobranza y verifica la reapertura trazable de la cuota.
5. Revisa movimientos de caja/banco y los reportes disponibles por permiso. Las áreas Contabilidad y Fabricación no se muestran porque aún no tienen pantallas operativas. Prueba el portal `/plataforma` con el operador SaaS y la empresa E2E sintética, no con la empresa demo principal.

La suite E2E añadió empresas y documentos ficticios separados en el mismo esquema demo; no pertenecen a la empresa principal. Una empresa E2E quedó suspendida por la prueba del portal. No limpies esos fixtures automáticamente.

## Preparar otra instancia demo

`.\scripts\preparar-demo.ps1` crea un esquema nuevo con nombre único, aplica migraciones y ejecuta seeders reproducibles. El comando no reutiliza ni elimina esquemas anteriores. Verifica que XAMPP esté activo y revisa el destino antes de iniciarlo. No ejecutes comandos de limpieza sobre esta base.

## Límites de la demo

- Todos los datos son ficticios; no cargues datos personales o comerciales reales.
- Los documentos son internos y no fiscales. La emisión electrónica SUNAT real sigue deshabilitada.
- La instancia sirve para demostración local y aceptación técnica; no tiene TLS ni controles de producción y no debe exponerse a Internet.
- Mantén intacto el esquema vacío literal `$restoredatabase` y los esquemas de verificación/backup.
