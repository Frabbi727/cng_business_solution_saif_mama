<?php

namespace App\Actions\Settings;

use App\Enums\LogAction;
use App\Enums\ProductKind;
use App\Models\Part;
use App\Models\ShopSetting;
use App\Services\ActivityLogger;
use App\Services\LogoProcessor;
use App\Support\BanglaText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateShopSettings
{
    public function __construct(private LogoProcessor $logos, private ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?UploadedFile $logo = null, bool $removeLogo = false): void
    {
        Gate::authorize('owner');

        $data = array_map(fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim(BanglaText::normalize($value))) : $value, $data);
        $newLogo = $logo === null ? null : $this->logos->process($logo);

        if ($newLogo !== null || $removeLogo) {
            $data['logo_path'] = $newLogo;
        }

        try {
            $oldLogo = DB::transaction(function () use ($data): ?string {
                $settings = ShopSetting::query()->lockForUpdate()->findOrFail(1);
                $before = $settings->attributesToArray();
                $settings->fill($data);
                $changed = array_keys($settings->getDirty());

                if (in_array('sells_spare_parts', $changed, true) && ! $settings->sells_spare_parts && Part::query()->ofKind(ProductKind::Spare)->where('qty_on_hand', '>', 0)->exists()) {
                    throw ValidationException::withMessages(['sells_spare_parts' => __('settings.spare_parts_in_stock')]);
                }

                if ($changed === []) {
                    return null;
                }

                $settings->save();
                $this->logger->record(
                    LogAction::Updated,
                    $settings,
                    'log.settings.updated',
                    [],
                    array_intersect_key($before, array_flip($changed)),
                    array_intersect_key($settings->attributesToArray(), array_flip($changed)),
                );

                return in_array('logo_path', $changed, true) ? $before['logo_path'] : null;
            });
        } catch (Throwable $exception) {
            if ($newLogo !== null) {
                Storage::disk('public')->delete($newLogo);
            }

            throw $exception;
        }

        if ($oldLogo !== null) {
            Storage::disk('public')->delete($oldLogo);
        }
    }
}
