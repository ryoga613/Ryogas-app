<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 重要事項説明書のひな形。全部の会社で共通なので、会社ごとのスコープは付けない
 *
 * @property int $id
 * @property string $name
 * @property string $view_name
 * @property list<array<string, mixed>> $fields
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DisclosureTemplate extends Model
{
    /** @var list<string> */
    protected $fillable = ['name', 'view_name', 'fields', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fields' => 'array', // JSON を配列で読み書きする
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<DisclosureDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(DisclosureDocument::class);
    }
}
