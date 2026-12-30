<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Rules\ReCaptcha;
use App\Rules\Turnstile;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\LoginEligibility;
use App\Utils\LoginSecurityUtil;
use App\Utils\TurnstileUtil;
use App\Utils\TwoFactorUtil;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;


class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil)
    {
        $this->middleware('guest')->except('logout');
        $this->businessUtil = $businessUtil;
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Change authentication from email to username
     *
     * @return void
     */
    public function username()
    {
        return 'username';
    }

    public function logout()
    {
        $user = auth()->user();
        if ($user) {
            $this->businessUtil->activityLog($user, 'logout');
            try {
                app(\App\Utils\SessionTracker::class)->markEnded(request()->session()->getId());
            } catch (\Throwable $e) {
                \Log::warning('Session end skipped: '.$e->getMessage());
            }
        }

        request()->session()->flush();
        \Auth::logout();

        return redirect('/login');
    }

    /**
     * The user has been authenticated.
     * Check if the business is active or not.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $user
     * @return mixed
     */
    protected function attemptLogin(Request $request)
    {
        $user = User::where('username', $request->input($this->username()))->first();
        if ($user && app(LoginSecurityUtil::class)->isLocked($user)) {
            return false;
        }

        return $this->guard()->attempt(
            $this->credentials($request),
            $request->boolean('remember')
        );
    }

    protected function sendFailedLoginResponse(Request $request)
    {
        $user = User::where('username', $request->input($this->username()))->first();
        $security = app(LoginSecurityUtil::class);

        if ($user && $security->isLocked($user)) {
            throw ValidationException::withMessages([
                $this->username() => [__('login_security.account_locked', [
                    'time' => \Carbon\Carbon::parse($user->login_locked_until)->format('Y-m-d H:i'),
                ])],
            ]);
        }

        if ($user && $security->registerFailure($user)) {
            $user->refresh();

            throw ValidationException::withMessages([
                $this->username() => [__('login_security.locked_now', [
                    'time' => \Carbon\Carbon::parse($user->login_locked_until)->format('Y-m-d H:i'),
                ])],
            ]);
        }

        throw ValidationException::withMessages([
            $this->username() => [trans('auth.failed')],
        ]);
    }

    protected function authenticated(Request $request, $user)
    {
        app(LoginSecurityUtil::class)->clearFailures($user);

        $rejection = app(LoginEligibility::class)->rejectionMessage($user);
        if ($rejection !== null) {
            \Auth::logout();

            return redirect('/login')->with('status', [
                'success' => 0,
                'msg' => $rejection,
            ]);
        }

        $twoFactor = app(TwoFactorUtil::class);
        if ($twoFactor->needsChallenge($user)) {
            $remember = $request->boolean('remember');
            \Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('two_factor.user_id', $user->id);
            $request->session()->put('two_factor.remember', $remember);

            return redirect()->route('two-factor.challenge');
        }

        $this->businessUtil->activityLog($user, 'login', null, [], false, $user->business_id);

        if ($twoFactor->mustSetup($user)) {
            return redirect()->route('two-factor.setup');
        }
    }

    protected function redirectTo()
    {
        $user = \Auth::user();
        if (! $user->can('superadmin') && ! $user->can('dashboard.data') && $user->can('sell.create')) {
            return '/pos/create';
        }

        if ($user->user_type == 'user_customer') {
            return 'contact/contact-dashboard';
        }

        return '/home';
    }

    public function validateLogin(Request $request)
    {
        $rules = [
            $this->username() => 'required|string',
            'password' => 'required|string',
        ];

        if (app(TurnstileUtil::class)->isActive()) {
            $rules['cf-turnstile-response'] = ['required', new Turnstile];
        } elseif (config('constants.enable_recaptcha')) {
            $rules['g-recaptcha-response'] = ['required', new ReCaptcha];
        }

        $this->validate($request, $rules, [
            'cf-turnstile-response.required' => __('turnstile.required'),
        ]);
    }

}
