<?php

namespace App\Modules\Addons\GestionRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Credenciales SSH de una OLT, cifradas con APP_KEY; nunca se serializan ni se registran (#1681). */
class OltCredencial extends Model
{
    protected $table = 'olt_credenciales';

    protected $fillable = ['olt_id', 'puerto'];

    protected $hidden = ['usuario_cifrado', 'password_cifrado'];

    public function setUsuarioAttribute(string $v): void
    {
        $this->attributes['usuario_cifrado'] = Crypt::encryptString($v);
    }

    public function setPasswordAttribute(string $v): void
    {
        $this->attributes['password_cifrado'] = Crypt::encryptString($v);
    }

    public function getUsuarioAttribute(): string
    {
        return $this->descifrar('usuario_cifrado');
    }

    public function getPasswordAttribute(): string
    {
        return $this->descifrar('password_cifrado');
    }

    private function descifrar(string $col): string
    {
        try {
            return Crypt::decryptString($this->attributes[$col] ?? '');
        } catch (\Throwable) {
            return '';
        }
    }
}
