<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * @property string $provider_name
 * @property string $api_key Decrypted value; the database stores ciphertext.
 * @property int $priority
 * @property string $status
 */
class AiCredential extends Model
{
    protected $table = 'kredensial_ai';

    protected $fillable = [
        'provider_name',
        'api_key',
        'priority',
        'status',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function apiKey(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => Crypt::decryptString($value),
            set: fn (string $value): string => Crypt::encryptString($value),
        );
    }
}
