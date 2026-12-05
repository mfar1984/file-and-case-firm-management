<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A client portal user is a login that only has the "Client" role. Such a user
 * may only see cases where one of the parties is linked to their client record
 * (case_parties.client_id). Staff who also hold the Client role are not limited.
 */
class ClientPortal
{
    public const ROLE = 'Client';

    /**
     * Case ids the current user is limited to, or null when the user is not a
     * portal client (no limit). Cached on the current request.
     *
     * @return int[]|null
     */
    public static function restrictedCaseIds(): ?array
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }

        $request = request();
        $key = 'client_portal_case_ids_' . $user->getKey();
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $ids = self::isPortalUser($user->getKey()) ? self::caseIdsForUser($user->getKey()) : null;
        $request->attributes->set($key, $ids);

        return $ids;
    }

    /** @return string[]|null case numbers for the restricted cases */
    public static function restrictedCaseNumbers(): ?array
    {
        $ids = self::restrictedCaseIds();
        if ($ids === null) {
            return null;
        }

        return DB::table('cases')->whereIn('id', $ids)->pluck('case_number')->filter()->values()->all();
    }

    public static function isPortalUser(int $userId): bool
    {
        // Read roles straight from the tables: this runs inside global scopes, before
        // or outside the Spatie team context, and must not touch scoped models.
        $roles = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', \App\Models\User::class)
            ->where('model_has_roles.model_id', $userId)
            ->pluck('roles.name')->unique();

        $roles = $roles->map(fn ($r) => mb_strtolower($r))->unique();

        return $roles->count() === 1 && $roles->first() === mb_strtolower(self::ROLE);
    }

    /** @return int[] */
    public static function caseIdsForUser(int $userId): array
    {
        $clientIds = DB::table('clients')->where('user_id', $userId)->pluck('id');
        if ($clientIds->isEmpty()) {
            return [];
        }

        return DB::table('case_parties')->whereIn('client_id', $clientIds)
            ->pluck('case_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
    }
}
