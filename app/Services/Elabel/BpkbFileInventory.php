<?php

namespace App\Services\Elabel;

use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class BpkbFileInventory
{
    public function __construct(private BpkbFileService $files) {}

    public function scan(?int $id = null): Generator
    {
        $counts = [];
        foreach (BpkbFileService::FIELDS as $table => $fields) {
            foreach (array_keys($fields) as $field) {
                foreach (DB::table($table)->whereNotNull($field)->pluck($field) as $path) {
                    $counts[$path] = ($counts[$path] ?? 0) + 1;
                }
            }
        }
        foreach (BpkbFileService::FIELDS as $table => $fields) {
            $key = $table === 'elabel_bpkb' ? 'id' : 'bpkb_id';
            $query = DB::table($table)->select(array_unique(['id', $key, ...array_keys($fields)]));
            if ($id !== null) {
                $query->where($key, $id);
            }
            foreach ($query->lazyById(200) as $row) {
                foreach ($fields as $field => $target) {
                    $path = $row->$field;
                    $audit = $this->files->auditPdf($path, $target);
                    $shared = $path && ($counts[$path] ?? 0) > 1;
                    yield compact('table', 'field', 'target', 'path', 'shared') + [
                        'id' => $row->id, 'bpkb_id' => $row->$key,
                        'status' => $audit['status'], 'sha256' => $audit['sha256'] ?? null,
                    ];
                }
            }
        }
    }

    public function repair(array $entry, string $log): void
    {
        DB::transaction(function () use ($entry, $log) {
            $query = DB::table($entry['table'])->where('id', $entry['id']);
            $field = $entry['field'];
            $path = $entry['path'];
            if ($query->lockForUpdate()->value($field) !== $path) {
                throw new RuntimeException('Referensi berubah selama audit.');
            }
            $target = $entry['target'];
            $audit = $this->files->auditPdf($path, $target);
            if (! $entry['sha256'] || ($audit['sha256'] ?? null) !== $entry['sha256']) {
                throw new RuntimeException('Isi berubah selama audit.');
            }
            $prefix = $entry['table'] === 'elabel_loans' ? 'loan-'.$entry['id'].'-' : '';
            $new = $this->files->copyVerified($audit['file'], $target.'/'.$prefix.basename($path), $entry['sha256']);
            $entry['destination'] = $new;
            if (! Storage::disk('local')->append($log, json_encode($entry, JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Gagal menulis jurnal pemulihan.');
            }
            if ($new !== $path) {
                $query->update([$field => $new]);
            }
        });
    }

    public function reportPath(string $name): string
    {
        return 'reports/elabel/'.$name.'-'.Str::uuid().($name === 'audit' ? '.csv' : '.jsonl');
    }
}
