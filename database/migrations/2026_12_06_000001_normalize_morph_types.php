<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relation::morphMap (AppServiceProvider) enregistre « product », « service »…
 * mais des notes et favoris avaient été stockés avec le nom de classe complet
 * (App\Models\Product) : ils n'apparaissaient plus sur le site. On aligne les
 * anciennes lignes sur les alias.
 */
return new class extends Migration
{
    private const ALIASES = [
        'App\\Models\\Product' => 'product',
        'App\\Models\\Service' => 'service',
        'App\\Models\\Shop' => 'shop',
        'App\\Models\\Order' => 'order',
        'App\\Models\\ShopSubscription' => 'subscription',
    ];

    /** table => [colonne de type, colonne d'id, colonnes identifiant un doublon] */
    private const TABLES = [
        'ratings' => ['rateable_type', 'rateable_id', ['user_id']],
        'favorites' => ['favoritable_type', 'favoritable_id', ['user_id']],
        'payments' => ['payable_type', 'payable_id', null],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$typeColumn, $idColumn, $ownerColumns]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $typeColumn)) {
                continue;
            }

            foreach (self::ALIASES as $class => $alias) {
                // Une même note / un même favori enregistré sous les deux formes :
                // on garde la ligne déjà au bon format pour respecter l'unicité.
                if ($ownerColumns !== null) {
                    $duplicates = DB::table("{$table} as old")
                        ->join("{$table} as new", function ($join) use ($idColumn, $ownerColumns, $typeColumn, $alias) {
                            $join->on("new.{$idColumn}", '=', "old.{$idColumn}")
                                ->where("new.{$typeColumn}", '=', $alias);

                            foreach ($ownerColumns as $column) {
                                $join->on("new.{$column}", '=', "old.{$column}");
                            }
                        })
                        ->where("old.{$typeColumn}", $class)
                        ->pluck('old.id');

                    if ($duplicates->isNotEmpty()) {
                        DB::table($table)->whereIn('id', $duplicates)->delete();
                    }
                }

                DB::table($table)->where($typeColumn, $class)->update([$typeColumn => $alias]);
            }
        }
    }

    public function down(): void
    {
        // Sans retour : les alias sont le format attendu par l'application.
    }
};
