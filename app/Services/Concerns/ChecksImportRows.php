<?php
namespace App\Services\Concerns;

use Illuminate\Support\Facades\Validator;

/** Location CSV import: the preview and the save run the same checks. The posted rows come from the browser. */
trait ChecksImportRows
{
    /** The rows posted back by the preview page, checked again. Anything unreadable gives no rows. */
    public function checkPostedRows(mixed $json): array
    {
        $rows = is_string($json) ? json_decode($json, true) : null;

        return $this->validateImport(is_array($rows) ? $rows : []);
    }

    /**
     * Only the columns named in $rules are kept.
     *
     * @return array{valid: array, invalid: array}
     */
    protected function checkRows(array $rows, array $rules): array
    {
        $results = ['valid' => [], 'invalid' => []];
        $codes   = [];

        foreach ($rows as $row) {
            $row  = is_array($row) ? $row : [];
            $data = [];
            foreach (array_keys($rules) as $column) {
                $value         = $row[$column] ?? null;
                $value         = is_string($value) ? trim($value) : $value;
                $data[$column] = $value === '' ? null : $value;
            }

            $errors = Validator::make($data, $rules)->errors()->all();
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
