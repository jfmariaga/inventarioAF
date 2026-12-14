<?php

namespace Tests\Feature;

use App\Models\Activo;
use App\Models\CentroCostos;
use App\Models\Empresa;
use App\Models\Inventario;
use App\Models\InventarioDetalle;
use App\Models\NovedadActivo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ActivosInventariadosTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): User
    {
        Permission::firstOrCreate(['name' => 'admin.inventariados', 'guard_name' => 'web']);

        $usuario = User::factory()->create();
        $usuario->givePermissionTo('admin.inventariados');

        return $usuario;
    }

    private function crearDetalleVerificado(User $usuario, string $estadoPeriodo = 'abierto'): InventarioDetalle
    {
        $empresa = Empresa::create(['nombre' => 'LEVAPAN']);
        $centroCostos = CentroCostos::create([
            'codigo' => '101706081',
            'descripcion' => 'LEVALIQUIDA',
            'empresa_id' => $empresa->id,
        ]);
        $activo = Activo::create([
            'numero_activo' => '22022-0',
            'denominacion' => 'Equipo de prueba',
            'centro_costos_id' => $centroCostos->id,
            'origen' => 'excel',
        ]);
        $inventario = Inventario::create([
            'nombre' => 'Periodo de prueba',
            'fecha_apertura' => now(),
            'estado' => $estadoPeriodo,
            'abierto_por' => $usuario->id,
        ]);

        Storage::disk('local')->put("activos/{$activo->id}/equipo-1.jpg", 'x');
        Storage::disk('local')->put("activos/{$activo->id}/placa-1.jpg", 'x');
        Storage::disk('local')->put("activos/{$activo->id}/equipo-anterior-0.jpg", 'x');

        return InventarioDetalle::create([
            'inventario_id' => $inventario->id,
            'activo_id' => $activo->id,
            'estado' => 'verificado',
            'ubicacion' => 'Bodega',
            'condicion' => 'uso',
            'observacion' => 'ok',
            'foto_equipo_path' => "activos/{$activo->id}/equipo-1.jpg",
            'foto_placa_path' => "activos/{$activo->id}/placa-1.jpg",
            'foto_equipo_path_anterior' => "activos/{$activo->id}/equipo-anterior-0.jpg",
            'actualizado_por' => $usuario->id,
        ]);
    }

    public function test_usuario_sin_permiso_no_accede_al_modulo(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.inventariados'))
            ->assertForbidden();
    }

    public function test_admin_ve_los_activos_inventariados(): void
    {
        Storage::fake('local');
        $admin = $this->crearAdmin();
        $this->crearDetalleVerificado($admin);

        $this->actingAs($admin)
            ->get(route('admin.inventariados'))
            ->assertOk()
            ->assertSee('22022-0')
            ->assertSee('Marcar no inventariado');
    }

    public function test_marcar_no_inventariado_limpia_datos_y_borra_fotos(): void
    {
        Storage::fake('local');
        $admin = $this->crearAdmin();
        $detalle = $this->crearDetalleVerificado($admin);
        $rutas = [$detalle->foto_equipo_path, $detalle->foto_placa_path, $detalle->foto_equipo_path_anterior];

        $this->actingAs($admin);

        Volt::test('admin.activos-inventariados')
            ->call('marcarNoInventariado', $detalle->id)
            ->assertDispatched('toast');

        $detalle->refresh();

        $this->assertSame('pendiente', $detalle->estado);
        $this->assertNull($detalle->ubicacion);
        $this->assertNull($detalle->condicion);
        $this->assertNull($detalle->observacion);
        $this->assertNull($detalle->foto_equipo_path);
        $this->assertNull($detalle->foto_placa_path);
        $this->assertNull($detalle->foto_equipo_path_anterior);

        foreach ($rutas as $ruta) {
            Storage::disk('local')->assertMissing($ruta);
        }
    }

    public function test_no_borra_foto_compartida_con_una_novedad(): void
    {
        Storage::fake('local');
        $admin = $this->crearAdmin();
        $detalle = $this->crearDetalleVerificado($admin);

        NovedadActivo::create([
            'denominacion' => 'Sobrante',
            'ubicacion_original' => 'Bodega',
            'centro_costos_id' => $detalle->activo->centro_costos_id,
            'foto_equipo_path' => $detalle->foto_equipo_path,
            'estado' => 'completada',
            'creado_por' => $admin->id,
        ]);

        $detalle->marcarComoNoInventariado($admin->id);

        Storage::disk('local')->assertExists("activos/{$detalle->activo_id}/equipo-1.jpg");
        Storage::disk('local')->assertMissing("activos/{$detalle->activo_id}/placa-1.jpg");
    }

    public function test_no_permite_modificar_un_periodo_cerrado(): void
    {
        Storage::fake('local');
        $admin = $this->crearAdmin();
        $detalle = $this->crearDetalleVerificado($admin, 'cerrado');

        $this->actingAs($admin);

        Volt::test('admin.activos-inventariados')
            ->call('marcarNoInventariado', $detalle->id);

        $this->assertSame('verificado', $detalle->refresh()->estado);
        Storage::disk('local')->assertExists($detalle->foto_equipo_path);
    }
}
