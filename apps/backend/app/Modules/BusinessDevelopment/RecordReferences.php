<?php

namespace App\Modules\BusinessDevelopment;

/**
 * Registry of foreign keys that point at organisations and contacts, so RecordMerger can move
 * every related record without knowing other modules' classes (no dependency cycle). Each module
 * registers its own columns in AppServiceProvider.
 */
final class RecordReferences
{
    /** @var array<string, list<array{0:string,1:string}>> entity => [[table, column], …] */
    private static array $refs = [
        'organisation' => [
            ['contacts', 'organisation_id'], ['leads', 'organisation_id'], ['commercial_opportunities', 'organisation_id'],
            ['activities', 'organisation_id'], ['communications', 'organisation_id'], ['partnerships', 'organisation_id'],
            ['procurement_opportunities', 'organisation_id'],
        ],
        'contact' => [
            ['leads', 'contact_id'], ['commercial_opportunities', 'contact_id'], ['activities', 'contact_id'],
            ['communications', 'contact_id'], ['procurement_opportunities', 'contact_id'],
        ],
    ];

    public static function register(string $entity, string $table, string $column): void
    {
        if (! in_array([$table, $column], self::$refs[$entity] ?? [], true)) {
            self::$refs[$entity][] = [$table, $column];
        }
    }

    /** @return list<array{0:string,1:string}> */
    public static function for(string $entity): array
    {
        return self::$refs[$entity] ?? [];
    }
}
