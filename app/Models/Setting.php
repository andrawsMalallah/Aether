<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing administrators can change inside Aether. */
class Setting extends Model
{
    public const REGISTRATION_OPEN = 'registration_open';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['key', 'value'];

    /** Whether people can create an account. They can until an administrator closes it. */
    public static function registrationOpen(): bool
    {
        return self::query()->find(self::REGISTRATION_OPEN)?->getAttribute('value') !== false;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
