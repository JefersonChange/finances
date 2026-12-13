<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * O QUE É: a imagem de uma página do documento, gerada na normalização (Spec 05 RN-06).
 * POR QUE EXISTE: o visualizador da revisão mostra estas imagens (PDF já vira PNG no backend) e o
 *   modelo local (F4) as lê.
 *
 * @property int $documento_id
 * @property int $numero
 * @property string $storage_path
 * @property int $largura
 * @property int $altura
 */
#[Fillable(['documento_id', 'numero', 'storage_path', 'largura', 'altura'])]
class DocumentoPagina extends Model
{
    protected $table = 'documento_paginas';

    // Chave primária composta (documento_id, numero): o Eloquent não a usa para buscar.
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;
}
