<?php

use App\Models\CentroCostos;
use App\Models\Inventario;
use App\Models\InventarioDetalle;
use App\Support\Busqueda;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public ?int $inventarioId = null;

    public ?int $centroCostosId = null;

    public string $filtroEstado = 'todos';

    public string $busqueda = '';

    public function mount(): void
    {
        $this->inventarioId = Inventario::where('estado', 'abierto')->latest('fecha_apertura')->value('id')
            ?? Inventario::latest('fecha_apertura')->value('id');
    }

    public function updating(string $propiedad): void
    {
        if (in_array($propiedad, ['inventarioId', 'centroCostosId', 'filtroEstado', 'busqueda'], true)) {
            $this->resetPage();
        }
    }

    public function getInventariosProperty(): Collection
    {
        return Inventario::latest('fecha_apertura')->get();
    }

    public function getInventarioProperty(): ?Inventario
    {
        return $this->inventarioId ? Inventario::find($this->inventarioId) : null;
    }

    public function getCentrosCostosProperty(): Collection
    {
        return CentroCostos::with('empresa')->orderBy('codigo')->get();
    }

    public function getDetallesProperty(): ?LengthAwarePaginator
    {
        if (! $this->inventarioId) {
            return null;
        }

        return InventarioDetalle::query()
            ->with(['activo.centroCostos.empresa', 'ubicacionCatalogo', 'actualizadoPor'])
            ->where('inventario_id', $this->inventarioId)
            ->where('estado', '!=', 'pendiente')
            ->when($this->filtroEstado !== 'todos', fn ($query) => $query->where('estado', $this->filtroEstado))
            ->when($this->centroCostosId, fn ($query) => $query->whereHas(
                'activo', fn ($activo) => $activo->where('centro_costos_id', $this->centroCostosId)
            ))
            ->when(trim($this->busqueda) !== '', function ($query) {
                $termino = trim($this->busqueda);
                $terminoNumerico = Busqueda::sinCerosIniciales($termino);

                $query->whereHas('activo', function ($activo) use ($termino, $terminoNumerico) {
                    $activo->where('numero_activo', 'like', "%{$terminoNumerico}%")
                        ->orWhere('denominacion', 'like', "%{$termino}%")
                        ->orWhere('placa', 'like', "%{$terminoNumerico}%");
                });
            })
            ->latest('updated_at')
            ->paginate(20);
    }

    public function marcarNoInventariado(int $detalleId): void
    {
        $this->authorize('admin.inventariados');

        $detalle = InventarioDetalle::with(['inventario', 'activo'])->findOrFail($detalleId);

        if (! $detalle->inventario->estaAbierto()) {
            $this->dispatch('toast', icon: 'error', title: 'El periodo está cerrado; no se puede modificar.');

            return;
        }

        if ($detalle->estado === 'pendiente') {
            $this->dispatch('toast', icon: 'info', title: 'El activo ya figura como no inventariado.');

            return;
        }

        $detalle->marcarComoNoInventariado(auth()->id());

        $this->dispatch('toast', icon: 'success', title: "Activo {$detalle->activo->numero_activo} marcado como no inventariado. Fotos eliminadas.");
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="text-lg font-semibold text-ink-900">
            {{ __('Activos inventariados') }}
        </h2>
    </x-slot>

    <div class="space-y-6">
        <div class="card card-pad">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="field-label">Periodo</label>
                    <select wire:model.live="inventarioId" class="select">
                        @forelse ($this->inventarios as $inventario)
                            <option value="{{ $inventario->id }}">
                                {{ $inventario->nombre }} ({{ $inventario->estaAbierto() ? 'abierto' : 'cerrado' }})
                            </option>
                        @empty
                            <option value="">Sin periodos</option>
                        @endforelse
                    </select>
                </div>

                <div>
                    <label class="field-label">Centro de costos</label>
                    <div wire:ignore>
                        <select wire:model.live="centroCostosId" class="select" data-tom-select>
                            <option value="">Todos</option>
                            @foreach ($this->centrosCostos as $centroCostos)
                                <option value="{{ $centroCostos->id }}">
                                    {{ $centroCostos->codigo }} - {{ $centroCostos->descripcion }} ({{ $centroCostos->empresa->nombre }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="field-label">Estado</label>
                    <select wire:model.live="filtroEstado" class="select">
                        <option value="todos">Todos</option>
                        <option value="verificado">Verificado</option>
                        <option value="no_encontrado">No encontrado</option>
                        <option value="sobrante">Sobrante</option>
                    </select>
                </div>

                <div>
                    <label class="field-label">Buscar</label>
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="busqueda"
                        placeholder="Activo, placa o nombre..."
                        class="input"
                    />
                </div>
            </div>

            @if ($this->inventario && ! $this->inventario->estaAbierto())
                <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    Este periodo está cerrado: solo se puede consultar.
                </p>
            @endif
        </div>

        <div class="table-wrap card">
            <table class="dtable">
                <thead>
                    <tr>
                        <th>Activo</th>
                        <th>Placa</th>
                        <th>Denominación</th>
                        <th>Centro de costos</th>
                        <th>Estado</th>
                        <th>Ubicación / condición</th>
                        <th>Evidencia</th>
                        <th>Inventariado por</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->detalles ?? [] as $detalle)
                        @php($activo = $detalle->activo)
                        <tr wire:key="detalle-{{ $detalle->id }}">
                            <td class="font-medium text-ink-900">{{ $activo->numero_activo }}</td>
                            <td>{{ $activo->placa ?? '—' }}</td>
                            <td>{{ $activo->denominacion }}</td>
                            <td>{{ $activo->centroCostos ? "{$activo->centroCostos->codigo} - {$activo->centroCostos->empresa->nombre}" : '—' }}</td>
                            <td>
                                <span @class([
                                    'badge',
                                    'badge-green' => $detalle->estado === 'verificado',
                                    'badge-red' => $detalle->estado === 'no_encontrado',
                                    'badge-gray' => $detalle->estado === 'sobrante',
                                ])>
                                    {{ ucfirst(str_replace('_', ' ', $detalle->estado)) }}
                                </span>
                            </td>
                            <td>
                                <div>{{ $detalle->ubicacionCatalogo?->etiqueta ?? $detalle->ubicacion ?? '—' }}</div>
                                @if ($detalle->condicion)
                                    <div class="text-xs text-ink-500">{{ ucfirst($detalle->condicion) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="flex gap-2">
                                    @foreach (['equipo' => 'foto_equipo_path', 'placa' => 'foto_placa_path'] as $tipo => $columna)
                                        @if ($detalle->{$columna})
                                            @php($url = route('fotos.mostrar', [$detalle, $tipo]))
                                            @if (\Illuminate\Support\Str::endsWith($detalle->{$columna}, ['.jpg', '.jpeg', '.png']))
                                                <img
                                                    src="{{ $url }}"
                                                    alt="Foto {{ $tipo }}"
                                                    class="foto-thumb"
                                                    onclick="verFoto('{{ $url }}', '{{ ucfirst($tipo) }} — {{ $activo->numero_activo }}')"
                                                />
                                            @else
                                                <a href="{{ $url }}" target="_blank" class="foto-thumb flex items-center justify-center bg-ink-50 text-xs text-ink-500">
                                                    {{ ucfirst($tipo) }}
                                                </a>
                                            @endif
                                        @endif
                                    @endforeach
                                    @if (! $detalle->foto_equipo_path && ! $detalle->foto_placa_path)
                                        <span class="text-ink-400">—</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div>{{ $detalle->actualizadoPor?->name ?? '—' }}</div>
                                <div class="text-xs text-ink-500">{{ $detalle->updated_at?->format('Y-m-d H:i') }}</div>
                            </td>
                            <td class="text-right">
                                @if ($detalle->inventario_id === $this->inventario?->id && $this->inventario->estaAbierto())
                                    <button
                                        type="button"
                                        @click="(await confirmarSwal('¿Marcar el activo {{ $activo->numero_activo }} como NO inventariado? Se borrarán sus fotos y datos capturados. Esta acción no se puede deshacer.')) && $wire.marcarNoInventariado({{ $detalle->id }})"
                                        class="btn btn-danger btn-xs whitespace-nowrap"
                                    >
                                        Marcar no inventariado
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-6 text-center text-ink-400">
                                No hay activos inventariados con estos filtros.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->detalles)
            <div>{{ $this->detalles->links() }}</div>
        @endif
    </div>
</div>
