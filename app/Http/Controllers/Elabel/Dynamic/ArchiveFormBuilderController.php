<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Services\Elabel\Dynamic\ArchiveCatalogQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\PublishArchiveTypeVersionRequest;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Controller Kategori Dinamis (Menu 08) dan Form Builder Berversi (Menu 31).
 */
class ArchiveFormBuilderController extends Controller implements HasMiddleware
{
    public function __construct(private ArchiveTypeVersionService $versionService, private ArchiveCatalogQuery $catalog) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function categoriesIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)
            ->active()
            ->with('latestVersion')
            ->withCount([
                'items' => fn ($query) => $this->catalog->applyVisibilityScope($query, $request->user(), $unit),
                'boxes',
            ])
            ->orderBy('nama')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $types]);
        }

        return view('elabel.dynamic.categories.index', compact('unit', 'types'));
    }

    public function formsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)
            ->with(['latestVersion', 'versions'])
            ->withCount([
                'items' => fn ($query) => $this->catalog->applyVisibilityScope($query, $request->user(), $unit),
                'boxes',
            ])
            ->orderBy('nama')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $types]);
        }

        return view('elabel.dynamic.forms.index', compact('unit', 'types'));
    }

    public function storeType(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);

        $rawKode = $request->input('kode');
        if (is_string($rawKode)) {
            $request->merge(['kode' => strtoupper(trim($rawKode))]);
        }

        $rawFields = $request->input('schema_fields');
        if (is_array($rawFields)) {
            $filteredFields = array_values(array_filter($rawFields, static function ($row): bool {
                if (! is_array($row)) {
                    return false;
                }

                $name = is_scalar($row['name'] ?? null) ? trim((string) $row['name']) : '';
                $label = is_scalar($row['label'] ?? null) ? trim((string) $row['label']) : '';
                $options = is_scalar($row['options'] ?? null) ? trim((string) $row['options']) : '';

                return $name !== '' || $label !== '' || $options !== '';
            }));
            $request->merge(['schema_fields' => $filteredFields]);
        }

        $duplicateKodeMessage = 'Kode jenis ":input" sudah digunakan (termasuk oleh arsip lama atau unit lain). Silakan gunakan kode unik lain, misalnya SK-HAPUS.';

        $validated = $request->validate([
            'kode' => ['bail', 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('archive_types', 'kode')],
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'schema_fields' => ['nullable', 'array'],
            'schema_fields.*.name' => ['required_with:schema_fields', 'string', 'max:64'],
            'schema_fields.*.label' => ['required_with:schema_fields', 'string', 'max:150'],
            'schema_fields.*.type' => ['required_with:schema_fields', 'string', 'in:text,textarea,number,date,select,checkbox'],
            'schema_fields.*.required' => ['sometimes', 'boolean'],
            'schema_fields.*.options' => ['nullable'],
        ], [
            'kode.unique' => $duplicateKodeMessage,
            'kode.regex' => 'Kode jenis hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'schema_fields.*.name.required_with' => 'Kode field wajib diisi.',
            'schema_fields.*.label.required_with' => 'Label tampilan wajib diisi.',
            'schema_fields.*.type.in' => 'Tipe input tidak valid.',
        ]);

        $fields = [];
        foreach (($validated['schema_fields'] ?? []) as $field) {
            $options = $field['options'] ?? [];
            if (is_string($options)) {
                $options = explode(',', $options);
            }
            if (is_array($options)) {
                $options = array_values(array_unique(array_filter(
                    array_map(static fn (mixed $v): string => trim((string) $v), $options),
                    static fn (string $v): bool => $v !== ''
                )));
            } else {
                $options = [];
            }
            $fields[] = [
                'name' => preg_replace('/[^a-z0-9_]/', '', strtolower(str_replace(' ', '_', trim((string) $field['name'])))),
                'label' => trim((string) $field['label']),
                'type' => (string) $field['type'],
                'required' => ! empty($field['required']),
                'options' => $options,
            ];
        }

        $normalizedKode = strtoupper(trim((string) $validated['kode']));

        try {
            $type = $this->versionService->createType($unit, [
                'kode' => $normalizedKode,
                'nama' => trim((string) $validated['nama']),
                'deskripsi' => $validated['deskripsi'] ?? null,
                'schema_fields' => $fields,
            ], $request->user());
        } catch (UniqueConstraintViolationException $e) {
            if ($this->isArchiveTypeCodeUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'kode' => [str_replace(':input', $normalizedKode, $duplicateKodeMessage)],
                ]);
            }

            throw $e;
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $type], 201);
        }

        return redirect()
            ->route('elabel.dynamic.forms.index')
            ->with('success', "Jenis arsip {$type->nama} (v1) berhasil dibuat pada unit {$unit->kode}.");
    }

    private function isArchiveTypeCodeUniqueViolation(UniqueConstraintViolationException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'archive_types_kode_unique')
            || str_contains($message, 'archive_types.kode');
    }

    public function publishVersion(PublishArchiveTypeVersionRequest $request, ArchiveType $type): RedirectResponse|JsonResponse
    {
        Gate::authorize('publishVersion', $type);

        $unit = $this->activeUnit($request);
        if ((int) $type->unit_id !== (int) $unit->id) {
            abort(403, 'Jenis arsip tidak termasuk dalam unit pengelola aktif Anda.');
        }

        $version = $this->versionService->publishVersion(
            $type,
            $request->validated()['schema_fields'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $version], 201);
        }

        return redirect()
            ->route('elabel.dynamic.forms.index')
            ->with('success', "Versi formulir v{$version->version} untuk {$type->nama} berhasil diterbitkan.");
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
