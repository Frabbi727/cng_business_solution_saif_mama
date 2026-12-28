<?php

namespace App\Livewire\Settings;

use App\Enums\LogAction;
use App\Livewire\Concerns\OwnerOnly;
use App\Services\ActivityLogger;
use App\Services\BackupRestorer;
use App\Services\ShopBackups;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The backups of the shop: make, download, upload, and go back to one.
 */
class BackupPage extends Component
{
    use OwnerOnly, WithFileUploads;

    private const MAX_TRIES = 5;

    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    /** The backup to go back to. */
    #[Locked]
    public ?string $restoring = null;

    public string $password = '';

    public function make(ShopBackups $backups, ActivityLogger $logger): void
    {
        $this->resetErrorBag();

        try {
            $name = $backups->create();
        } catch (Throwable $problem) {
            report($problem);
            $this->addError('backup', __('backup.failed'));

            return;
        }

        $logger->record(LogAction::Created, null, 'log.backup.created', ['name' => $name]);
        $this->dispatch('toast', message: __('backup.made'));
    }

    public function updatedUpload(ShopBackups $backups, ActivityLogger $logger): void
    {
        $this->resetErrorBag();
        $this->validate(['upload' => ['required', 'file']]);

        try {
            $name = $backups->add($this->upload->getRealPath());
        } finally {
            $this->upload->delete();
            $this->reset('upload');
        }

        $logger->record(LogAction::Created, null, 'log.backup.uploaded', ['name' => $name]);
        $this->dispatch('toast', message: __('backup.uploaded'));
    }

    public function download(string $name, ShopBackups $backups, ActivityLogger $logger): BinaryFileResponse
    {
        $path = $backups->path($name);
        $logger->record(LogAction::Exported, null, 'log.backup.downloaded', ['name' => $name]);

        return response()->download($path);
    }

    public function start(string $name, ShopBackups $backups): void
    {
        $this->stop();
        $backups->path($name);
        $this->restoring = $name;
    }

    public function stop(): void
    {
        $this->resetErrorBag();
        $this->reset('restoring', 'password');
    }

    public function restore(ShopBackups $backups, BackupRestorer $restorer, ActivityLogger $logger): void
    {
        $this->resetErrorBag();
        $backup = $backups->all()->firstWhere('name', $this->restoring);

        if ($backup === null) {
            $this->stop();
            $this->addError('backup', __('backup.gone'));

            return;
        }

        $this->checkPassword();
        $user = Auth::user();

        try {
            $restorer->restore($backup['name']);
        } catch (Throwable $problem) {
            $this->stop();

            if ($problem instanceof ValidationException) {
                throw $problem;
            }

            report($problem);
            $this->addError('backup', __('backup.restore_failed'));

            return;
        }

        // This user may not exist in the old data, so the log names them in words.
        $date = $backup['made_at']->format('d/m/Y H:i');
        Auth::logoutCurrentDevice();
        $logger->record(LogAction::Updated, null, 'log.backup.restored', ['user' => $user->name, 'date' => $date]);
        session()->invalidate();
        session()->regenerateToken();
        session()->put('locale', $user->locale);
        session()->flash('status', __('backup.restored', ['date' => $date]));
        $this->redirectRoute('login');
    }

    private function checkPassword(): void
    {
        $key = 'restore|'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages(['password' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        if (! Hash::check($this->password, Auth::user()->password)) {
            RateLimiter::hit($key);
            $this->reset('password');

            throw ValidationException::withMessages(['password' => __('backup.wrong_password')]);
        }

        RateLimiter::clear($key);
    }

    public function render(ShopBackups $backups): View
    {
        $all = $backups->all();

        return view('livewire.settings.backup-page', [
            'backups' => $all,
            'chosen' => $all->firstWhere('name', $this->restoring),
            'nightlyIsMissing' => $backups->nightlyIsMissing(),
        ])->title(__('menu.settings_backup'));
    }
}
