<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\LoginEligibility;
use App\Utils\TwoFactorUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TwoFactorChallengeController extends Controller
{
    public function __construct(
        protected TwoFactorUtil $twoFactor,
        protected LoginEligibility $loginEligibility,
        protected BusinessUtil $businessUtil
    ) {
    }

    public function create(Request $request)
    {
        if (! $request->session()->has('two_factor.user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two_factor_challenge');
    }

    public function store(Request $request)
    {
        $request->validate([
            'code' => 'required|string|max:32',
        ]);

        $user = User::find($request->session()->get('two_factor.user_id'));
        if (! $user) {
            $this->clearPending($request);

            return redirect()->route('login');
        }

        $rejection = $this->loginEligibility->rejectionMessage($user);
        if ($rejection !== null) {
            $this->clearPending($request);

            return redirect('/login')->with('status', [
                'success' => 0,
                'msg' => $rejection,
            ]);
        }

        $valid = $this->twoFactor->verifyUserCode($user, $request->input('code'))
            || $this->twoFactor->consumeRecoveryCode($user, $request->input('code'));

        if (! $valid) {
            return back()->withErrors([
                'code' => __('two_factor.invalid_code'),
            ]);
        }

        $remember = (bool) $request->session()->pull('two_factor.remember');
        $request->session()->forget('two_factor.user_id');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        $this->businessUtil->activityLog($user, 'login', null, [], false, $user->business_id);

        return redirect()->to($this->twoFactor->redirectPath($user));
    }

    public function cancel(Request $request)
    {
        $this->clearPending($request);

        return redirect()->route('login');
    }

    protected function clearPending(Request $request): void
    {
        $request->session()->forget(['two_factor.user_id', 'two_factor.remember']);
    }
}
