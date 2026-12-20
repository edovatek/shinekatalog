<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PendingStoreClaim;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\User;
use App\Notifications\VerifyOwnerEmail;
use App\Services\StoreGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(private StoreGenerator $stores) {}

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'store_name' => ['required', 'string', 'min:2', 'max:120'],
            'legal_consent' => ['accepted'],
        ]);
        $email = Str::lower(trim($data['email']));
        $existing = User::where('email', $email)->first();

        if ($existing?->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['email' => ['An account already uses this email. Sign in instead.']]);
        }
        if ($existing && $existing->created_at->gt(now()->subHours(24))) {
            return response()->json([
                'code' => 'EMAIL_PENDING_VERIFICATION',
                'email' => $existing->email,
                'verification_required' => true,
                'message' => 'This account is already saved and waiting for confirmation. Use Resend verification email.',
            ], 409);
        }
        if ($existing) {
            $existing->delete();
        }

        $termsVersion = LegalDocument::where('slug','terms')->where('is_active',true)->value('version') ?: '2026-09-26';
        $privacyVersion = LegalDocument::where('slug','privacy')->where('is_active',true)->value('version') ?: '2026-09-26';
        [$user, $plainToken, $expiresAt] = DB::transaction(function () use ($data, $email, $termsVersion, $privacyVersion, $request) {
            $acceptedAt = now();
            $user = User::create([
                'name' => $data['name'],
                'email' => $email,
                'password' => $data['password'],
                'terms_version' => $termsVersion,
                'privacy_version' => $privacyVersion,
                'legal_accepted_at' => $acceptedAt,
                'legal_acceptance_ip' => $request->ip(),
            ]);
            LegalAcceptance::create(['user_id'=>$user->id,'terms_version'=>$termsVersion,'privacy_version'=>$privacyVersion,'source'=>'registration','ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,2000),'accepted_at'=>$acceptedAt]);

            PendingStoreClaim::create([
                'user_id' => $user->id,
                'store_name' => trim($data['store_name']),
                'desired_slug' => $this->stores->reserveSlug($data['store_name']),
                'expires_at' => now()->addHours(24),
            ]);

            [$plainToken, $expiresAt] = $this->replaceVerificationToken($user);
            return [$user, $plainToken, $expiresAt];
        });

        $deliveryFailed = false;
        try {
            $user->notify(new VerifyOwnerEmail($plainToken, $data['store_name']));
        } catch (Throwable $error) {
            report($error);
            $deliveryFailed = true;
        }

        return response()->json([
            'verification_required' => true,
            'email' => $user->email,
            'expires_at' => $expiresAt,
            'email_delivery_failed' => $deliveryFailed,
            'message' => $deliveryFailed
                ? 'Your account and store reservation are safe, but the verification email could not be delivered. Check your connection and mail settings, then use Resend verification email.'
                : 'Check your email to confirm ownership. Your store name is reserved for 24 hours.',
        ], 202);
    }

    public function verifyEmail(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);
        $tokenHash = hash('sha256', $data['token']);

        $user = DB::transaction(function () use ($tokenHash) {
            $verification = DB::table('email_verification_tokens')->where('token_hash', $tokenHash)->lockForUpdate()->first();
            abort_unless($verification, 422, 'This verification link is invalid or has already been used.');
            abort_if(now()->greaterThan($verification->expires_at), 410, 'This verification link has expired. Request a new email.');

            $user = User::lockForUpdate()->findOrFail($verification->user_id);
            $claim = PendingStoreClaim::where('user_id', $user->id)->lockForUpdate()->first();
            if ($claim && now()->greaterThan($claim->expires_at)) {
                abort(410, 'The 24-hour store reservation expired. Please generate the store again.');
            }

            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now(), 'last_login_at' => now()])->save();
            }
            if ($claim && ! $user->stores()->exists()) {
                $this->stores->create($user, $claim->store_name, $claim->desired_slug);
            }

            DB::table('email_verification_tokens')->where('user_id', $user->id)->delete();
            $claim?->delete();
            return $user;
        });

        return response()->json($this->authenticated($user));
    }

    public function resendVerification(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::where('email', Str::lower(trim($data['email'])))->first();

        if ($user && ! $user->hasVerifiedEmail() && $user->created_at->gt(now()->subHours(24))) {
            [$plainToken] = $this->replaceVerificationToken($user);
            $claim = PendingStoreClaim::where('user_id', $user->id)->first();
            try {
                $user->notify(new VerifyOwnerEmail($plainToken, $claim?->store_name));
            } catch (Throwable $error) {
                report($error);
                return response()->json(['message' => 'Your pending account is safe, but the email could not be delivered. Check your internet connection and SMTP settings, then try again.'], 503);
            }
        }

        return response()->json(['message' => 'If that pending account exists, a fresh verification email has been sent.']);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', Str::lower(trim($data['email'])))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }
        if (! $user->hasVerifiedEmail()) {
            return response()->json(['code' => 'EMAIL_UNVERIFIED', 'message' => 'Confirm your email before signing in.'], 403);
        }
        if ($user->account_status !== 'active') {
            throw ValidationException::withMessages(['email' => ['This account is suspended. Contact ShineKatalog support.']]);
        }

        return response()->json($this->authenticated($user));
    }

    public function me(Request $request) { return $request->user(); }
    public function logout(Request $request) { $request->user()->currentAccessToken()?->delete(); return response()->noContent(); }

    private function replaceVerificationToken(User $user): array
    {
        $plainToken = Str::random(64);
        $expiresAt = now()->addMinutes(60);
        DB::table('email_verification_tokens')->updateOrInsert(
            ['user_id' => $user->id],
            ['token_hash' => hash('sha256', $plainToken), 'expires_at' => $expiresAt, 'created_at' => now(), 'updated_at' => now()]
        );
        return [$plainToken, $expiresAt];
    }

    private function authenticated(User $user): array
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $user->tokens()->delete();
        return [
            'user' => $user->fresh(),
            'token' => $user->createToken('shinekatalog-owner', ['store:manage'], now()->addDays(30))->plainTextToken,
        ];
    }
}
