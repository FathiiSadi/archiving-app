<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Sign in with Google". Google only proves who the person is: the account itself must
 * already exist (created by an admin) and be active. Nobody can register through Google.
 */
class GoogleLoginController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        abort_unless(self::isConfigured(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        abort_unless(self::isConfigured(), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->fail('تعذّر إكمال تسجيل الدخول عبر Google، حاول مرة أخرى.');
        }

        $email = Str::lower((string) $google->getEmail());
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);

        if ($email === '' || ! $verified) {
            return $this->fail('حساب Google هذا لا يحتوي على بريد إلكتروني موثّق.');
        }

        $user = User::query()->where('google_id', $google->getId())->first()
            ?? User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if (! $user || ! $user->is_active) {
            return $this->fail('لا يوجد حساب مفعّل بهذا البريد. اطلب من مدير النظام إضافة حسابك أولًا.');
        }

        if ($user->google_id === null) {
            $user->forceFill(['google_id' => $google->getId()])->save();
        }

        auth()->login($user, remember: true);
        session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public static function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    private function fail(string $message): RedirectResponse
    {
        Notification::make()->danger()->title($message)->persistent()->send();

        return redirect()->to(Filament::getPanel('admin')->getLoginUrl());
    }
}
