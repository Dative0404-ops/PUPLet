<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One stored setting override.
 *
 * The row is deliberately dumb — a key and a text value — because the knowledge
 * of what each key means (its type, its default and its copy) belongs to
 * `App\Services\SettingService`. This model exists so the service has something
 * to read and write, not to be used on its own.
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];
}
