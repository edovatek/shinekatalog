<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use App\Notifications\TeamInvitation;
use App\Services\PlanService;
use App\Services\StoreAccess;
use App\Services\StoreTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Store team (V35/V36): seven-day single-use invitations, role presets and
 * per-member permissions. Route middleware checks team.view / team.invite /
 * team.manage; this controller adds the rules a route cannot express.
 */
class StoreMemberController extends Controller
{
    private const INVITE_DAYS = 7;

    public function __construct(private StoreAccess $access, private PlanService $plans) {}

    public function index(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);

        return response()->json([
            'owner' => $owned->owner()->first(['id', 'name', 'email']),
            'members' => $owned->members()->orderBy('users.name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->pivot->role,
                    'permissions' => $this->decode($u->pivot->permissions),
                    'joined_at' => $u->pivot->joined_at,
                ])->values(),
            'invitations' => $this->pending($owned)->orderByDesc('id')->get()
                ->map(fn ($i) => $this->invitationRow($i))->values(),
            'roles' => StoreTeam::roles(),
            'permission_catalog' => StoreTeam::CATALOG,
        ]);
    }

    public function invite(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $this->validateRole($request, ['email' => ['required', 'email:rfc', 'max:255']]);
        $email = Str::lower(trim($data['email']));
        $permissions = $this->grantable($request->user(), $owned, $data['permissions']);

        $owner = $owned->owner()->first();
        if ($owner && Str::lower($owner->email) === $email) {
            throw ValidationException::withMessages(['email' => ['The store owner already has full access.']]);
        }
        if ($owned->members()->whereRaw('LOWER(users.email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => ['This person is already on the team. Edit their permissions instead.']]);
        }
        if ($this->pending($owned)->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => ['An invitation is already waiting for this email. Resend it instead.']]);
        }
        $limit = $this->plans->limit($owned, 'admins') ?? 1;
        if (1 + $owned->members()->count() + $this->pending($owned)->count() >= $limit) {
            return $this->plans->limitResponse($owned, "The {$owned->plan} plan supports {$limit} account(s) including the owner.");
        }

        $token = Str::random(48);
        $id = DB::table('store_invitations')->insertGetId([
            'store_id' => $owned->id,
            'email' => $email,
            'role' => $data['role'],
            'permissions' => json_encode($permissions),
            'token_hash' => hash('sha256', $token),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(self::INVITE_DAYS),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->sendInvite($email, $token, $owned, $request->user(), $data['role']);
        $this->audit($request, 'team.invite', $id, null, ['email' => $email, 'role' => $data['role'], 'permissions' => $permissions]);

        return response()->json($this->invitationRow(DB::table('store_invitations')->find($id)), 201);
    }

    public function updateMember(Request $request, int $store, int $user)
    {
        $owned = $this->access->find($request->user(), $store);
        abort_if($user === (int) $request->user()->id, 422, 'You cannot change your own permissions.');
        $member = $owned->members()->whereKey($user)->firstOrFail();
        $data = $this->validateRole($request);
        $permissions = $this->grantable($request->user(), $owned, $data['permissions']);

        $old = ['role' => $member->pivot->role, 'permissions' => $this->decode($member->pivot->permissions)];
        $owned->members()->updateExistingPivot($user, ['role' => $data['role'], 'permissions' => json_encode($permissions)]);
        $this->audit($request, 'team.update', $user, $old, ['role' => $data['role'], 'permissions' => $permissions]);

        return ['id' => $user, 'role' => $data['role'], 'permissions' => $permissions];
    }

    public function destroy(Request $request, int $store, int $user)
    {
        $owned = $this->access->find($request->user(), $store);
        abort_if($user === (int) $owned->owner_id, 422, 'The store owner cannot be removed.');
        $member = $owned->members()->whereKey($user)->firstOrFail();
        $owned->members()->detach($user);
        $this->audit($request, 'team.remove', $user, ['email' => $member->email, 'role' => $member->pivot->role], null);

        return response()->noContent();
    }

    public function resend(Request $request, int $store, int $invitation)
    {
        $owned = $this->access->find($request->user(), $store);
        $invite = $this->pending($owned, includeExpired: true)->where('id', $invitation)->first();
        abort_unless($invite, 404);

        $token = Str::random(48);
        DB::table('store_invitations')->where('id', $invite->id)->update([
            'token_hash' => hash('sha256', $token), // the old link stops working
            'expires_at' => now()->addDays(self::INVITE_DAYS),
            'updated_at' => now(),
        ]);
        $this->sendInvite($invite->email, $token, $owned, $request->user(), $invite->role);

        return $this->invitationRow(DB::table('store_invitations')->find($invite->id));
    }

    public function revoke(Request $request, int $store, int $invitation)
    {
        $owned = $this->access->find($request->user(), $store);
        $updated = DB::table('store_invitations')->where('store_id', $owned->id)->where('id', $invitation)
            ->whereNull('accepted_at')->whereNull('revoked_at')->whereNull('declined_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 404);
        $this->audit($request, 'team.revoke', $invitation, null, null);

        return response()->noContent();
    }

    /** Public: what the invitation page shows before sign-in. Never reveals anything for an invalid token. */
    public function showInvitation(string $token)
    {
        $invite = $this->openInvite($token);
        abort_unless($invite, 404, 'This invitation is invalid, expired or already used.');
        $store = Store::find($invite->store_id);
        $inviter = $invite->invited_by ? User::find($invite->invited_by) : null;

        return [
            'id' => $invite->id,
            'email' => $invite->email,
            'store' => ['id' => $store->id, 'name' => $store->name],
            'inviter' => $inviter?->name ?? $store->name,
            'role' => $invite->role,
            'role_label' => StoreTeam::label($invite->role),
            'permissions' => $this->decode($invite->permissions),
            'permission_catalog' => StoreTeam::CATALOG,
            'expires_at' => $invite->expires_at,
        ];
    }

    public function acceptInvitation(Request $request, string $token)
    {
        $user = $request->user();

        return DB::transaction(function () use ($request, $token, $user) {
            $invite = DB::table('store_invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            abort_unless($invite && ! $invite->accepted_at && ! $invite->revoked_at && ! $invite->declined_at && now()->lt($invite->expires_at), 404, 'This invitation is invalid, expired or already used.');
            abort_unless(Str::lower($user->email) === Str::lower($invite->email), 403, 'This invitation was sent to a different email address. Sign in with that email to accept it.');
            $store = Store::findOrFail($invite->store_id);
            abort_if((int) $store->owner_id === (int) $user->id, 422, 'You already own this store.');

            $store->members()->syncWithoutDetaching([$user->id => [
                'role' => $invite->role,
                'permissions' => json_encode(StoreTeam::normalize($this->decode($invite->permissions))),
                'invited_by' => $invite->invited_by,
                'joined_at' => now(),
            ]]);
            DB::table('store_invitations')->where('id', $invite->id)->update(['accepted_at' => now(), 'updated_at' => now()]);
            AuditLog::create(['actor_id' => $user->id, 'action' => 'team.accept', 'target_type' => 'store_invitation', 'target_id' => $invite->id, 'new_values' => ['store_id' => $store->id, 'role' => $invite->role], 'ip_address' => $request->ip()]);

            return ['accepted' => true, 'store_id' => $store->id, 'store_name' => $store->name];
        });
    }

    public function declineInvitation(Request $request, string $token)
    {
        $invite = $this->openInvite($token);
        abort_unless($invite, 404, 'This invitation is invalid, expired or already used.');
        abort_unless(Str::lower($request->user()->email) === Str::lower($invite->email), 403, 'This invitation was sent to a different email address.');
        DB::table('store_invitations')->where('id', $invite->id)->update(['declined_at' => now(), 'updated_at' => now()]);

        return response()->noContent();
    }

    private function validateRole(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'role' => ['required', Rule::in(array_keys(StoreTeam::roles()))],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(StoreTeam::all())],
        ]);
    }

    /** A teammate can only hand out permissions they hold themselves; the owner can grant anything. */
    private function grantable(User $actor, Store $store, array $requested): array
    {
        $permissions = StoreTeam::normalize($requested);
        if ($permissions === []) {
            throw ValidationException::withMessages(['permissions' => ['Choose at least one permission.']]);
        }
        if ((int) $store->owner_id !== (int) $actor->id) {
            $own = $this->decode($store->members()->whereKey($actor->id)->first()?->pivot?->permissions);
            $extra = array_diff($permissions, $own);
            if ($extra) {
                throw ValidationException::withMessages(['permissions' => ['You can only grant permissions you have yourself: '.implode(', ', $extra).'.']]);
            }
        }

        return $permissions;
    }

    private function pending(Store $store, bool $includeExpired = false)
    {
        $query = DB::table('store_invitations')->where('store_id', $store->id)
            ->whereNull('accepted_at')->whereNull('revoked_at')->whereNull('declined_at');

        return $includeExpired ? $query : $query->where('expires_at', '>', now());
    }

    private function openInvite(string $token): ?object
    {
        return DB::table('store_invitations')->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')->whereNull('revoked_at')->whereNull('declined_at')
            ->where('expires_at', '>', now())->first();
    }

    private function invitationRow(object $invite): array
    {
        return [
            'id' => $invite->id,
            'email' => $invite->email,
            'role' => $invite->role,
            'permissions' => $this->decode($invite->permissions),
            'expires_at' => $invite->expires_at,
            'created_at' => $invite->created_at,
        ];
    }

    private function sendInvite(string $email, string $token, Store $store, User $inviter, string $role): void
    {
        Notification::route('mail', $email)->notify(new TeamInvitation($token, $store->name, $inviter->name, StoreTeam::label($role)));
    }

    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return is_string($value) ? (json_decode($value, true) ?: []) : [];
    }

    private function audit(Request $request, string $action, int $targetId, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'target_type' => 'store:'.$request->route('store'),
            'target_id' => $targetId,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
        ]);
    }
}
