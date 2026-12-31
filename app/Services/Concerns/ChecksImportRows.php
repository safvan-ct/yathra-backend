<?php
namespace App\Services\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Location CSV import: the preview and the save run the same checks. The posted rows come from the browser. */
trait ChecksImportRows
{
    /**
     * Rows of an uploaded CSV, keyed by its header line. Rows with another number of columns are left out.
     *
     * @return array{headers: array, rows: array}
     */
    public function readCsv(UploadedFile $file): array
    {
        // Excel's "CSV UTF-8" starts with an invisible mark (BOM) that would become part of the first column name.
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $file->get());

        $lines   = array_map(fn ($line) => str_getcsv(rtrim($line, "\r"), escape: ''), explode("\n", $csv));
        $headers = array_map(fn ($name) => trim((string) $name), array_shift($lines));
        $lines   = array_filter($lines, fn ($line) => count($line) === count($headers));

        return ['headers' => $headers, 'rows' => array_map(fn ($line) => array_combine($headers, $line), array_values($lines))];
    }

    /** The rows posted back by the preview page, checked again. Anything unreadable gives no rows. */
    public function checkPostedRows(mixed $json): array
    {
        $rows = is_string($json) ? json_decode($json, true) : null;

        return $this->validateImport(is_array($rows) ? $rows : []);
    }

    /**
     * Only the columns named in $rules are kept. A name can be used once per $scope (the parent ids),
     * in $table and in the file. A scope column the CSV does not have counts as empty.
     *
     * @return array{valid: array, invalid: array}
     */
    protected function checkRows(array $rows, array $rules, string $table, array $scope = []): array
    {
        $results = ['valid' => [], 'invalid' => []];
        $codes   = [];
        $nameKey = fn (array $data) => implode('|', [...array_map(fn ($id) => (int) ($data[$id] ?? 0), $scope), mb_strtolower($data['name'])]);
        $saved   = DB::table($table)->whereNull('deleted_at')->get(['name', ...$scope])
            ->mapWithKeys(fn ($row) => [$nameKey((array) $row) => true])->all();
        $inFile = [];

        foreach ($rows as $row) {
            $row  = is_array($row) ? $row : [];
            $data = [];
            foreach (array_keys($rules) as $column) {
                $value         = $row[$column] ?? null;
                $value         = is_string($value) ? trim($value) : $value;
                $data[$column] = $value === '' ? null : $value;
            }

            $errors = Validator::make($data, $rules)->errors()->all();
            if (! $errors) {
                $name = $nameKey($data);
                if (isset($saved[$name])) {
                    $errors[] = 'This name is already saved.';
                } elseif (isset($inFile[$name])) {
                    $errors[] = 'This name is already used by another row in the file.';
                }
                $inFile[$name] = true;
            }
            if (! $errors && isset($data['code'])) {
                $code = strtoupper($data['code']);
                if (isset($codes[$code])) {
                    $errors[] = 'This code is already used by another row in the file.';
                }
                $codes[$code] = true;
            }

            if ($errors) {
                $results['invalid'][] = ['errors' => $errors] + $row;
                continue;
            }

            $data['local_name'] ??= $data['name'];
            $results['valid'][] = $data + [
                'is_active'  => true,
                'created_at' => now()->format('Y-m-d H:i:s'),
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ];
        }

        return $results;
    }
}
