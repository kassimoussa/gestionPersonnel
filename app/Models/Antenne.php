<?php

namespace App\Models;

use Database\Factories\AntenneFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lieu de travail d'un employé : le siège ou une antenne régionale. C'est une simple information de
 * rattachement géographique, distincte de l'unité de l'organigramme (le service) et sans effet sur les droits.
 */
class Antenne extends Model
{
    /** @use HasFactory<AntenneFactory> */
    use HasFactory;

    protected $fillable = ['nom', 'localite', 'actif'];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function employes(): HasMany
    {
        return $this->hasMany(Employe::class);
    }

    /**
     * Les antennes encore proposées dans le formulaire d'un employé.
     *
     * @param  Builder<Antenne>  $query
     */
    public function scopeActives(Builder $query): void
    {
        $query->where('actif', true);
    }
}
