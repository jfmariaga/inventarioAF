<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activo extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero_activo',
        'denominacion',
        'fecha_capitalizacion',
        'placa',
        'ubicacion_original',
        'centro_costos_id',
        'origen',
        'creado_por',
    ];

    protected $casts = [
        'fecha_capitalizacion' => 'date',
    ];

    public function centroCostos(): BelongsTo
    {
        return $this->belongsTo(CentroCostos::class, 'centro_costos_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Un activo padre es el principal de su grupo: su número termina en "-0"
     * (p. ej. 23084-0). Sus hijos/componentes comparten la base y tienen un
     * sufijo mayor (23084-1, 23084-2...).
     */
    public function esPadre(): bool
    {
        return (bool) preg_match('/^(.+)-0+$/', (string) $this->numero_activo);
    }

    public function baseNumero(): ?string
    {
        return preg_match('/^(.+)-\d+$/', (string) $this->numero_activo, $coincidencia)
            ? $coincidencia[1]
            : null;
    }

    /**
     * Hijos del activo padre (mismo número base, sufijo mayor a 0), ordenados
     * por sufijo. Vacío si el activo no es padre.
     */
    public function hijos(): Collection
    {
        if (! $this->esPadre()) {
            return new Collection;
        }

        $base = $this->baseNumero();
        $baseEscapada = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $base);

        return static::with('centroCostos')
            ->where('numero_activo', 'like', "{$baseEscapada}-%")
            ->where('id', '!=', $this->id)
            ->get()
            ->filter(function (Activo $hijo) use ($base) {
                $sufijo = substr($hijo->numero_activo, strlen($base) + 1);

                return ctype_digit($sufijo) && (int) $sufijo > 0;
            })
            ->sortBy(fn (Activo $hijo) => (int) substr($hijo->numero_activo, strlen($base) + 1))
            ->values();
    }

    public function inventarioDetalles(): HasMany
    {
        return $this->hasMany(InventarioDetalle::class);
    }
}
