<?php
/**
 * MotoTrack deploy guard: stops migrations that would change or remove data that is already in the database.
 *
 *   php scripts/migration-guard.php <migration file> [<migration file> ...]
 *
 * Allowed without asking: new tables, new columns, new indexes, inserting new rows.
 * Stopped: dropping / renaming tables or columns, changing column types, UPDATE / DELETE / TRUNCATE of rows,
 *          seeding, writing to the tracker (GPS history) database.
 * The down() method is ignored (it only runs on a manual rollback, never on deploy).
 *
 * A migration that really must change data can be approved after review by adding this comment to the file:
 *     // deploy-allow-data-change: <why>
 *
 * Exit code: 0 = all safe or approved, 1 = at least one migration needs approval, 2 = usage / read error.
 */

$files = array_slice($argv, 1);
if (!$files) {
    fwrite(STDERR, "usage: php migration-guard.php <file>...\n");
    exit(2);
}

$rules = [
    // removes data
    '/\bSchema::(drop|dropIfExists|dropAllTables|dropAllViews|rename)\s*\(/i'                          => 'drops or renames a table',
    '/->\s*(dropColumn|dropColumns|renameColumn|dropTimestamps|dropTimestampsTz|dropSoftDeletes|dropSoftDeletesTz|dropMorphs|dropRememberToken|drop|dropIfExists|rename)\s*\(/i' => 'drops or renames a table / column',
    '/->\s*(truncate|delete|forceDelete)\s*\(/i'                                                       => 'deletes rows',
    '/\b(DELETE\s+FROM|TRUNCATE\s+(TABLE\s+)?[`\w]|DROP\s+(TABLE|DATABASE|SCHEMA|COLUMN|VIEW)\b|ALTER\s+TABLE\s+\S+\s+DROP\b)/i' => 'SQL that deletes data or drops a table / column',
    // changes existing data
    '/->\s*(update|updateOrInsert|upsert|increment|decrement|change)\s*\(/i'                           => 'changes existing rows or a column type',
    '/\b(UPDATE\s+[`\w]+\s+SET|REPLACE\s+INTO|RENAME\s+(TABLE|COLUMN)|(MODIFY|CHANGE)\s+(COLUMN\s+)?`?\w+`?\s+\w)/i' => 'SQL that changes existing rows or a column',
    '/\b(db:seed|migrate:(fresh|refresh|reset|rollback)|Seeder\b)/i'                                    => 'runs a seeder / resets migrations',
    '/traccar_mysql/i'                                                                                 => 'writes to the tracker (GPS history) database, which the deploy backup does not cover',
];

$needsApproval = 0;

foreach ($files as $file) {
    $source = @file_get_contents($file);
    if ($source === false) {
        fwrite(STDERR, "cannot read $file\n");
        exit(2);
    }

    $name = basename($file);
    $approved = (bool) preg_match('/deploy-allow-data-change/i', $source);
    $code = codeWithoutDownAndComments($source);

    $found = [];
    foreach ($rules as $pattern => $reason) {
        if (preg_match_all($pattern, $code, $m)) {
            $found[$reason] = array_unique(array_map('trim', $m[0]));
        }
    }

    if (!$found) {
        echo "  OK        $name\n";
        continue;
    }

    echo ($approved ? "  APPROVED  " : "  STOPPED   ") . $name . "\n";
    foreach ($found as $reason => $hits) {
        echo "              - $reason: " . implode(', ', array_slice($hits, 0, 4)) . "\n";
    }
    if (!$approved) {
        $needsApproval++;
    }
}

if ($needsApproval) {
    echo "\n$needsApproval migration(s) would change existing data. Nothing was changed.\n"
       . "Review them; if the change is wanted, add the comment  // deploy-allow-data-change: <why>  to the file,\n"
       . "commit and deploy again (or run once on the server: ALLOW_DATA_MIGRATIONS=1 bash deploy.sh).\n";
    exit(1);
}

exit(0);

/** PHP code of the file without comments and without the body of the down() method. */
function codeWithoutDownAndComments(string $source): string
{
    $tokens = token_get_all($source);
    $out = '';
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];

        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        // skip "function down(...) { ... }"
        if (is_array($t) && $t[0] === T_FUNCTION) {
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && strtolower($tokens[$j][1]) === 'down') {
                while ($j < $count && $tokens[$j] !== '{') {
                    $j++;
                }
                $depth = 0;
                for (; $j < $count; $j++) {
                    $tok = $tokens[$j];
                    if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                        $depth++;
                    } elseif ($tok === '}') {
                        $depth--;
                        if ($depth === 0) {
                            break;
                        }
                    }
                }
                $i = $j;
                continue;
            }
        }

        $out .= is_array($t) ? $t[1] : $t;
    }

    return $out;
}
