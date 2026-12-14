<?php

namespace Tests\Feature;

use App\Models\Activo;
use App\Models\CentroCostos;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BusquedaActivoPadreHijosTest extends TestCase
{
    use RefreshDatabase;

    private CentroCostos $centroCostos;

    protected function setUp(): void
    {
        parent::setUp();

        $empresa = Empresa::create(['nombre' => 'LEVAPAN']);
        $this->centroCostos = CentroCostos::create([
            'codigo' => '101706081',
            'descripcion' => 'LEVALIQUIDA',
            'empresa_id' => $empresa->id,
        ]);

        Permission::firstOrCreate(['name' => 'inventario.ver', 'guard_name' => 'web']);
        $usuario = User::factory()->create();
        $usuario->givePermissionTo('inventario.ver');
        $this->actingAs($usuario);
    }

    private function crearActivo(string $numero, string $denominacion, ?string $placa): Activo
    {
        return Activo::create([
            'numero_activo' => $numero,
            'denominacion' => $denominacion,
            'placa' => $placa,
            'centro_costos_id' => $this->centroCostos->id,
            'origen' => 'excel',
        ]);
    }

    private function numerosEncontrados(string $busqueda): array
    {
        $componente = Volt::test('inventario.seleccionar-centro-costos')->set('busquedaActivo', $busqueda);

        return $componente->instance()->resultadosActivo
            ->map(fn (array $resultado) => $resultado['activo']->numero_activo)
            ->all();
    }

    public function test_buscar_placa_de_activo_padre_trae_sus_hijos(): void
    {
        $this->crearActivo('23084-0', 'TANQUE DE CREMA 3', 'LTL02938');
        $this->crearActivo('23084-1', 'REDUCTOR DEL TANQUE CREMA 3', 'LM00114');
        $this->crearActivo('23084-2', 'MOTOR DEL TANQUE CREMA 3', null);
        $this->crearActivo('230840-1', 'OTRO ACTIVO', 'XYZ');

        $this->assertSame(['23084-0', '23084-1', '23084-2'], $this->numerosEncontrados('LTL02938'));
    }

    public function test_buscar_placa_de_activo_hijo_trae_toda_la_familia(): void
    {
        $this->crearActivo('23084-0', 'TANQUE DE CREMA 3', 'LTL02938');
        $this->crearActivo('23084-1', 'REDUCTOR DEL TANQUE CREMA 3', 'LM00114');
        $this->crearActivo('23084-2', 'MOTOR DEL TANQUE CREMA 3', null);
        $this->crearActivo('230840-1', 'OTRO ACTIVO', 'XYZ');

        $this->assertSame(['23084-0', '23084-1', '23084-2'], $this->numerosEncontrados('LM00114'));
    }

    public function test_activo_sin_familia_sale_solo(): void
    {
        $this->crearActivo('55555-0', 'ESCRITORIO', 'PL0001');
        $this->crearActivo('ACT-SIN-FORMATO', 'SILLA', 'PL0002');

        $this->assertSame(['55555-0'], $this->numerosEncontrados('PL0001'));
        $this->assertSame(['ACT-SIN-FORMATO'], $this->numerosEncontrados('PL0002'));
    }

    public function test_la_vista_marca_los_hijos_como_componentes(): void
    {
        $this->crearActivo('23084-0', 'TANQUE DE CREMA 3', 'LTL02938');
        $this->crearActivo('23084-1', 'REDUCTOR DEL TANQUE CREMA 3', 'LM00114');

        Volt::test('inventario.seleccionar-centro-costos')
            ->set('busquedaActivo', 'LTL02938')
            ->assertSee('REDUCTOR DEL TANQUE CREMA 3')
            ->assertSee('Componente de 23084-0');
    }
}
