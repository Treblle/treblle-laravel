<?php

declare(strict_types=1);

namespace Treblle\Laravel\Helpers;

/**
 * Masks sensitive data in request/response payloads.
 *
 * Only keys listed in the configured fields are masked (case-insensitive), in
 * bodies, query strings and headers alike. A masked key hides its whole value:
 * strings and numbers are starred, and when the value is an array every scalar
 * nested beneath it is starred too. Also handles base64 image detection and
 * recursive masking of nested arrays.
 */
final class SensitiveDataMasker
{
    /**
     * @var array<string, true> Lowercase field names as keys for O(1) lookup
     */
    private array $lowerFields = [];

    /**
     * @param list<string> $fields Field names to mask (e.g. 'password', 'api_key')
     */
    public function __construct(
        public array $fields = [],
    ) {
        foreach ($this->fields as $field) {
            $this->lowerFields[mb_strtolower($field)] = true;
        }
    }

    /**
     * Recursively masks sensitive data in the provided array.
     *
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    public function mask(array $data): array
    {
        if (empty($data)) {
            return $data;
        }

        $collector = [];

        foreach ($data as $key => $value) {
            if (isset($this->lowerFields[mb_strtolower((string) $key)])) {
                $collector[$key] = $this->maskValue((string) $key, $value);

                continue;
            }

            $collector[$key] = match (true) {
                is_array($value) => $this->mask($value),
                is_string($value) => $this->handleString($value),
                default => $value,
            };
        }

        return $collector;
    }

    public function star(string $string): string
    {
        return str_repeat('*', mb_strlen($string));
    }

    /**
     * Masks the value of a sensitive key, whatever its type.
     *
     * Strings and numbers are starred. Arrays are masked all the way down, so
     * `password: {current: ..., new: ...}` or `secret: [...]` cannot leak
     * through child keys that are not themselves listed. Booleans and null
     * carry no secret and are left as they are.
     */
    private function maskValue(string $key, mixed $value): mixed
    {
        if (is_array($value)) {
            $masked = [];

            foreach ($value as $childKey => $childValue) {
                $masked[$childKey] = $this->maskValue($key, $childValue);
            }

            return $masked;
        }

        if (is_string($value)) {
            return 'authorization' === mb_strtolower($key)
                ? $this->maskAuthorization($value)
                : $this->star($value);
        }

        if (is_int($value) || is_float($value)) {
            return $this->star((string) $value);
        }

        return $value;
    }

    private function handleString(string $value): string
    {
        if ($this->isBase64Image($value)) {
            return 'base64 encoded images are too big to process';
        }

        return $value;
    }

    /**
     * Masks an authorization value while keeping a known scheme prefix readable
     * (e.g. "Bearer *****"). Only used when 'authorization' is a masked field.
     */
    private function maskAuthorization(string $value): string
    {
        $parts = explode(' ', $value, 2);

        if (isset($parts[1])) {
            $authTypeLower = mb_strtolower($parts[0]);

            if (in_array($authTypeLower, ['bearer', 'basic', 'digest'], true)) {
                return $parts[0] . ' ' . $this->star($parts[1]);
            }
        }

        return $this->star($value);
    }

    private function isBase64Image(string $string): bool
    {
        return str_starts_with($string, 'data:image/') && str_contains($string, ';base64,');
    }
}
