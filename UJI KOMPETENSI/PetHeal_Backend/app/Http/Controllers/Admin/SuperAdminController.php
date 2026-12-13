<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\StrictEmail;
use App\Services\LoginSecurityService;
use App\Services\SuperAdminManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengelolaan akun super admin dari web (super_admin only).
 *
 * Controller sengaja tipis: seluruh aturan bisnis dan penulisan audit berada di
 * SuperAdminManagementService, sedangkan penjagaan akses berada di middleware
 * RequireSuperAdminManagementAccess. Yang tersisa di sini hanya validasi input
 * dan penyusunan respons.
 */
class SuperAdminController extends Controller
{
    private const UNLOCK_FAILURES = 'superadmin.management.failures';

    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly SuperAdminManagementService $service,
        private readonly LoginSecurityService $loginSecurity,
    ) {}

    public function index(Request $request): View
    {
        $accounts = User::query()
            ->where('role', 'super_admin')
            ->orderByRaw('disabled_at IS NOT NULL')
            ->orderBy('name')
            ->get([
                'id', 'name', 'email', 'phone', 'disabled_at',
                'two_factor_confirmed_at', 'last_login_at', 'last_login_ip', 'created_at',
            ]);

        return view('admin.super-admins.index', [
            'accounts' => $accounts,
            'stats' => $this->service->statistics(),
            'secondsLeft' => $this->service->secondsLeft($request),
            'ttlMinutes' => (int) config('superadmin.reauth_ttl_minutes', 15),
            'maxAccounts' => (int) config('superadmin.max_accounts', 10),
            'currentUserId' => (int) $request->user()->id,
            'ipRestricted' => (array) config('superadmin.allowed_ips', []) !== [],
        ]);
    }

    // ---------------------------------------------------------------------
    // Langkah tambahan
    // ---------------------------------------------------------------------

    public function showUnlock(Request $request): View|RedirectResponse
    {
        // Sama seperti halaman utama: bukan super_admin → 404, bukan 403, agar
        // keberadaan halaman ini tidak terungkap.
        abort_unless($request->user()?->role === 'super_admin', 404);

        if ($this->service->isUnlocked($request)) {
            return redirect()->route('admin.super-admins.index');
        }

        return view('admin.super-admins.unlock', [
            'email' => (string) $request->user()->email,
            'ttlMinutes' => (int) config('superadmin.reauth_ttl_minutes', 15),
            'failures' => (int) $request->session()->get(self::UNLOCK_FAILURES, 0),
            'maxAttempts' => max(self::MAX_ATTEMPTS, (int) config('superadmin.max_unlock_failures', self::MAX_ATTEMPTS)),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user && $user->role === 'super_admin', 404);

        $data = $request->validate([
            'password' => ['required', 'string', 'max:128'],
            'code' => ['required', 'string', 'size:6'],
        ], [
            'code.size' => __('admin.super_admins.unlock.code_invalid'),
        ]);

        $code = preg_replace('/\D/', '', (string) $data['code']) ?? '';
        $result = $this->service->verifyStepUp($user, (string) $data['password'], $code);

        if (! $result['ok']) {
            return $this->rejectUnlock($request, $user, (string) $result['reason']);
        }

        $request->session()->forget(self::UNLOCK_FAILURES);
        $this->loginSecurity->clear((string) $user->email);
        $this->service->markUnlocked($request, $user);
        $this->service->logUnlocked($user);

        return redirect()
            ->route('admin.super-admins.index')
            ->with('success', __('admin.super_admins.unlock.success', [
                'minutes' => (int) config('superadmin.reauth_ttl_minutes', 15),
            ]));
    }

    public function lock(Request $request): RedirectResponse
    {
        $this->service->lock($request);
        $this->service->logLocked($request->user());

        return redirect()
            ->route('admin.super-admins.unlock')
            ->with('success', __('admin.super_admins.unlock.locked'));
    }

    // ---------------------------------------------------------------------
    // Aksi pengelolaan
    // ---------------------------------------------------------------------

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[\pL\pN .,\'\-()]+$/u'],
            'email' => ['required', 'string', 'max:254', new StrictEmail, Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'acknowledge' => ['required', 'accepted'],
        ], [
            'name.regex' => __('admin.super_admins.validation.name_invalid'),
            'email.unique' => __('admin.super_admins.validation.email_taken'),
            'acknowledge.accepted' => __('admin.super_admins.validation.acknowledge'),
        ]);

        $result = $this->service->create($request->user(), [
            'name' => trim($data['name']),
            'email' => StrictEmail::normalize((string) $data['email']),
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
        ]);

        return redirect()
            ->route('admin.super-admins.index')
            ->with('success', __('admin.super_admins.flash.created', ['email' => $result['user']->email]))
            ->with('generated_password', $result['password'])
            ->with('generated_for', $result['user']->email)
            ->with('generated_kind', 'create');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->assertTarget($user);
        $this->confirmTarget($request, $user);

        $password = $this->service->resetPassword($request->user(), $user);

        return redirect()
            ->route('admin.super-admins.index')
            ->with('success', __('admin.super_admins.flash.password_reset', ['email' => $user->email]))
            ->with('generated_password', $password)
            ->with('generated_for', $user->email)
            ->with('generated_kind', 'reset');
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->assertTarget($user);
        $this->confirmTarget($request, $user);

        $this->service->resetTwoFactor($request->user(), $user);

        return redirect()
            ->route('admin.super-admins.index')
            ->with('success', __('admin.super_admins.flash.two_factor_reset', ['email' => $user->email]));
    }

    public function toggleDisabled(Request $request, User $user): RedirectResponse
    {
        $this->assertTarget($user);
        $this->confirmTarget($request, $user);

        $disabled = $this->service->toggleDisabled($request->user(), $user);

        return redirect()
            ->route('admin.super-admins.index')
            ->with('success', $disabled
                ? __('admin.super_admins.flash.disabled', ['email' => $user->email])
                : __('admin.super_admins.flash.enabled', ['email' => $user->email]));
    }

    // ---------------------------------------------------------------------
    // Internal
    // ---------------------------------------------------------------------

    private function rejectUnlock(Request $request, User $user, string $reason): RedirectResponse
    {
        $failures = (int) $request->session()->get(self::UNLOCK_FAILURES, 0) + 1;
        $request->session()->put(self::UNLOCK_FAILURES, $failures);

        // Kegagalan langkah tambahan ikut dihitung oleh penguncian login: kalau
        // sandi terus salah, akun tetap terkunci walau penyerang punya sesi.
        $this->loginSecurity->recordFailure(
            $request,
            (string) $user->email,
            $user->id,
            'superadmin_unlock_'.$reason
        );

        $max = max(self::MAX_ATTEMPTS, (int) config('superadmin.max_unlock_failures', self::MAX_ATTEMPTS));

        if ($failures >= $max) {
            $this->service->logDenied($user, 'super_admin.management.lockout', 'too_many_step_up_failures', [
                'failures' => $failures,
            ]);

            $this->service->lock($request);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors([
                'email' => __('admin.super_admins.unlock.lockout'),
            ]);
        }

        $this->service->logDenied($user, 'super_admin.management.step_up_failed', $reason, [
            'failures' => $failures,
        ]);

        return back()
            ->withErrors(['password' => __('admin.super_admins.unlock.invalid', [
                'remaining' => max(0, $max - $failures),
            ])])
            ->onlyInput('email');
    }

    private function assertTarget(User $user): void
    {
        abort_unless($user->role === 'super_admin', 404);
    }

    /**
     * Aksi destruktif wajib menyebut ulang email target. Salah ketik pada tabel
     * tidak boleh berujung pada reset akun yang salah.
     */
    private function confirmTarget(Request $request, User $target): void
    {
        $data = $request->validate([
            'confirm_email' => ['required', 'string', 'max:254'],
            'acknowledge' => ['required', 'accepted'],
        ], [
            'acknowledge.accepted' => __('admin.super_admins.validation.acknowledge'),
        ]);

        if (strcasecmp(trim((string) $data['confirm_email']), (string) $target->email) !== 0) {
            throw ValidationException::withMessages([
                'confirm_email' => __('admin.super_admins.validation.confirm_mismatch'),
            ]);
        }
    }
}
