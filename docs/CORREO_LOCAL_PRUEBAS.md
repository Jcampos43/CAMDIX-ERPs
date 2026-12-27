# Correo local de pruebas

CAMDIX usa Mailpit como receptor local aislado para probar invitaciones y recuperación. SMTP y la interfaz web quedan publicados solo en loopback. El contenedor no está conectado a un relay ni reenvía correo a direcciones reales. No se modifica `.env`.

La configuración fija Mailpit `v1.35.1` por digest. La documentación oficial de Mailpit indica los puertos SMTP `1025` y web `8025`; la versión fijada también incluye las correcciones de seguridad de su release. [Instalación Docker de Mailpit](https://mailpit.axllent.org/docs/install/docker/), [release v1.35.1](https://github.com/axllent/mailpit/releases/tag/v1.35.1).

## Inicio y detención en Windows PowerShell

Desde la raíz del repositorio:

```powershell
.\scripts\correo-pruebas.ps1
```

Abre `http://127.0.0.1:8025` para revisar el buzón. Para detener el contenedor sin eliminarlo:

```powershell
.\scripts\correo-pruebas.ps1 -Detener
```

El script primero comprueba Docker Desktop y la configuración Compose; aborta si los puertos están ocupados por otro servicio. No borra contenedores, volúmenes ni archivos.

## Conectar Laravel sin guardar configuración

Después de iniciar el buzón, configura solo la sesión de PowerShell desde la que iniciarás Laravel:

```powershell
$env:MAIL_MAILER = 'smtp'
$env:MAIL_HOST = '127.0.0.1'
$env:MAIL_PORT = '1025'
$env:MAIL_USERNAME = ''
$env:MAIL_PASSWORD = ''
```

Inicia Laravel y la aplicación con los procedimientos existentes. Al terminar, cierra los procesos y elimina solo las variables de esta consola:

```powershell
Remove-Item Env:MAIL_MAILER, Env:MAIL_HOST, Env:MAIL_PORT, Env:MAIL_USERNAME, Env:MAIL_PASSWORD -ErrorAction SilentlyContinue
```

No uses esta configuración en staging/producción. En local, envía únicamente a direcciones reservadas de pruebas como `usuario@ejemplo.invalid`. No copies enlaces con tokens a logs, capturas ni Git.

## Recorridos que se deben probar

1. Solicitar invitación en un tenant sintético, verla en Mailpit, abrir el enlace, aceptar una vez y verificar que un segundo uso se rechaza.
2. Solicitar recuperación con una dirección existente y otra inexistente; ambas respuestas HTTP deben ser neutras. Solo el buzón local recibe el mensaje de la cuenta sintética existente.
3. Abrir el enlace de recuperación, cambiar la contraseña, verificar revocación de los PAT y comprobar que el enlace no se pueda reutilizar.
4. Confirmar en Mailpit que remitente y destinatario son de prueba. No usar `Release`, forwarding ni funciones de relay.

### E2E integrada optativa

Con Laravel ya iniciado sobre un esquema aislado existente y verificado, Mailpit disponible en loopback y el proceso Laravel configurado para SMTP `127.0.0.1:1025`, desde `frontend/` se puede ejecutar:

```powershell
$env:CAMDIX_E2E_LARAVEL = '1'
$env:CAMDIX_E2E_MAILPIT = '1'
$env:CAMDIX_E2E_API_URL = 'http://127.0.0.1:8000/api'
$env:CAMDIX_API_PROXY_TARGET = 'http://127.0.0.1:8000'
npx playwright test e2e/laravel-mailpit-journeys.spec.js
```

El caso crea fixtures sintéticos persistentes en MariaDB, por lo que debe seguir las reglas de destino y retención de `AGENTS.md`. El trace de Playwright queda apagado para que los enlaces de un solo uso no aparezcan en artefactos de prueba. La E2E consulta Mailpit por un mensaje nuevo del destinatario `.invalid`, acepta la invitación y consume el enlace de recuperación desde el buzón. No limpia mensajes ni datos al terminar.

La preparación no demuestra entrega: al corte, Docker CLI está instalado pero el daemon de Docker Desktop no estaba disponible, así que no fue posible iniciar Mailpit ni ejecutar un envío real. Los Feature tests existentes con mailer/Notification fake siguen comprobando reglas de aplicación, no transporte SMTP.
