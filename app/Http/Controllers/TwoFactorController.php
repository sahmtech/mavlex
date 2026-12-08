<?php

namespace App\Http\Controllers;

use App\User;
use App\Utils\ModuleUtil;
use App\Utils\TwoFactorUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TwoFactorController extends Controller
{
    public function __construct(protected ModuleUtil $moduleUtil, protected TwoFactorUtil $twoFactor)
    {
    }

    public function index()
    {
        $user = $this->currentUser();
        $secret = null;
        $qr = null;

        if ($this->twoFactor->isEnabled() && ! $this->twoFactor->hasConfirmed($user)) {
            $secret = $this->twoFactor->decryptSecret($user);
            if ($secret) {
                $qr = \DNS2D::getBarcodePNG($this->twoFactor->provisioningUri($user, $secret), 'QRCODE', 6, 6);
            }
        }

        return view('user.two_factor', [
            'user' => $user,
            'enabled' => $this->twoFactor->isEnabled(),
            'confirmed' => $this->twoFactor->hasConfirmed($user),
            'paused' => $this->twoFactor->isPaused($user),
            'secret' => $secret,
            'qr' => $qr,
            'recoveryCodes' => session('two_factor_recovery_codes', []),
            'allowPause' => ! empty($this->twoFactor->settings()['allow_disable_2fa']),
            'pausePreview' => $this->twoFactor->pauseUntil(),
        ]);
    }

    public function prepare()
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        if (! $this->twoFactor->isEnabled()) {
            return $this->backWith(0, __('two_factor.not_enabled'));
        }

        $user = $this->currentUser();
        if ($this->twoFactor->hasConfirmed($user)) {
            return $this->backWith(0, __('two_factor.already_enabled'));
        }

        $secret = $this->twoFactor->generateSecret();
        $user->two_factor_secret = $this->twoFactor->encryptSecret($secret);
        $user->two_factor_confirmed_at = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_disabled_until = null;
        $user->two_factor_last_timestep = null;
        $user->save();

        return redirect()->route('two-factor.setup');
    }

    public function confirm(Request $request)
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $request->validate([
            'code' => 'required|string|max:12',
        ]);

        if (! $this->twoFactor->isEnabled()) {
            return $this->backWith(0, __('two_factor.not_enabled'));
        }

        try {
            $user = $this->currentUser();
            if ($this->twoFactor->hasConfirmed($user)) {
                return $this->backWith(0, __('two_factor.already_enabled'));
            }

            if (! $this->twoFactor->verifyUserCode($user, $request->input('code'))) {
                return back()->withErrors(['code' => __('two_factor.invalid_code')]);
            }

            $codes = $this->twoFactor->generateRecoveryCodes();
            $user->two_factor_confirmed_at = now();
            $user->two_factor_disabled_until = null;
            $user->two_factor_recovery_codes = $this->twoFactor->hashedRecoveryCodes($codes);
            $user->save();

            return redirect()
                ->route('two-factor.setup')
                ->with('two_factor_recovery_codes', $codes)
                ->with('status', [
                    'success' => 1,
                    'msg' => __('two_factor.enabled_success'),
                ]);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->backWith(0, __('messages.something_went_wrong'));
        }
    }

    public function disable(Request $request)
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $request->validate([
            'current_password' => 'required|string',
            'code' => 'required|string|max:32',
        ]);

        $user = $this->currentUser();
        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('two_factor.wrong_password')]);
        }

        $valid = $this->twoFactor->verifyUserCode($user, $request->input('code'))
            || $this->twoFactor->consumeRecoveryCode($user, $request->input('code'));

        if (! $valid) {
            return back()->withErrors(['code' => __('two_factor.invalid_code')]);
        }

        $this->twoFactor->clear($user);

        return $this->backWith(1, __('two_factor.disabled_success'));
    }

    public function recovery(Request $request)
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $request->validate([
            'current_password' => 'required|string',
        ]);

        $user = $this->currentUser();
        if (! $this->twoFactor->hasConfirmed($user)) {
            return $this->backWith(0, __('two_factor.disabled'));
        }

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('two_factor.wrong_password')]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->two_factor_recovery_codes = $this->twoFactor->hashedRecoveryCodes($codes);
        $user->save();

        return redirect()
            ->route('two-factor.setup')
            ->with('two_factor_recovery_codes', $codes)
            ->with('status', [
                'success' => 1,
                'msg' => __('two_factor.recovery_regenerated'),
            ]);
    }

    public function pause(Request $request)
    {
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        $request->validate([
            'current_password' => 'required|string',
            'code' => 'required|string|max:12',
        ]);

        if (empty($this->twoFactor->settings()['allow_disable_2fa'])) {
            return $this->backWith(0, __('two_factor.pause_not_allowed'));
        }

        $user = $this->currentUser();
        if (! $this->twoFactor->hasConfirmed($user)) {
            return $this->backWith(0, __('two_factor.disabled'));
        }

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors(['current_password' => __('two_factor.wrong_password')]);
        }

        if (! $this->twoFactor->verifyUserCode($user, $request->input('code'))) {
            return back()->withErrors(['code' => __('two_factor.invalid_code')]);
        }

        $until = $this->twoFactor->pauseUntil();
        $user->two_factor_disabled_until = $until;
        $user->save();

        return $this->backWith(1, __('two_factor.paused_success', [
            'time' => $until->format('Y-m-d H:i'),
        ]));
    }

    protected function currentUser(): User
    {
        return User::findOrFail(auth()->id());
    }

    protected function backWith(int $success, string $message)
    {
        return redirect()->route('two-factor.setup')->with('status', [
            'success' => $success,
            'msg' => $message,
        ]);
    }
}
