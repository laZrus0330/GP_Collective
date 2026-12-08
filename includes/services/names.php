<?php
/**
 * includes/services/names.php — a user's display name, built from its parts
 * ─────────────────────────────────────────────────────────────────────────────
 * users stores the name only as parts (first_name, middle_name, family_name,
 * name_ext). The full name is built when needed, never stored:
 *   "Juan Santos Dela Cruz Jr."  (empty parts are skipped)
 *
 * user_name_sql() is the SQL form, for queries (SELECT ... AS full_name,
 * and name search); format_user_name() is the same rule in PHP.
 */
declare(strict_types=1);

/**
 * SQL expression for a user's full name.
 *
 * @param string $alias Table alias of users in the query ('' for none), e.g. 'u'
 */
function user_name_sql(string $alias = ''): string
{
    $p = $alias !== '' ? "{$alias}." : '';
    return "CONCAT_WS(' ', {$p}first_name, NULLIF({$p}middle_name, ''), {$p}family_name, NULLIF({$p}name_ext, ''))";
}

/**
 * A user's full name from its parts (same rule as user_name_sql()).
 */
function format_user_name(string $first, ?string $middle, string $family, ?string $ext = null): string
{
    $parts = array_filter(
        [trim($first), trim((string) $middle), trim($family), trim((string) $ext)],
        static fn(string $p): bool => $p !== ''
    );
    return implode(' ', $parts);
}
