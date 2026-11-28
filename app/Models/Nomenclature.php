<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Nomenclature extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'client_id'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function scopeNotUsed($query)
    {
        return $query->whereNull('client_id');
    }

    /**
     * #1929 — libres y asignables: sin cliente y, si nacieron de una caja del mapa, solo cuando esa caja
     * existe y ya está en Red (en Proyectos o con la caja borrada quedan reservadas).
     */
    public function scopeAsignables($query)
    {
        return $query->whereNull('nomenclatures.client_id')->where(function ($q) {
            $q->whereNull('nomenclatures.mapared_layer_id')->orWhereIn('nomenclatures.mapared_layer_id',
                fn ($s) => $s->select('id')->from('mapared_layers')->where('classification', 'network'));
        });
    }

    public function estaReservada(): bool
    {
        return $this->mapared_layer_id !== null
            && ! \Illuminate\Support\Facades\DB::table('mapared_layers')->where('id', $this->mapared_layer_id)->where('classification', 'network')->exists();
    }

    public function scopeFilters($query, $columns, $search = null, $filter = null)
    {
        if (isset($search)) {
            $query->where(function ($query) use ($search, $columns) {
                foreach ($columns as $value) {
                    if ($value !== 'action') {
                        $query->orWhere($value, 'like', '%' . $search . '%');
                    }
                }
            });
        }
        return $query;
    }
}
