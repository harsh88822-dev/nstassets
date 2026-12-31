<?php

namespace App\Models;

use App\Models\Concerns\PresentsCatalog;
use App\Models\Concerns\TracksActor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use PresentsCatalog, SoftDeletes, TracksActor;

    protected $fillable = ['parent_id', 'type', 'name', 'state', 'city', 'code', 'address', 'status'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    public function catalogFields(): array
    {
        return ['parent_id', 'type', 'name', 'state', 'city', 'code', 'address', 'status'];
    }

    public function displayLabel(): string
    {
        $name = trim((string) $this->name);
        $full = self::labelFromParts($this->address, $this->city, $this->state);

        if ($name !== '' && ($full === '' || strcasecmp($name, $full) !== 0)) {
            return $name;
        }

        $short = self::shortLabel($this->address, $this->city, $this->state);

        return $short !== '' ? $short : $name;
    }

    public static function shortLabel(mixed $address, mixed $city, mixed $state): string
    {
        $address = trim((string) $address);
        if ($address !== '') {
            $first = trim(explode(',', $address, 2)[0]);
            if ($first !== '') {
                return $first;
            }
        }

        $city = trim((string) $city);
        if ($city !== '') {
            return $city;
        }

        return trim((string) $state);
    }

    public static function labelFromParts(mixed $address, mixed $city, mixed $state): string
    {
        $parts = [];
        foreach ([$address, $city, $state] as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $tokens = [];
            foreach ($parts as $existing) {
                foreach (explode(',', $existing) as $token) {
                    $tokens[] = mb_strtolower(trim($token));
                }
            }
            if (in_array(mb_strtolower($part), $tokens, true)) {
                continue;
            }
            $parts[] = $part;
        }

        return implode(', ', $parts);
    }

    public function catalogRelations(): array
    {
        return ['parent'];
    }
}
