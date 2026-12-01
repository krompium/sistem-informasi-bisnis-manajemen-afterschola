<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Support\AuditLogger;
use App\Support\BrandStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Role-owned PDF Document Template customization:
 * - Academic (review reports / manage programs): report, certificate
 * - Finance (manage invoices): receipt
 * - HR (manage payroll): payslip
 */
class DocumentTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $brand = BrandStudio::brand();
        $list = [];
        foreach (DocumentTemplate::DOC_TYPES as $type) {
            if ($this->canManage($request->user(), $type)) {
                $list[] = BrandStudio::serializeTemplate(BrandStudio::template($type), $brand);
            }
        }

        if ($list === []) {
            abort(403, 'Anda tidak memiliki akses ke template dokumen.');
        }

        return response()->json(['data' => $list]);
    }

    public function show(Request $request, string $docType): JsonResponse
    {
        $this->assertValidTypeAndAccess($request->user(), $docType);

        return response()->json([
            'data' => BrandStudio::serializeTemplate(BrandStudio::template($docType)),
        ]);
    }

    public function update(Request $request, string $docType): JsonResponse
    {
        $this->assertValidTypeAndAccess($request->user(), $docType);
        $tpl = BrandStudio::template($docType);

        $data = $request->validate([
            'use_global_logo' => ['sometimes', 'boolean'],
            'theme_variant' => ['sometimes', Rule::in(DocumentTemplate::THEME_VARIANTS)],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body_template' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'signatory_1_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'signatory_1_role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'signatory_2_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'signatory_2_role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'show_stamp' => ['sometimes', 'boolean'],
            'show_qr' => ['sometimes', 'boolean'],
            'show_attendance_section' => ['sometimes', 'boolean'],
            'show_sel_section' => ['sometimes', 'boolean'],
            'show_project_section' => ['sometimes', 'boolean'],
            'footer_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'custom_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:3072'],
            'signature_1' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'signature_2' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'stamp' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ]);

        foreach ([
            'custom_logo' => 'custom_logo_path',
            'signature_1' => 'signature_1_path',
            'signature_2' => 'signature_2_path',
            'stamp' => 'stamp_path',
        ] as $field => $col) {
            if ($file = $request->file($field)) {
                if ($tpl->{$col} && Storage::disk('public')->exists($tpl->{$col})) {
                    Storage::disk('public')->delete($tpl->{$col});
                }
                $data[$col] = $file->storeAs('doc-templates', "{$docType}-{$field}-".Str::uuid().'.'.$file->extension(), 'public');
            }
            unset($data[$field]);
        }

        $data['updated_by'] = $request->user()->id;
        $tpl->update($data);

        AuditLogger::record($request, 'document_template.updated', 'DocumentTemplate', $tpl->id, "Memperbarui template dokumen {$docType}");

        return response()->json([
            'data' => BrandStudio::serializeTemplate($tpl->fresh()),
        ]);
    }

    private function assertValidTypeAndAccess($user, string $docType): void
    {
        if (! in_array($docType, DocumentTemplate::DOC_TYPES, true)) {
            abort(404);
        }
        if (! $this->canManage($user, $docType)) {
            abort(403, 'Anda tidak berwenang mengubah template dokumen ini.');
        }
    }

    private function canManage($user, string $docType): bool
    {
        return match ($docType) {
            'report', 'certificate' => $user->canAny(['review reports', 'manage programs']),
            'receipt' => $user->can('manage invoices'),
            'payslip' => $user->can('manage payroll'),
            default => false,
        };
    }
}
