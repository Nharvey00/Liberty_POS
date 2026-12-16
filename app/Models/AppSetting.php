<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AppSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        if (!Schema::hasTable('app_settings')) {
            return $default;
        }

        $value = self::where('key', $key)->value('value');

        return $value !== null ? $value : $default;
    }

    public static function setValue(string $key, ?string $value, ?int $userId = null): self
    {
        return self::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $userId]
        );
    }

    /**
     * Retrieve the normalized Walk-In Promo configuration.
     *
     * @return array{enabled: bool, mode: string, value: float}
     */
    public static function walkinPromoConfig(): array
    {
        $enabledRaw = self::getValue('walkin_promo_enabled', '1');
        $modeRaw = strtolower(trim((string) self::getValue('walkin_promo_mode', 'fixed')));
        $valueRaw = self::getValue('walkin_promo_value', '25.00');

        $enabled = filter_var($enabledRaw, FILTER_VALIDATE_BOOLEAN);
        $mode = in_array($modeRaw, ['fixed', 'percentage'], true) ? $modeRaw : 'fixed';
        $value = is_numeric($valueRaw) ? max(0.0, (float) $valueRaw) : 0.0;

        if ($mode === 'percentage') {
            $value = min(100.0, $value);
        }

        return [
            'enabled' => $enabled,
            'mode'    => $mode,
            'value'   => round($value, 2),
        ];
    }
}
