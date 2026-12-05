<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Firm;
use App\Notifications\PasswordResetLink;
use App\Support\ClientPortal;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        // Super Administrator can see all users, others see only their firm's users
        if (auth()->user()->hasRole('Super Administrator')) {
            $users = User::with(['roles', 'firm'])->get();
        } else {
            // Regular users see only their firm's users
            $firmId = session('current_firm_id') ?? auth()->user()->firm_id;
            $users = User::where('firm_id', $firmId)->with(['roles', 'firm'])->get();
        }

        // Get all firms for filtering (Super Administrator only)
        $firms = auth()->user()->hasRole('Super Administrator')
            ? Firm::orderBy('name')->get()
            : collect();

        return view('settings.user', compact('users', 'firms'));
    }

    public function create()
    {
        $roles = $this->assignableRoles()->get();

        // Get all firms for Super Administrator, current firm for others
        if (auth()->user()->hasRole('Super Administrator')) {
            $firms = Firm::orderBy('name')->get();
        } else {
            $firms = collect([auth()->user()->firm]);
        }

        return view('settings.user-create', compact('roles', 'firms'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'roles' => 'array',
            'roles.*' => 'exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'department' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'firm_id' => auth()->user()->isSuperAdmin() ? 'required|exists:firms,id' : 'nullable',
        ]);

        // Only a Super Administrator may place a user in another firm.
        $request->merge(['firm_id' => $this->targetFirmId($request)]);

        try {
            DB::beginTransaction();

            $user = User::create([
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'phone' => $request->phone,
                'department' => $request->department,
                'notes' => $request->notes,
                'firm_id' => $request->firm_id,
                'email_verified_at' => $request->has('email_verified') ? now() : null,
            ]);

            if ($request->has('roles')) {
                // Set team/firm context for Spatie Permission
                setPermissionsTeamId($user->firm_id);

                $roles = $this->assignableRoles($user->firm_id)->whereIn('id', $request->roles)->get();
                $user->assignRole($roles);
            }

            // Log user creation
            activity()
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties([
                    'ip' => request()->ip(),
                    'username' => $user->username,
                    'email' => $user->email,
                    'firm_id' => $user->firm_id,
                    'roles_count' => $request->has('roles') ? count($request->roles) : 0
                ])
                ->log("User {$user->username} created");

            DB::commit();

            return redirect()->route('settings.user')
                ->with('success', 'User created successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('settings.user.create')
                ->with('error', 'Failed to create user: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        $user = $this->findManageableUser($id)->load('roles.permissions');
        
        return view('settings.user-show', compact('user'));
    }

    public function edit($id)
    {
        $user = $this->findManageableUser($id)->load('roles');
        $roles = $this->assignableRoles($user->firm_id, $user)->get();

        // Get all firms for Super Administrator, current firm for others
        if (auth()->user()->hasRole('Super Administrator')) {
            $firms = Firm::orderBy('name')->get();
        } else {
            $firms = collect([auth()->user()->firm]);
        }

        return view('settings.user-edit', compact('user', 'roles', 'firms'));
    }

    public function update(Request $request, $id)
    {
        $user = $this->findManageableUser($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => ['required', 'string', 'max:255', Rule::unique('users')->ignore($id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'password' => 'nullable|string|min:8|confirmed',
            'roles' => 'array',
            'roles.*' => 'exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'department' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'firm_id' => auth()->user()->isSuperAdmin() ? 'required|exists:firms,id' : 'nullable',
        ]);

        $request->merge(['firm_id' => $this->targetFirmId($request)]);

        try {
            DB::beginTransaction();

            $userData = [
                'name' => $request->name,
                'username' => $request->username,
                'email' => $request->email,
                'phone' => $request->phone,
                'department' => $request->department,
                'notes' => $request->notes,
                'firm_id' => $request->firm_id,
            ];

            // Handle password update
            if ($request->filled('password')) {
                $userData['password'] = Hash::make($request->password);
            }

            // Handle email verification
            if ($request->has('email_verified') && !$user->email_verified_at) {
                $userData['email_verified_at'] = now();
            } elseif (!$request->has('email_verified') && $user->email_verified_at) {
                $userData['email_verified_at'] = null;
            }

            $oldEmail = $user->email;
            $user->update($userData);
            if (mb_strtolower((string) $oldEmail) !== mb_strtolower((string) $user->email)) {
                // A reset link sent to the old address must not work any more.
                DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
                $user->forceFill(['portal_invited_at' => null])->save();
            }

            // Handle role assignment
            if ($request->has('roles')) {
                // Set team/firm context for Spatie Permission
                setPermissionsTeamId($user->firm_id);

                $roles = $this->assignableRoles($user->firm_id, $user)->whereIn('id', $request->roles)->get();
                $user->syncRoles($roles);
            } else {
                setPermissionsTeamId($user->firm_id);
                $user->syncRoles([]);
            }

            // Log user update
            activity()
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties([
                    'ip' => request()->ip(),
                    'username' => $user->username,
                    'email' => $user->email,
                    'firm_id' => $user->firm_id,
                    'roles_count' => $request->has('roles') ? count($request->roles) : 0
                ])
                ->log("User {$user->username} updated");

            DB::commit();

            return redirect()->route('settings.user.show', $user->id)
                ->with('success', 'User updated successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('settings.user.edit', $user->id)
                ->with('error', 'Failed to update user: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $user = $this->findManageableUser($id);

        if ($user->is(auth()->user())) {
            return redirect()->route('settings.user')
                ->with('error', 'You cannot delete your own account.');
        }

        // Prevent deletion of admin user
        if ($user->hasRole('Administrator')) {
            return redirect()->route('settings.user')
                ->with('error', 'Cannot delete Administrator user.');
        }

        try {
            DB::beginTransaction();

            // Remove all roles
            setPermissionsTeamId($user->firm_id);
            $user->syncRoles([]);
            
            // Log user deletion
            activity()
                ->causedBy(auth()->user())
                ->withProperties([
                    'ip' => request()->ip(),
                    'username' => $user->username,
                    'email' => $user->email,
                    'firm_id' => $user->firm_id
                ])
                ->log("User {$user->username} deleted");

            // Delete user
            $user->delete();

            DB::commit();

            return redirect()->route('settings.user')
                ->with('success', 'User deleted successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('settings.user')
                ->with('error', 'Failed to delete user: ' . $e->getMessage());
        }
    }

    /**
     * Email the user a link to choose a new password. No password is generated,
     * shown on screen or sent by email. The old password stops working once the
     * link has been sent.
     */
    public function resetPassword($id)
    {
        $user = $this->findManageableUser($id);
        $email = trim((string) $user->email);

        $fail = fn (string $message, int $status = 422) => response()->json(['success' => false, 'message' => $message], $status);

        if ($user->is_active === false) {
            return $fail('This login is blocked. Unblock it before sending a reset link.');
        }
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $fail('This user has no valid email address. Add one in Edit User, or set a new password there.');
        }
        // The reset link is matched by email only: never send one while another login shares the address.
        if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->whereKeyNot($user->id)->exists()) {
            return $fail('Another login uses this email address, so a reset link cannot be sent safely. Change the email in Edit User first.');
        }
        if (! \App\Services\EmailConfigurationService::isEmailConfigured()) {
            return $fail('Email is not set up yet (Settings > Global Config > Email). Set it up, or set a new password in Edit User.');
        }

        try {
            \App\Services\EmailConfigurationService::configureEmailSettings();
            $token = Password::broker()->createToken($user);
            // Using the emailed link also confirms the email (NewPasswordController),
            // so a user whose email was never verified can sign in afterwards.
            $user->forceFill(['portal_invited_at' => now()])->save();
            $firmName = (string) optional(Firm::find($user->firm_id))->name;
            $user->notify(new PasswordResetLink($token, $firmName));
        } catch (\Throwable $e) {
            \Log::error('Password reset link failed: ' . $e->getMessage(), ['user_id' => $user->id]);

            return $fail('The email could not be sent. Check the email settings and try again. The password was not changed.', 500);
        }

        // Only now that the link is on its way: the old password, "remember me" and
        // every open session of this user stop working.
        $user->forceFill([
            'password' => Hash::make(Str::random(64)),
            'remember_token' => Str::random(60),
        ])->save();
        $signedOut = 0;
        if (config('session.driver') === 'database') {
            $signedOut = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', request()->hasSession() ? request()->session()->getId() : '')
                ->delete();
        }

        activity()
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'username' => $user->username,
                'email' => $user->email,
            ])
            ->log("Password reset link sent to user {$user->username}");

        return response()->json([
            'success' => true,
            'message' => "A link to set a new password was sent to {$email}. The old password no longer works"
                . ($signedOut ? " and the user was signed out ({$signedOut} session" . ($signedOut > 1 ? 's' : '') . ').' : '.'),
        ]);
    }

    public function verifyEmail($id)
    {
        $user = $this->findManageableUser($id);
        
        try {
            $user->update([
                'email_verified_at' => now()
            ]);

            // Log email verification
            activity()
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties([
                    'ip' => request()->ip(),
                    'username' => $user->username,
                    'email' => $user->email
                ])
                ->log("Email verified for user {$user->username}");

            return response()->json([
                'success' => true,
                'message' => 'Email verified successfully.'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to verify email: ' . $e->getMessage()
            ], 500);
        }
    }

    /** The firm of the signed-in user (or the firm a Super Administrator switched to). */
    private function actorFirmId(): ?int
    {
        return session('current_firm_id') ?? auth()->user()->firm_id;
    }

    /**
     * Users outside the actor's firm, and Super Administrators, can only be
     * managed by a Super Administrator.
     */
    private function findManageableUser($id): User
    {
        $actor = auth()->user();

        if ($actor->isSuperAdmin()) {
            return User::findOrFail($id);
        }

        $user = User::where('firm_id', $this->actorFirmId())->findOrFail($id);

        if ($user->isSuperAdmin()) {
            abort(403, 'Only a Super Administrator can manage this user.');
        }

        return $user;
    }

    private function targetFirmId(Request $request): ?int
    {
        return auth()->user()->isSuperAdmin()
            ? (int) $request->input('firm_id')
            : $this->actorFirmId();
    }

    /**
     * Roles that may be given to a user of the given firm: global roles and
     * that firm's own roles. Super Administrator is never assignable here
     * except by a Super Administrator.
     */
    /**
     * Roles staff may give here. The client portal role is given from the client's
     * page (with an invitation and a linked client record), so it is only listed
     * for a user who already has it.
     */
    private function assignableRoles(?int $firmId = null, ?User $keepFor = null)
    {
        $actor = auth()->user();
        $query = Role::query()->orderBy('name');
        $kept = $keepFor ? DB::table('model_has_roles')->where('model_type', $keepFor->getMorphClass())->where('model_id', $keepFor->id)->pluck('role_id')->all() : [];
        // Not the portal role, and (for anyone but a Super Administrator) only roles whose
        // permissions the actor holds: a manager cannot hand out Administrator. Roles the
        // user already has stay listed so saving the form does not remove them.
        $actorPermissions = $actor->isSuperAdmin() ? null : $actor->getAllPermissions()->pluck('name')->all();
        $query->where(fn ($q) => $q->where(function ($q) use ($actorPermissions) {
            $q->whereRaw('LOWER(name) <> ?', [mb_strtolower(ClientPortal::ROLE)]);
            if ($actorPermissions !== null) {
                $q->whereDoesntHave('permissions', fn ($p) => $p->whereNotIn('name', $actorPermissions));
            }
        })->orWhereIn('id', $kept));

        if (! $actor->isSuperAdmin()) {
            $firmId = $this->actorFirmId();
            $query->where('name', '!=', User::SUPER_ADMIN_ROLE);
        }

        if ($firmId !== null) {
            $query->where(fn ($q) => $q->whereNull('firm_id')->orWhere('firm_id', $firmId));
        }

        return $query;
    }
}
