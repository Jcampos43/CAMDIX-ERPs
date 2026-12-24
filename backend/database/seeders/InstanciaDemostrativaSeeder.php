<?php

namespace Database\Seeders;

use App\Models\ActivoFijo;
use App\Models\AdministradorPlataforma;
use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PlanSuscripcion;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\User;
use App\Services\ActivosFijosService;
use App\Services\CatalogoDemostrativoService;
use App\Services\ContabilidadPreliminarService;
use App\Services\CotizacionVentaService;
use App\Services\EscenariosComercialesDemostrativosService;
use App\Services\ProvisionarRolesInicialesService;
use App\Services\SesionCajaService;
use App\Services\SimulacionIntegracionContablePreliminarService;
use Brick\Math\BigDecimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InstanciaDemostrativaSeeder extends Seeder
{
    private const DOCUMENTO_EMPRESA = '99999999999';

    private const CORREO_ADMINISTRADOR = 'administrador@demo.camdix.test';

    private const CORREO_OPERADOR_PLATAFORMA = 'plataforma@demo.camdix.test';

    /**
     * Crea datos sintéticos reproducibles. Solo está permitido en la base SQLite
     * de pruebas o en una base MariaDB local con prefijo camdix_erp_demo_.
     */
    public function run(): void
    {
        app(CatalogoDemostrativoService::class)->validarEntornoAislado();
        $this->validarDestino();

        $contrasena = (string) getenv('CAMDIX_DEMO_ADMIN_PASSWORD');
        $administradorExistente = User::query()->where('email', self::CORREO_ADMINISTRADOR)->exists();

        if (! $administradorExistente && mb_strlen($contrasena) < 24) {
            throw new LogicException('La creación demo requiere una contraseña temporal aleatoria de al menos 24 caracteres.');
        }

        DB::transaction(function () use ($contrasena): void {
            $this->asegurarOperadorPlataforma();

            $empresa = Empresa::query()->firstOrCreate(
                ['numero_documento' => self::DOCUMENTO_EMPRESA],
                [
                    'razon_social' => 'Empresa Demostrativa CAMDIX S.A.C.',
                    'nombre_comercial' => 'CAMDIX Demo Perú',
                    'tipo_documento' => '06',
                    'correo' => 'contacto@demo.camdix.test',
                    'telefono' => '010000000',
                    'direccion' => 'Av. Demostración 100, Lima, Perú',
                    'codigo_pais' => 'PE',
                    'codigo_moneda' => 'PEN',
                    'zona_horaria' => 'America/Lima',
                    'activo' => true,
                ],
            );

            if ($empresa->razon_social !== 'Empresa Demostrativa CAMDIX S.A.C.' || ! $empresa->activo) {
                throw new LogicException('El identificador reservado de empresa demo pertenece a datos distintos o inactivos.');
            }

            $administrador = $this->resolverUsuario(self::CORREO_ADMINISTRADOR, 'Administrador de demostración', $contrasena);
            $membresiaAdministrador = $this->asegurarMembresia($empresa, $administrador, 'administrador');
            if (! $membresiaAdministrador->activo) {
                throw new LogicException('La membresía del administrador demo está inactiva; no se reactivó automáticamente.');
            }

            $provisionar = app(ProvisionarRolesInicialesService::class);
            if ($empresa->wasRecentlyCreated) {
                $provisionar->paraEmpresaNueva($empresa, $administrador);
            } else {
                $provisionar->paraEmpresaExistente($empresa);
            }

            $usuarios = [
                ['vendedor@demo.camdix.test', 'Vendedor de demostración', 'vendedor'],
                ['almacenero@demo.camdix.test', 'Almacenero de demostración', 'almacenero'],
                ['contabilidad@demo.camdix.test', 'Contabilidad de demostración', 'contabilidad'],
                ['supervisor@demo.camdix.test', 'Supervisor de demostración', 'supervisor'],
                ['gerente@demo.camdix.test', 'Gerente de demostración', 'gerente'],
                ['compras@demo.camdix.test', 'Compras de demostración', 'compras'],
                ['consulta@demo.camdix.test', 'Consulta de demostración', 'consulta'],
            ];

            $registrarPermisos = app(PermissionRegistrar::class);
            $equipoAnterior = $registrarPermisos->getPermissionsTeamId();

            try {
                $registrarPermisos->setPermissionsTeamId($empresa->getKey());

                foreach ($usuarios as [$correo, $nombre, $codigoRol]) {
                    $usuario = $this->resolverUsuario($correo, $nombre, null);
                    $membresia = $this->asegurarMembresia($empresa, $usuario, $codigoRol);

                    if (! $membresia->activo) {
                        throw new LogicException("La membresía demo de {$correo} está inactiva; no se reactivó automáticamente.");
                    }

                    $rol = Role::query()
                        ->where('empresa_id', $empresa->getKey())
                        ->where('codigo_sistema', $codigoRol)
                        ->where('guard_name', 'web')
                        ->firstOrFail();
                    $usuario->unsetRelation('roles')->unsetRelation('permissions')->assignRole($rol);
                }

                $administrador->unsetRelation('roles')->unsetRelation('permissions');
                $rolAdministrador = Role::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('codigo_sistema', 'administrador')
                    ->where('guard_name', 'web')
                    ->firstOrFail();
                $administrador->assignRole($rolAdministrador);
            } finally {
                $registrarPermisos->setPermissionsTeamId($equipoAnterior);
                $registrarPermisos->forgetCachedPermissions();
                $administrador->unsetRelation('roles')->unsetRelation('permissions');
            }

            $empresa->sucursales()->firstOrCreate(
                ['codigo' => 'DEMO-PRINCIPAL'],
                ['nombre' => 'Sucursal principal demostrativa', 'direccion' => 'Av. Demostración 100, Lima', 'es_principal' => true, 'activo' => true],
            );

            $this->activarSuscripcionDemo($empresa);

            $catalogo = app(CatalogoDemostrativoService::class);
            $catalogo->sembrar($empresa);
            app(EscenariosComercialesDemostrativosService::class)->sembrar($empresa, $administrador);
            $this->asegurarCotizacion($empresa, $administrador);
            $this->asegurarCaja($empresa, $administrador);
            $this->asegurarActivoFijoDemo($empresa, $administrador);
            $this->asegurarSimulacionIntegracionContableDemo($empresa, $administrador);
        }, 3);
    }

    private function validarDestino(): void
    {
        $nombreConexion = (string) config('database.default');
        $conexion = (array) config('database.connections.'.$nombreConexion, []);
        $base = (string) ($conexion['database'] ?? '');

        $esPrueba = app()->environment('testing')
            && ($conexion['driver'] ?? null) === 'sqlite'
            && $base === ':memory:';
        $esDemoLocal = app()->environment('local')
            && in_array($conexion['driver'] ?? null, ['mysql', 'mariadb'], true)
            && preg_match('/^camdix_erp_demo_[A-Za-z0-9_]+$/', $base) === 1;

        if (! $esPrueba && ! $esDemoLocal) {
            throw new LogicException('El seeder integral solo admite SQLite en memoria para pruebas o MariaDB local camdix_erp_demo_*.');
        }
    }

    private function asegurarOperadorPlataforma(): void
    {
        $nombre = 'Operador de plataforma demostrativo';
        $operador = AdministradorPlataforma::query()->where('email', self::CORREO_OPERADOR_PLATAFORMA)->first();

        if ($operador !== null) {
            if ($operador->name !== $nombre || ! $operador->activo) {
                throw new LogicException('La cuenta reservada de plataforma demo es distinta o está inactiva; no se modificó.');
            }

            return;
        }

        $contrasena = (string) getenv('CAMDIX_DEMO_PLATFORM_PASSWORD');
        if (mb_strlen($contrasena) < 24) {
            throw new LogicException('La creación demo requiere una contraseña temporal independiente para el operador de plataforma.');
        }

        AdministradorPlataforma::query()->create([
            'name' => $nombre,
            'email' => self::CORREO_OPERADOR_PLATAFORMA,
            'password' => $contrasena,
            'activo' => true,
        ]);
    }

    private function resolverUsuario(string $correo, string $nombre, ?string $contrasena): User
    {
        $usuario = User::query()->where('email', $correo)->first();
        if ($usuario !== null) {
            if ($usuario->name !== $nombre) {
                throw new LogicException("El correo reservado {$correo} ya pertenece a otro usuario; no se modificó.");
            }

            return $usuario;
        }

        return User::query()->create([
            'name' => $nombre,
            'email' => $correo,
            'password' => Hash::make($contrasena ?? Str::random(64)),
        ]);
    }

    private function asegurarMembresia(Empresa $empresa, User $usuario, string $rol): EmpresaUsuario
    {
        $membresia = EmpresaUsuario::query()->firstOrCreate(
            ['empresa_id' => $empresa->getKey(), 'user_id' => $usuario->getKey()],
            ['rol' => $rol, 'activo' => true],
        );

        if ($membresia->rol !== $rol) {
            throw new LogicException('El registro demo reservado tiene un rol de compatibilidad inesperado.');
        }

        return $membresia;
    }

    private function activarSuscripcionDemo(Empresa $empresa): void
    {
        $modulos = [
            'empresas', 'usuarios', 'roles', 'configuracion', 'terceros', 'productos', 'inventario',
            'compras', 'ventas', 'caja', 'bancos', 'cuentas_por_cobrar', 'cuentas_por_pagar', 'reportes',
        ];
        $limites = [
            'usuarios' => 20,
            'sucursales' => 5,
            'almacenes' => 5,
            'productos' => 500,
            'documentos_mensuales' => 5000,
            'modulos' => $modulos,
        ];
        $plan = PlanSuscripcion::query()->where('codigo', 'profesional')->firstOrFail();
        $plan->forceFill(['activo' => true, 'limites' => $limites])->save();

        $suscripcion = $empresa->suscripciones()->orderByDesc('id')->firstOrFail();
        $suscripcion->forceFill([
            'plan_id' => $plan->getKey(),
            'administrador_plataforma_id' => null,
            'tipo' => 'demostracion',
            'estado' => 'activa',
            'plan_nombre' => $plan->nombre,
            'periodicidad' => 'anual',
            'precio' => '0.00',
            'moneda' => 'PEN',
            'limites' => $limites,
            'fecha_inicio' => now(),
            'fecha_fin' => now()->addYear(),
            'clave_idempotencia' => null,
            'solicitud_hash' => null,
        ])->save();
    }

    private function asegurarCotizacion(Empresa $empresa, User $usuario): void
    {
        $marca = 'CAMDIX-DEMO|COTIZACION|001';
        if ($empresa->cotizacionesVenta()->where('observacion', $marca)->exists()) {
            return;
        }

        $cliente = $empresa->terceros()->where('razon_social', 'Cliente demostrativo CAMDIX')->where('es_cliente', true)->where('activo', true)->firstOrFail();
        $producto = $empresa->productos()->where('codigo', 'DEMO-PROD-001')->where('activo', true)->firstOrFail();

        app(CotizacionVentaService::class)->crear($empresa, $usuario, [
            'tercero_id' => $cliente->getKey(),
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(15)->toDateString(),
            'condicion_pago' => 'contado',
            'descuento_documento_porcentaje' => '0',
            'observacion' => $marca,
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '2.000000']],
        ]);
    }

    private function asegurarCaja(Empresa $empresa, User $usuario): void
    {
        $caja = $empresa->cajas()->firstOrCreate(
            ['codigo' => 'DEMO-CAJA-001'],
            ['nombre' => 'Caja principal demostrativa', 'moneda' => $empresa->codigo_moneda, 'activo' => true],
        );

        if ($empresa->sesionesCaja()->where('caja_id', $caja->getKey())->exists()) {
            return;
        }

        app(SesionCajaService::class)->abrir($empresa, $usuario, [
            'caja_id' => $caja->getKey(),
            'importe_apertura' => '150.00',
            'tipo_cambio' => '1',
        ]);
    }

    private function asegurarActivoFijoDemo(Empresa $empresa, User $usuario): void
    {
        $activo = ActivoFijo::query()->where('empresa_id', $empresa->getKey())->where('codigo', 'DEMO-AF-SALDO-001')->first();
        if ($activo === null) {
            $activo = app(ActivosFijosService::class)->crear($empresa, $usuario, [
                'codigo' => 'DEMO-AF-SALDO-001',
                'nombre' => 'Equipo demostrativo de depreciación',
                'descripcion' => 'Activo ficticio para revisar una simulación porcentual de saldo.',
                'categoria' => 'equipo_demostrativo',
                'fecha_adquisicion' => '2026-01-01',
                'moneda' => $empresa->codigo_moneda,
                'valor_adquisicion' => '1200.00',
                'sucursal_id' => $empresa->sucursales()->where('codigo', 'DEMO-PRINCIPAL')->value('id'),
                'almacen_id' => $empresa->almacenes()->where('codigo', 'DEMO-ALM-001')->value('id'),
                'metodo_depreciacion' => 'saldo_decreciente',
                'vida_util_meses' => 36,
                'tasa_periodica_porcentaje' => '2.50',
                'valor_residual' => '120.00',
                'inicio_periodo' => 'mes_siguiente',
            ]);
        }

        $politica = $activo->politicasDepreciacion()->first();
        if ($activo->nombre !== 'Equipo demostrativo de depreciación'
            || $politica === null
            || $politica->metodo !== 'saldo_decreciente'
            || (int) $politica->vida_util_meses !== 36
            || ! BigDecimal::of((string) $politica->tasa_periodica_porcentaje)->isEqualTo('2.50')
            || ! BigDecimal::of((string) $politica->valor_residual)->isEqualTo('120.00')) {
            throw new LogicException('El activo demostrativo reservado no coincide con la política de simulación prevista; no se modificó.');
        }

        $simulacion = app(ActivosFijosService::class)->simularDepreciacion(
            $empresa,
            (int) $activo->getKey(),
            (int) $politica->getKey(),
            '2026-12-31',
        );
        if ($simulacion['periodos'] === [] || array_key_exists('oficial', $simulacion) || array_key_exists('contabilizable', $simulacion)) {
            throw new LogicException('La simulación demostrativa de depreciación debe ser preliminar y contener periodos.');
        }
    }

    private function asegurarSimulacionIntegracionContableDemo(Empresa $empresa, User $usuario): void
    {
        $contabilidad = app(ContabilidadPreliminarService::class);
        $cuentasEsperadas = [
            ['codigo' => 'DEMO-CONT-DEBE', 'nombre' => 'Cuenta hipotética debe', 'descripcion' => 'Cuenta ficticia para demostración; no corresponde a un mapeo PCGE aprobado.'],
            ['codigo' => 'DEMO-CONT-HABER', 'nombre' => 'Cuenta hipotética haber', 'descripcion' => 'Cuenta ficticia para demostración; no corresponde a un mapeo PCGE aprobado.'],
        ];
        $cuentas = [];
        foreach ($cuentasEsperadas as $datos) {
            $cuenta = CuentaContable::query()->where('empresa_id', $empresa->getKey())->where('codigo', $datos['codigo'])->first();
            if ($cuenta === null) {
                $cuenta = $contabilidad->crearCuenta($empresa, $usuario, $datos);
            }
            if ($cuenta->nombre !== $datos['nombre'] || $cuenta->descripcion !== $datos['descripcion'] || ! $cuenta->activo) {
                throw new LogicException('Una cuenta contable demo reservada no coincide con su definición ficticia; no se modificó.');
            }
            $cuentas[] = $cuenta;
        }

        $datosRegla = [
            'codigo' => 'DEMO-REGLA-001',
            'nombre' => 'Regla hipotética de demostración',
            'descripcion' => 'Regla ficticia pendiente de revisión profesional; no automatiza eventos.',
            'modulo_origen' => 'manual',
            'evento_origen' => 'demo.simulacion',
            'cuenta_debe_id' => $cuentas[0]->getKey(),
            'cuenta_haber_id' => $cuentas[1]->getKey(),
        ];
        $regla = ReglaIntegracionContablePreliminar::query()
            ->where('empresa_id', $empresa->getKey())->where('codigo', $datosRegla['codigo'])->first();
        if ($regla === null) {
            $regla = $contabilidad->crearReglaIntegracion($empresa, $usuario, $datosRegla);
        }
        if ($regla->nombre !== $datosRegla['nombre']
            || $regla->modulo_origen !== $datosRegla['modulo_origen']
            || $regla->evento_origen !== $datosRegla['evento_origen']
            || (int) $regla->cuenta_debe_id !== (int) $cuentas[0]->getKey()
            || (int) $regla->cuenta_haber_id !== (int) $cuentas[1]->getKey()
            || $regla->estado_revision !== ReglaIntegracionContablePreliminar::ESTADO_REVISION_PENDIENTE) {
            throw new LogicException('La regla demo reservada no coincide con la configuración hipotética prevista; no se modificó.');
        }

        app(SimulacionIntegracionContablePreliminarService::class)->simular($empresa, $usuario, (int) $regla->getKey(), [
            'fecha_supuesto' => '2026-12-01',
            'codigo_moneda' => $empresa->codigo_moneda,
            'importe_referencia' => '125.00',
            'descripcion_hipotetica' => 'Escenario de prueba no contabilizable.',
            'clave_idempotencia' => 'DEMO-CONTABLE-SIM-001',
        ]);
    }
}
