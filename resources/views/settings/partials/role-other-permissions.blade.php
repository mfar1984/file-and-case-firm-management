{{--
    Permissions that the hard-coded matrix above does not show. Without this a
    role saved from the form silently lost them (e.g. download-files, manage-users).
    Expects: $permissions (all), $matrix (names the matrix shows), $mode ('form' | 'show'), optional $role.
--}}
@php
    $labels = [
        'view-dashboard' => ['Dashboard', 'dashboard'],
        'assign-cases' => ['Assign cases to staff', 'folder_shared'],
        'download-files' => ['Download files and generated documents', 'download'],
        'checkout-files' => ['Check out physical files', 'outbox'],
        'return-files' => ['Return physical files', 'move_to_inbox'],
        'manage-firm-settings' => ['Firm settings, templates, working days', 'tune'],
        'manage-email-settings' => ['Email settings', 'mail'],
        'manage-security-settings' => ['Security settings', 'security'],
        'manage-weather-settings' => ['Weather settings', 'wb_sunny'],
        'manage-users' => ['User Management', 'manage_accounts'],
        'manage-permissions' => ['Manage permissions', 'key'],
        'assign-roles' => ['Assign roles', 'admin_panel_settings'],
        'view-reports' => ['View reports', 'assessment'],
        'export-reports' => ['Export reports', 'file_download'],
        'access-admin-panel' => ['Admin panel', 'shield'],
        'backup-system' => ['Back up the system', 'backup'],
        'restore-system' => ['Restore the system', 'settings_backup_restore'],
    ];
    $others = $permissions->whereNotIn('name', $matrix)->sortBy(fn ($p) => array_search($p->name, array_keys($labels)) === false ? 999 : array_search($p->name, array_keys($labels)))->values();
@endphp
@if($others->isNotEmpty())
    <div class="mt-4">
        <h4 class="text-xs font-semibold text-gray-700 mb-1">Other permissions</h4>
        <p class="text-[11px] text-gray-500 mb-2">Not in the table above, but used by the system (for example User Management needs "manage-users", downloading documents needs "download-files").</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
            @foreach($others as $permission)
                @php [$label, $icon] = $labels[$permission->name] ?? [\Illuminate\Support\Str::headline($permission->name), 'key']; @endphp
                @if($mode === 'show')
                    <div class="flex items-center px-3 py-2 bg-white border border-gray-200 rounded-sm text-xs">
                        <span class="material-icons text-sm mr-2 {{ $role->hasPermissionTo($permission->name) ? 'text-green-600' : 'text-gray-300' }}">{{ $role->hasPermissionTo($permission->name) ? 'check_circle' : 'remove_circle_outline' }}</span>
                        <span class="{{ $role->hasPermissionTo($permission->name) ? 'text-gray-800' : 'text-gray-400' }}">{{ $label }} <span class="text-gray-400">({{ $permission->name }})</span></span>
                    </div>
                @else
                    <label class="flex items-center px-3 py-2 bg-white border border-gray-200 rounded-sm text-xs cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(isset($role) && $role && $role->hasPermissionTo($permission->name))
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 mr-2">
                        <span class="material-icons text-sm text-gray-500 mr-1.5">{{ $icon }}</span>
                        <span class="text-gray-800">{{ $label }} <span class="text-gray-400">({{ $permission->name }})</span></span>
                    </label>
                @endif
            @endforeach
        </div>
    </div>
@endif
