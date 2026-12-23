<?php

function migrate_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $col = db()->query("SHOW COLUMNS FROM `locations` LIKE 'type'")->fetch();
    $definition = strtolower((string) ($col['Type'] ?? ''));
    if (str_contains($definition, 'department')) {
        return;
    }
    $enum = location_type_enum_sql();
    db()->exec("ALTER TABLE `locations` MODIFY `type` ENUM({$enum}) NOT NULL DEFAULT 'branch'");
}