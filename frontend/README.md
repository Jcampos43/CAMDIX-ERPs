# CAMDIX ERP — frontend

Aplicación React + Vite en español, conectada a la API Laravel mediante tokens Bearer de Sanctum.

## Inicio local

1. Inicia Laravel desde `backend/` con `D:\tools\php83\php.exe artisan serve`.
2. Desde `frontend/`, ejecuta `npm ci` y `npm run dev`. `npm ci` instala las versiones bloqueadas en `package-lock.json`.
3. Abre la dirección local que muestre Vite. El proxy `/api` reenvía las solicitudes a `http://127.0.0.1:8000`.

`VITE_API_URL` puede apuntar a otra URL de API. La plantilla `.env.example` no contiene secretos.

## Seguridad de sesión

El token Bearer se mantiene en `sessionStorage` y se elimina al cerrar sesión o recibir una respuesta 401. El selector de empresa llama a `PUT /api/empresa-activa`; la API valida y persiste el contexto por token. La interfaz no envía una empresa para determinar el ámbito de ningún endpoint de negocio.

La aplicación obtiene los permisos efectivos mediante `/api/permisos/efectivos` después de seleccionar la empresa. La respuesta debe corresponder al ID activo; la navegación oculta módulos sin permiso y cada operación sigue siendo autorizada por Laravel.

## Verificación

```powershell
npm run lint
npm run build
```
