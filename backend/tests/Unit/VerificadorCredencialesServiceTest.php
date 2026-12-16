<?php

namespace Tests\Unit;

use App\Services\VerificadorCredencialesService;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class VerificadorCredencialesServiceTest extends TestCase
{
    public function test_compara_una_contrasena_desconocida_con_hash_ficticio_y_nunca_la_acepta(): void
    {
        Hash::shouldReceive('make')
            ->once()
            ->with(Mockery::on(fn (string $valor): bool => strlen($valor) === 64 && ctype_xdigit($valor)))
            ->andReturn('hash-ficticio');
        Hash::shouldReceive('check')
            ->once()
            ->with('Clave-probada', 'hash-ficticio')
            ->andReturnTrue();

        $verificador = app(VerificadorCredencialesService::class);
        $hashFicticio = $verificador->crearHashFicticio();
        $resultado = $verificador->esValida(null, 'Clave-probada', $hashFicticio);

        $this->assertFalse($resultado);
    }

    public function test_verifica_hash_existente_con_el_mismo_numero_de_operaciones_de_hash(): void
    {
        Hash::shouldReceive('make')->once()->andReturn('hash-ficticio');
        Hash::shouldReceive('check')
            ->once()
            ->with('Clave-correcta', 'hash-almacenado')
            ->andReturnTrue();

        $verificador = app(VerificadorCredencialesService::class);
        $hashFicticio = $verificador->crearHashFicticio();
        $resultado = $verificador->esValida('hash-almacenado', 'Clave-correcta', $hashFicticio);

        $this->assertTrue($resultado);
    }
}
