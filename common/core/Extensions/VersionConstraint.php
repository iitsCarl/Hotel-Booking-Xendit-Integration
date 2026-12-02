<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Version constraints of extension manifests: comparisons separated by commas,
 * all of which must match, e.g. ">=8.0.0", ">=8.1,<10" or "^8.2".
 * "^X.Y.Z" accepts every version from X.Y.Z up to the next major version
 * (the next minor version for 0.x). Missing parts count as zero.
 */
final class VersionConstraint
{
    private const PART_PATTERN = '/^(>=|<=|>|<|=|\^)?(\d{1,4}(?:\.\d{1,4}){0,2})$/';

    public static function isValid(string $constraint): bool
    {
        return self::parse($constraint) !== null;
    }

    /**
     * @param string $version Version to test, e.g. Version::CORE or PHP_VERSION.
     */
    public static function satisfies(string $version, string $constraint): bool
    {
        $comparisons = self::parse($constraint);
        if ($comparisons === null) {
            return false;
        }

        foreach ($comparisons as [$operator, $target]) {
            if (!version_compare($version, $target, $operator)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int,array{0:string,1:string}>|null Operator and normalized version pairs.
     */
    private static function parse(string $constraint): ?array
    {
        $parts = array_map('trim', explode(',', $constraint));
        if (count($parts) > 4) {
            return null;
        }

        $comparisons = [];
        foreach ($parts as $part) {
            if (!preg_match(self::PART_PATTERN, str_replace(' ', '', $part), $matches)) {
                return null;
            }
            $numbers = array_map('intval', explode('.', $matches[2]));
            $numbers = array_pad($numbers, 3, 0);
            $version = implode('.', $numbers);
            $operator = $matches[1] === '' ? '=' : $matches[1];

            if ($operator === '^') {
                $upper = $numbers[0] > 0
                    ? ($numbers[0] + 1) . '.0.0'
                    : '0.' . ($numbers[1] + 1) . '.0';
                $comparisons[] = ['>=', $version];
                $comparisons[] = ['<', $upper];
            } else {
                $comparisons[] = [$operator === '=' ? '==' : $operator, $version];
            }
        }

        return $comparisons;
    }
}
