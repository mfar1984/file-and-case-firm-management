<?php

namespace App\Http\Controllers;

use App\Models\CaseInitiatingDocument;
use App\Models\CaseTemplate;
use App\Models\CaseType;
use App\Models\SectionType;
use App\Models\WorkflowTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Template Kes: ready-made starting points for the Add Case form. */
class CaseTemplateController extends Controller
{
    public const JURISDICTIONS = [
        'mahkamah_persekutuan' => 'Mahkamah Persekutuan',
        'mahkamah_rayuan' => 'Mahkamah Rayuan',
        'mahkamah_tinggi' => 'Mahkamah Tinggi',
        'mahkamah_sesyen' => 'Mahkamah Sesyen',
        'mahkamah_majistret' => 'Mahkamah Majistret',
    ];

    public const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];

    public function index()
    {
        $templates = CaseTemplate::with('workflowTemplate')->withCount('cases')
            ->orderBy('sort_order')->orderBy('name')->get();
        $sections = SectionType::active()->pluck('name', 'code');

        return view('case-templates.index', compact('templates', 'sections'));
    }

    public function create()
    {
        return view('case-templates.form', $this->formData(new CaseTemplate([
            'priority_level' => 'medium', 'generate_wta' => true, 'is_active' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $template = CaseTemplate::create($this->validated($request) + [
            'firm_id' => session('current_firm_id') ?? auth()->user()->firm_id,
        ]);

        return redirect()->route('case-template.index')->with('success', "Template \"{$template->name}\" created.");
    }

    public function edit($id)
    {
        return view('case-templates.form', $this->formData(CaseTemplate::findOrFail($id)));
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $template = CaseTemplate::findOrFail($id);
        $template->update($this->validated($request));

        return redirect()->route('case-template.index')->with('success', "Template \"{$template->name}\" updated.");
    }

    public function duplicate($id): RedirectResponse
    {
        $template = CaseTemplate::findOrFail($id);
        $copy = $template->replicate(['cases_count']);
        $copy->name = mb_substr($template->name . ' (copy)', 0, 255);
        $copy->save();

        return redirect()->route('case-template.edit', $copy->id)->with('success', 'Template copied. Rename it and adjust what you need.');
    }

    public function destroy($id): RedirectResponse
    {
        $template = CaseTemplate::findOrFail($id);
        $template->delete(); // cases keep their data; cases.case_template_id becomes null

        return redirect()->route('case-template.index')->with('success', "Template \"{$template->name}\" deleted.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'section_code' => ['nullable', 'string', 'max:20'],
            'case_type_code' => ['nullable', 'string', 'max:20'],
            'initiating_document' => ['nullable', 'string', 'max:100'],
            'jurisdiction' => ['nullable', Rule::in(array_keys(self::JURISDICTIONS))],
            'priority_level' => ['required', Rule::in(array_keys(self::PRIORITIES))],
            'client_side' => ['nullable', Rule::in(['applicant', 'respondent'])],
            'client_role' => ['nullable', 'string', 'max:100'],
            'workflow_template_id' => ['nullable', 'integer'],
            'generate_wta' => ['nullable', 'boolean'],
            'engagement_scope' => ['nullable', 'string', 'max:5000'],
            'fee_basis' => ['nullable', 'string', 'max:255'],
            'professional_fee' => ['nullable', 'numeric', 'min:0'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'document_checklist' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        // Only workflow templates of this firm (global firm scope applies).
        $data['workflow_template_id'] = ! empty($data['workflow_template_id'])
            ? WorkflowTemplate::whereKey($data['workflow_template_id'])->value('id')
            : null;
        $data['document_checklist'] = array_values(array_filter(array_map('trim',
            preg_split('/\r?\n/', (string) ($data['document_checklist'] ?? '')))));
        $data['generate_wta'] = $request->boolean('generate_wta');
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    private function formData(CaseTemplate $template): array
    {
        $sectionTypes = SectionType::active()->ordered()->get(['id', 'code', 'name']);
        $documents = CaseInitiatingDocument::with('sectionType')->active()->ordered()->get()
            ->groupBy(fn ($d) => optional($d->sectionType)->code)
            ->map(fn ($docs) => $docs->pluck('document_name', 'document_code'));

        return [
            'template' => $template,
            'sectionTypes' => $sectionTypes,
            'caseTypes' => CaseType::active()->orderBy('description')->get(['id', 'code', 'description']),
            'documentsBySection' => $documents,
            'workflowTemplates' => $workflows = WorkflowTemplate::active()->with('steps')->orderBy('sort_order')->orderBy('name')->get(),
            // Per workflow: the steps that ask for a document, shown under the Workflow field
            'workflowAttachments' => $workflows->mapWithKeys(fn ($w) => [$w->id => [
                'steps' => $w->steps->count(),
                'url' => route('settings.workflow.show', $w->id),
                'attach' => $w->steps->where('requires_attachment', true)
                    ->map(fn ($s) => ['title' => $s->title, 'hint' => $s->attachment_hint])->values(),
            ]]),
            'roleConfig' => config('legal.party_roles'),
            'jurisdictions' => self::JURISDICTIONS,
            'priorities' => self::PRIORITIES,
        ];
    }
}
