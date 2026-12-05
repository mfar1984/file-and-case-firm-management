{{-- Tabs of the Template page: case templates and workflow templates (firm settings: partners, admin). --}}
@php
    $templateTabs = collect([
        ['id' => 'case', 'label' => 'Case Templates', 'icon' => 'content_paste_go', 'url' => route('case-template.index'),
            'active' => request()->routeIs('case-template.*'),
            'show' => \App\Helpers\PermissionHelper::hasPermission('manage-firm-settings')],
        ['id' => 'workflow', 'label' => 'Workflow Templates', 'icon' => 'checklist', 'url' => route('settings.workflow.index'),
            'active' => request()->routeIs('settings.workflow.*'),
            'show' => \App\Helpers\PermissionHelper::hasPermission('manage-firm-settings')],
    ])->where('show', true)->values();
@endphp
@include('partials.tab-nav', ['tabs' => $templateTabs, 'links' => true, 'label' => 'Templates'])
