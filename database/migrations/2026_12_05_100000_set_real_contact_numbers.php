<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner supplied the company number 2026-12-05 (0575270141) for both calls and WhatsApp. It replaces only the
 * temporary +966 50 000 0000 or an empty value, so a number already entered in Settings › Contact details stays.
 */
return new class extends Migration
{
    private const NUMBER = '+966 57 527 0141';

    private const PLACEHOLDERS = [null, '', '+966 50 000 0000', '+966500000000'];

    public function up(): void
    {
        foreach (['phone', 'whatsapp'] as $key) {
            $setting = Setting::query()->firstOrNew(['group' => 'contact', 'key' => $key]);
            if ($setting->exists && ! in_array($setting->value, self::PLACEHOLDERS, true)) {
                continue;
            }
            $setting->value = self::NUMBER;
            $setting->save();
        }
    }

    public function down(): void
    {
        // Keeps the number: a rollback must not put the placeholder back on the live site.
    }
};
