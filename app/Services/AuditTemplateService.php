<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class AuditTemplateService
{
    private const FILE = 'resources/data/equipement_audit_rype(template).json';

    private static ?array $document = null;

    public function document(): array
    {
        if (self::$document !== null) {
            return self::$document;
        }

        $contents = file_get_contents(base_path(self::FILE));
        $decoded = json_decode($contents ?: '', true, 512, JSON_THROW_ON_ERROR);

        return self::$document = $decoded;
    }

    public function templates(): array
    {
        return $this->document()['templates'] ?? [];
    }

    public function ids(): array
    {
        return array_column($this->templates(), 'id');
    }

    public function find(string $id): ?array
    {
        foreach ($this->templates() as $template) {
            if (($template['id'] ?? null) === $id) {
                return $template;
            }
        }

        return null;
    }

    public function findOrFail(string $id): array
    {
        return $this->find($id) ?? throw ValidationException::withMessages([
            'audit_type' => ['The selected audit type id is invalid.'],
        ]);
    }

    public function validateSubmission(string $auditType, array $submission): array
    {
        $template = $this->findOrFail($auditType);
        $groups = [
            'identification_fields' => $template['identificationFields'] ?? [],
            'checkpoints' => $template['checkpoints'] ?? [],
            'tests' => $template['tests'] ?? [],
            'additional_info' => $template['additionalInfo'] ?? [],
        ];
        $errors = [];

        foreach ($groups as $key => $fields) {
            $values = $submission[$key] ?? [];
            if (! is_array($values)) {
                $errors["inspection_data.{$key}"][] = 'This field must be a JSON object.';

                continue;
            }

            $allowedCodes = array_column($fields, null, 'code');
            foreach ($values as $code => $value) {
                if (! isset($allowedCodes[$code])) {
                    $errors["inspection_data.{$key}.{$code}"][] = 'This field is not defined by the selected audit template.';

                    continue;
                }
                $options = $allowedCodes[$code]['options'] ?? [];
                if ($options && is_scalar($value) && ! in_array((string) $value, array_map('strval', $options), true)) {
                    $errors["inspection_data.{$key}.{$code}"][] = 'The selected value is invalid.';
                }
            }

            foreach ($fields as $field) {
                $code = (string) ($field['code'] ?? '');
                if (($field['isRequired'] ?? false) && (! array_key_exists($code, $values) || $values[$code] === '' || $values[$code] === null)) {
                    $errors["inspection_data.{$key}.{$code}"][] = 'This template field is required.';
                }
            }
        }

        $resultIds = array_column($template['result']['options'] ?? [], 'id');
        if (isset($submission['result']) && ! in_array($submission['result'], $resultIds, true)) {
            $errors['inspection_data.result'][] = 'The selected inspection result is invalid.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $submission;
    }
}
