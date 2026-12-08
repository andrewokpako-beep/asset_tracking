<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$replaceTarget = in_array('--replace-target', $argv, true);
$dryRun = in_array('--dry-run', $argv, true);
$config = require dirname(__DIR__) . '/config.php';
$databaseUrl = (string) (getenv('DATABASE_URL') ?: '');
$tables = [
    'locations', 'roles', 'privileges', 'users', 'role_privileges',
    'location_change_requests', 'departments', 'department_change_requests',
    'people', 'asset_tag_prefixes', 'assets', 'asset_category_change_requests',
    'asset_categories', 'bad_asset_requests', 'audit_log', 'asset_assignment_history',
    'maintenance_records', 'stocktake_sessions', 'stocktake_items',
    'asset_lifecycle_requests', 'app_settings', 'people_change_requests',
    'department_asset_transfers', 'google_signup_requests', 'asset_handover_requests',
];

if ($databaseUrl === '') {
    fwrite(STDERR, "Set DATABASE_URL to the Supabase PostgreSQL connection string.\n");
    exit(1);
}
if (!$dryRun && !$replaceTarget) {
    fwrite(STDERR, "Import replaces all rows in the Supabase tables. Review --dry-run first, then pass --replace-target to confirm.\n");
    exit(1);
}

try {
    $source = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']),
        $config['db_user'],
        $config['db_password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $parts = parse_url($databaseUrl);
    if (!is_array($parts) || empty($parts['host']) || empty($parts['path'])) {
        throw new RuntimeException('DATABASE_URL is not a valid PostgreSQL URL.');
    }
    parse_str((string) ($parts['query'] ?? ''), $query);
    $target = new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $parts['host'], (int) ($parts['port'] ?? 5432), rawurldecode(ltrim($parts['path'], '/')), $query['sslmode'] ?? 'require'),
        rawurldecode((string) ($parts['user'] ?? '')),
        rawurldecode((string) ($parts['pass'] ?? '')),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $sourceTables = $source->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $sourceTables = array_fill_keys(array_map('strtolower', $sourceTables), true);
    $available = array_values(array_filter($tables, static fn(string $table): bool => isset($sourceTables[$table])));
    $counts = [];
    foreach ($available as $table) {
        $counts[$table] = (int) $source->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }
    foreach ($counts as $table => $count) {
        printf("%-34s %d rows\n", $table, $count);
    }
    if ($dryRun) {
        echo "Dry run only; Supabase was not changed.\n";
        exit(0);
    }

    $target->beginTransaction();
    $truncateList = implode(', ', array_map(static fn(string $table): string => '"' . $table . '"', $tables));
    $target->exec('TRUNCATE TABLE ' . $truncateList . ' RESTART IDENTITY CASCADE');

    foreach ($available as $table) {
        $sourceRows = $source->query('SELECT * FROM `' . $table . '`');
        $firstRow = $sourceRows->fetch();
        if (!$firstRow) continue;

        $targetColumnStmt = $target->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :table ORDER BY ordinal_position");
        $targetColumnStmt->execute(['table' => $table]);
        $targetColumns = array_fill_keys($targetColumnStmt->fetchAll(PDO::FETCH_COLUMN), true);
        $columns = array_values(array_filter(array_keys($firstRow), static fn(string $column): bool => isset($targetColumns[$column])));
        if (!$columns) continue;

        $quoted = implode(', ', array_map(static fn(string $column): string => '"' . str_replace('"', '""', $column) . '"', $columns));
        $placeholders = implode(', ', array_map(static fn(int $i): string => ':p' . $i, array_keys($columns)));
        $insert = $target->prepare('INSERT INTO "' . $table . '" (' . $quoted . ') VALUES (' . $placeholders . ')');
        $imported = 0;
        $row = $firstRow;
        do {
            $values = [];
            foreach ($columns as $i => $column) $values['p' . $i] = $row[$column];
            $insert->execute($values);
            $imported++;
            $row = $sourceRows->fetch();
        } while ($row);
        printf("Imported %-27s %d rows\n", $table, $imported);
    }

    foreach ($tables as $table) {
        $hasId = $target->query("SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = '" . $table . "' AND column_name = 'id')")->fetchColumn();
        if (!$hasId) continue;
        $sequence = $target->query("SELECT pg_get_serial_sequence('" . $table . "', 'id')")->fetchColumn();
        if (!$sequence) continue;
        $maxId = (int) $target->query('SELECT COALESCE(MAX(id), 0) FROM "' . $table . '"')->fetchColumn();
        if ($maxId > 0) {
            $setval = $target->prepare('SELECT setval(:sequence, :value, true)');
            $setval->execute(['sequence' => $sequence, 'value' => $maxId]);
        }
    }
    $target->commit();
    echo "Import completed. Verify the Supabase tables before switching production traffic.\n";
} catch (Throwable $exception) {
    if (isset($target) && $target->inTransaction()) $target->rollBack();
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
