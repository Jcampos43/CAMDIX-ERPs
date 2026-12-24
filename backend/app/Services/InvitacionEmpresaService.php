<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\InvitacionEmpresa;
use App\Models\User;
use App\Notifications\InvitacionEmpresaNotificacion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class InvitacionEmpresaService
{
    public const DIAS_VIGENCIA = 7;

    public function __construct(
        private readonly AutorizacionRolesService $autorizacionRoles,
        private readonly ProteccionAdministradorService $proteccionAdministrador,
        private readonly SuscripcionSaasService $suscripciones,
        private readonly VerificadorLimitesSuscripcionService $limites,
    ) {}

    /**
     * Crea una invitación de un solo uso y envía el enlace solamente por correo.
     * El token en texto claro nunca se devuelve en la respuesta ni se almacena.
     *
     * @return array{invitacion:InvitacionEmpresa}
     */
    public function invitar(Empresa $empresa, User $actor, string $email, int $rolId): array
    {
        $emailNormalizado = mb_strtolower(trim($email));
        $token = bin2hex(random_bytes(32));

        $invitacion = DB::transaction(function () use ($empresa, $actor, $emailNormalizado, $rolId, $token): InvitacionEmpresa {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($empresaBloqueada->activo && ! $empresaBloqueada->trashed(), 409, 'La empresa no está activa.');

            $this->autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'usuarios.roles.gestionar');
            $rol = Role::query()->where('empresa_id', $empresaBloqueada->getKey())
                ->where('guard_name', 'web')->whereKey($rolId)->lockForUpdate()->firstOrFail();
            $this->autorizacionRoles->autorizarAsignacionDeRol($actor, $empresaBloqueada, $rol);

            $usuarioExistente = User::query()->whereRaw('LOWER(email) = ?', [$emailNormalizado])->first();
            if ($usuarioExistente !== null && $empresaBloqueada->empresaUsuarios()->where('user_id', $usuarioExistente->getKey())->exists()) {
                throw ValidationException::withMessages(['email' => 'Esta cuenta ya tiene una membresía en la empresa.']);
            }

            InvitacionEmpresa::query()->where('empresa_id', $empresaBloqueada->getKey())
                ->where('email', $emailNormalizado)->whereNull('aceptada_en')->whereNull('revocada_en')
                ->update(['revocada_en' => now(), 'updated_at' => now()]);

            return InvitacionEmpresa::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'email' => $emailNormalizado,
                'rol_id' => $rol->getKey(),
                'rol_nombre' => $rol->name,
                'creador_id' => $actor->getKey(),
                'token_hash' => hash('sha256', $token),
                'expira_en' => now()->addDays(self::DIAS_VIGENCIA),
            ]);
        }, 3);

        $urlBase = rtrim((string) config('camdix.frontend_url'), '/');
        $url = $urlBase.'/?invitacion=empresa&token='.rawurlencode($token);

        try {
            Notification::route('mail', $emailNormalizado)->notify(new InvitacionEmpresaNotificacion(
                $url,
                (string) $empresa->nombre_comercial ?: $empresa->razon_social,
                $invitacion->rol()->value('name') ?? 'usuario',
                self::DIAS_VIGENCIA,
            ));
        } catch (Throwable $exception) {
            DB::transaction(function () use ($invitacion): void {
                InvitacionEmpresa::query()->whereKey($invitacion->getKey())
                    ->whereNull('aceptada_en')->whereNull('revocada_en')
                    ->lockForUpdate()->update(['revocada_en' => now(), 'updated_at' => now()]);
            }, 3);

            Log::warning('No se pudo entregar una invitación de empresa.', ['tipo_error' => $exception::class]);
            throw new HttpException(503, 'No fue posible entregar la invitación. Comprueba la configuración de correo e inténtalo de nuevo.');
        }

        return ['invitacion' => $invitacion->load(['rol:id,name', 'creador:id,name,email'])];
    }

    /** @return array<string, mixed> */
    public function consultar(string $token): array
    {
        $invitacion = $this->buscarToken($token);
        $this->validarVigencia($invitacion);

        return [
            'empresa' => [
                'nombre' => $invitacion->empresa->nombre_comercial ?: $invitacion->empresa->razon_social,
            ],
            'rol' => ['nombre' => $invitacion->rol?->name ?? $invitacion->rol_nombre],
            'correo' => $invitacion->email,
            'expira_en' => $invitacion->expira_en->toISOString(),
        ];
    }

    public function aceptarNuevaCuenta(string $token, string $nombre, string $password): array
    {
        $invitacion = $this->buscarToken($token);
        $this->validarVigencia($invitacion);
        if (User::query()->whereRaw('LOWER(email) = ?', [$invitacion->email])->exists()) {
            throw new HttpException(409, 'Esta invitación corresponde a una cuenta existente. Inicia sesión con esa cuenta y acepta la invitación.');
        }

        return $this->aceptar($token, null, trim($nombre), $password);
    }

    public function aceptarCuentaExistente(string $token, User $usuario): array
    {
        return $this->aceptar($token, $usuario, null, null);
    }

    /** @return array{usuario_id:int,empresa_id:int,rol_id:int} */
    private function aceptar(string $token, ?User $usuarioAutenticado, ?string $nombre, ?string $password): array
    {
        $hash = hash('sha256', $token);
        $preliminar = InvitacionEmpresa::query()->where('token_hash', $hash)->firstOrFail();

        return DB::transaction(function () use ($preliminar, $usuarioAutenticado, $nombre, $password): array {
            $empresa = Empresa::query()->whereKey($preliminar->empresa_id)->lockForUpdate()->firstOrFail();
            abort_unless($empresa->activo && ! $empresa->trashed(), 404, 'La invitación no está disponible.');

            $invitacion = InvitacionEmpresa::query()->whereKey($preliminar->getKey())->lockForUpdate()->firstOrFail();
            $this->validarVigencia($invitacion);
            $this->suscripciones->exigirEscritura($empresa);
            $this->limites->exigirCapacidad($empresa, 'usuarios', 1);

            $rol = Role::query()->where('empresa_id', $empresa->getKey())
                ->where('guard_name', 'web')->whereKey($invitacion->rol_id)->lockForUpdate()->first();
            if ($rol === null) {
                throw new HttpException(410, 'El rol de la invitación ya no está disponible. Solicita una nueva invitación.');
            }
            $creador = User::query()->whereKey($invitacion->creador_id)->lockForUpdate()->firstOrFail();
            $this->conContextoTeams($empresa->getKey(), function () use ($creador, $empresa, $rol): void {
                $this->autorizacionRoles->autorizarAsignacionDeRol($creador, $empresa, $rol);
            });

            if ($usuarioAutenticado !== null) {
                if (! hash_equals(mb_strtolower((string) $usuarioAutenticado->email), $invitacion->email)) {
                    throw new HttpException(404, 'La invitación no está disponible para esta cuenta.');
                }
                $usuario = User::query()->whereKey($usuarioAutenticado->getKey())->lockForUpdate()->firstOrFail();
            } else {
                if ($nombre === null || $password === null) {
                    throw ValidationException::withMessages(['nombre' => 'Completa el nombre y una contraseña para crear la cuenta.']);
                }
                try {
                    $usuario = User::query()->create([
                        'name' => $nombre,
                        'email' => $invitacion->email,
                        'password' => $password,
                    ]);
                } catch (UniqueConstraintViolationException $exception) {
                    throw new HttpException(409, 'Ya existe una cuenta con ese correo. Inicia sesión para aceptar la invitación.', $exception);
                }
            }

            if ($empresa->empresaUsuarios()->where('user_id', $usuario->getKey())->lockForUpdate()->exists()) {
                throw new HttpException(409, 'La cuenta ya tiene una membresía en esta empresa.');
            }

            $membresia = EmpresaUsuario::query()->create([
                'empresa_id' => $empresa->getKey(),
                'user_id' => $usuario->getKey(),
                'rol' => 'usuario',
                'activo' => true,
            ]);
            $this->conContextoTeams($empresa->getKey(), function () use ($usuario, $rol): void {
                $usuario->unsetRelation('roles')->unsetRelation('permissions');
                $usuario->assignRole($rol);
            });

            $invitacion->forceFill(['aceptada_en' => now()])->save();

            return [
                'usuario_id' => (int) $usuario->getKey(),
                'empresa_id' => (int) $empresa->getKey(),
                'rol_id' => (int) $rol->getKey(),
                'membresia_id' => (int) $membresia->getKey(),
            ];
        }, 3);
    }

    public function revocar(Empresa $empresa, User $actor, int $invitacionId): void
    {
        DB::transaction(function () use ($empresa, $actor, $invitacionId): void {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $this->autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'usuarios.roles.gestionar');
            $invitacion = InvitacionEmpresa::query()->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($invitacionId)->lockForUpdate()->firstOrFail();
            abort_if($invitacion->aceptada_en !== null, 409, 'La invitación ya fue aceptada.');
            abort_if($invitacion->revocada_en !== null, 409, 'La invitación ya fue revocada.');

            $invitacion->forceFill(['revocada_en' => now()])->save();
        }, 3);
    }

    private function buscarToken(string $token): InvitacionEmpresa
    {
        if (preg_match('/^[a-f0-9]{64}$/i', $token) !== 1) {
            throw new HttpException(404, 'La invitación no está disponible.');
        }

        return InvitacionEmpresa::query()->with(['empresa', 'rol'])->where('token_hash', hash('sha256', $token))->firstOrFail();
    }

    private function validarVigencia(InvitacionEmpresa $invitacion): void
    {
        if (! $invitacion->estaPendiente()) {
            throw new HttpException(410, 'La invitación venció, fue revocada o ya se utilizó.');
        }
    }

    private function conContextoTeams(int|string $empresaId, callable $operacion): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $anterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($empresaId);

        try {
            return $operacion();
        } finally {
            $registrar->setPermissionsTeamId($anterior);
        }
    }
}
